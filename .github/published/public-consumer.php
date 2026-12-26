<?php

declare(strict_types=1);

// Functional proof of gouveatech/admin 0.1.0 as installed from Packagist. It lives outside the release tag and is
// run in a disposable consumer that requires only the published package and nyholm/psr7. Synthetic data only.

require getcwd() . '/vendor/autoload.php';

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\AdminStylesheet;
use GouveaTech\Admin\NativeSessionAdminPostReplayGuard;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourcePage;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Admin\ResourceRepositoryInterface;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\TenantMembershipProviderInterface;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Role\RoleName;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use GouveaTech\Ui\Theme\ThemeMode;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class PublicConsumerApp implements ResourceRepositoryInterface, AdminContextResolverInterface, PermissionAssignmentProviderInterface, RoleAssignmentProviderInterface, TenantMembershipProviderInterface
{
    /** @var array<string, array<string, array{name: string}>> tenant => id => values */
    public array $rows = [
        'alpha' => ['a1' => ['name' => 'Alpha Registro Um'], 'a2' => ['name' => 'Alpha Registro Dois']],
        'beta' => ['b1' => ['name' => 'Beta Registro Secreto']],
    ];
    /** owner-a: every permission, member of alpha. viewer-a: index and view only, member of alpha. */
    public string $user = 'owner-a';
    public string $tenant = 'alpha';
    private int $sequence = 0;

    private function tenantOf(AdminRequestContext $context): string
    {
        $tenant = $context->authorization->tenant;
        if ($tenant === null) {
            throw new RuntimeException('Tenant missing.');
        }
        return $tenant->value;
    }
    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $tenant = $this->tenantOf($context);
        $records = [];
        foreach ($this->rows[$tenant] ?? [] as $id => $values) {
            $records[] = new AdminRecord($id, new TenantReference('text', $tenant), $values);
        }
        return new ResourcePage($records, count($records), $query->state->page, $query->state->perPage);
    }
    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        $tenant = $this->tenantOf($context);
        return isset($this->rows[$tenant][$id]) ? new AdminRecord($id, new TenantReference('text', $tenant), $this->rows[$tenant][$id]) : null;
    }
    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $tenant = $this->tenantOf($context);
        $id = 'n' . ++$this->sequence;
        $this->rows[$tenant][$id] = ['name' => (string) $data->string('name')];
        return new AdminRecord($id, new TenantReference('text', $tenant), $this->rows[$tenant][$id]);
    }
    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord
    {
        $tenant = $this->tenantOf($context);
        if (!isset($this->rows[$tenant][$id])) {
            return null;
        }
        $this->rows[$tenant][$id]['name'] = (string) $data->string('name');
        return $this->find($resource, $context, $id);
    }
    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        $tenant = $this->tenantOf($context);
        if (!isset($this->rows[$tenant][$id])) {
            return false;
        }
        unset($this->rows[$tenant][$id]);
        return true;
    }
    public function resolve(ServerRequestInterface $request): ?AdminRequestContext
    {
        return new AdminRequestContext(new AuthorizationPrincipal('user', $this->user, 'public-consumer', 'v1'), new AuthorizationContext(new TenantReference('text', $this->tenant)), 'Conta sintética ' . $this->user);
    }
    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        if ($principal->identifier === 'owner-a') {
            return [AuthorizationVote::GRANT];
        }
        return in_array($permission->value, ['admin.dashboard', 'items.index', 'items.view'], true) ? [AuthorizationVote::GRANT] : [];
    }
    public function roleVotesFor(RoleName $role, AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return [];
    }
    public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
    {
        return [];
    }
    public function belongsTo(AuthorizationPrincipal $principal, TenantReference $tenant): bool
    {
        return $tenant->type === 'text' && $tenant->value === 'alpha';
    }
}

$checks = [];
$check = static function (string $name, bool $passed) use (&$checks): void {
    $checks[$name] = $passed;
};
$token = static function (ResponseInterface $response, string $field): string {
    if (preg_match('/name="' . $field . '" value="([A-Za-z0-9_-]{43})"/', (string) $response->getBody(), $m) !== 1) {
        throw new RuntimeException('No ' . $field . ' in the rendered page.');
    }
    return $m[1];
};

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-public-' . bin2hex(random_bytes(4));
mkdir($sessions, 0700);
ini_set('session.use_cookies', '0');
session_save_path($sessions);
session_id('public' . bin2hex(random_bytes(8)));
session_start();

$app = new PublicConsumerApp();
$permissions = [];
foreach (['index', 'view', 'create', 'update', 'delete'] as $operation) {
    $permissions[$operation] = new PermissionName('items.' . $operation);
}
$name = Field::text('name')->label('Nome')->required()->maxLength(60);
$resource = new ResourceDefinition('items', 'Item', 'Itens', '/items', ['name'], ['name'],
    (new GridBuilder('items', 'Itens'))->column('name', 'Nome', 'name')->build(),
    Form::post('items-create')->add($name)->submit('save', 'Criar')->build(),
    Form::post('items-edit')->add($name)->submit('save', 'Salvar')->build(),
    $permissions, $app);
$csrf = new CsrfProtector(new NativeSessionCsrfTokenStore('public_csrf'));
$kernel = new AdminKernel(
    new AdminPanelDefinition('Consumidor', 'Consumidor público', '/admin', ThemeMode::Auto, [], new PermissionName('admin.dashboard')),
    new ResourceRegistry([$resource]),
    $app,
    new AdminAuthorization(new AuthorizationManager($app, $app, AuthorizationTenantMode::STRICT_MULTITENANT, $app), $app),
    $csrf,
    new Psr17Factory(),
    null,
    new NativeSessionAdminPostReplayGuard(csrf: $csrf),
);
$send = static fn (string $method, string $path, array $body = []): ResponseInterface => $kernel->handle((new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)->withParsedBody($body));

foreach (['GouveaTech\\Console\\CommandInterface', 'GouveaTech\\Generators\\Filesystem\\ProjectWriter'] as $optional) {
    $check('optional absent: ' . $optional, !interface_exists($optional) && !class_exists($optional));
}
$panel = $send('GET', '/admin');
$check('panel renders', $panel->getStatusCode() === 200 && str_contains((string) $panel->getBody(), 'Consumidor público'));
$list = $send('GET', '/admin/items');
$listHtml = (string) $list->getBody();
$check('DataGrid listing', $list->getStatusCode() === 200 && str_contains($listHtml, 'Alpha Registro Um') && str_contains($listHtml, 'gt-admin-record-link'));
$check('listing isolated from beta', !str_contains($listHtml, 'Beta Registro Secreto'));
$form = $send('GET', '/admin/items/new');
$check('Form Builder form', $form->getStatusCode() === 200 && str_contains((string) $form->getBody(), 'name="name"'));
$createBody = ['_fb' => 'items-create', '_token' => $token($form, '_token'), '_fb_submit' => 'save', 'name' => 'Criado pelo Packagist'];
$created = $send('POST', '/admin/items/new', $createBody);
$location = $created->getHeaderLine('Location');
$check('create redirects', $created->getStatusCode() === 303 && $location === '/admin/items/n1' && ($app->rows['alpha']['n1']['name'] ?? null) === 'Criado pelo Packagist');
$check('replay refused', $send('POST', '/admin/items/new', $createBody)->getStatusCode() === 409 && count($app->rows['alpha']) === 3);
$view = $send('GET', $location);
$check('view', $view->getStatusCode() === 200 && str_contains((string) $view->getBody(), 'Criado pelo Packagist'));
$edit = $send('GET', $location . '/edit');
$edited = $send('POST', $location . '/edit', ['_fb' => 'items-edit', '_token' => $token($edit, '_token'), '_fb_submit' => 'save', 'name' => 'Editado pelo Packagist']);
$check('edit', $edited->getStatusCode() === 303 && $app->rows['alpha']['n1']['name'] === 'Editado pelo Packagist');

$app->user = 'viewer-a';
$denied = $send('GET', '/admin/items/a1/delete');
$check('viewer cannot open delete', $denied->getStatusCode() === 403);
$app->user = 'owner-a';
$confirmation = $send('GET', '/admin/items/a1/delete');
$csrfForViewer = $token($confirmation, 'csrf_token');
$app->user = 'viewer-a';
$check('viewer delete POST refused', $send('POST', '/admin/items/a1/delete', ['csrf_token' => $csrfForViewer, 'confirmed' => '1'])->getStatusCode() === 403 && isset($app->rows['alpha']['a1']));
$check('viewer create refused', $send('GET', '/admin/items/new')->getStatusCode() === 403);
$app->user = 'owner-a';

$check('beta record unreachable', $send('GET', '/admin/items/b1')->getStatusCode() === 404 && $send('GET', '/admin/items/b1/edit')->getStatusCode() === 404);
$confirmBeta = $send('GET', '/admin/items/a2/delete');
$check('beta delete refused', $send('POST', '/admin/items/b1/delete', ['csrf_token' => $token($confirmBeta, 'csrf_token'), 'confirmed' => '1'])->getStatusCode() === 404 && isset($app->rows['beta']['b1']));
$app->tenant = 'beta';
$check('non-member tenant refused', $send('GET', '/admin/items')->getStatusCode() === 403);
$app->tenant = 'alpha';

$confirmDelete = $send('GET', $location . '/delete');
$deleted = $send('POST', $location . '/delete', ['csrf_token' => $token($confirmDelete, 'csrf_token'), 'confirmed' => '1']);
$check('authorized delete', $deleted->getStatusCode() === 303 && !isset($app->rows['alpha']['n1']));
$check('deleted record gone', $send('GET', $location)->getStatusCode() === 404);
$check('stylesheet', strlen(AdminStylesheet::contents()) > 1000);
$check('beta untouched', $app->rows['beta'] === ['b1' => ['name' => 'Beta Registro Secreto']]);

session_destroy();
foreach (glob($sessions . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
    unlink($file);
}
rmdir($sessions);
echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
$failed = array_keys(array_filter($checks, static fn (bool $passed): bool => !$passed));
if ($failed !== []) {
    fwrite(STDERR, 'Failed: ' . implode(', ', $failed) . "\n");
    exit(1);
}
echo count($checks), " checks passed\n";
