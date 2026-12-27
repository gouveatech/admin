<?php

declare(strict_types=1);

// Functional proof of the gouveatech/admin 0.1.1 contracts (grid locale, action results, failure pages) as installed
// from Packagist. It lives outside the release tag and runs in a disposable consumer. Synthetic data only.
//
//   php public-actions.php           runs the 0.1.1 checks; RELEASE_VERSION and RELEASE_SHA name the expected package
//   php public-actions.php --legacy  prints a hash of pages that only use the 0.1.0 API, to compare two versions

require getcwd() . '/vendor/autoload.php';

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\Exception\AccessDeniedException;
use GouveaTech\Admin\ResourceActionDefinition;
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

final class PublicActionsApp implements ResourceRepositoryInterface, AdminContextResolverInterface, PermissionAssignmentProviderInterface, RoleAssignmentProviderInterface, TenantMembershipProviderInterface
{
    /** @var array<string, array<string, string>> tenant => id => name */
    public array $rows = [
        'alpha' => ['a1' => 'Alpha Um', 'a2' => 'Alpha Dois', 'a3' => '<img src=x onerror=alert(1)>', 'a4' => 'Alpha Quatro', 'a5' => 'Alpha Cinco'],
        'beta' => ['b1' => 'Beta Secreto'],
    ];
    public string $denied = '';
    public string $tenant = 'alpha';
    public int $runs = 0;

    private function record(AdminRequestContext $context, string $id, string $name): AdminRecord
    {
        return new AdminRecord($id, $context->authorization->tenant, ['name' => $name]);
    }

    /** @return array<string, string> */
    private function scoped(AdminRequestContext $context): array
    {
        return $this->rows[$context->authorization->tenant?->value ?? ''] ?? [];
    }

    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage
    {
        $state = $query->state;
        $rows = array_filter($this->scoped($context), static fn (string $name): bool => $state->search === '' || stripos($name, $state->search) !== false);
        $records = [];
        foreach (array_slice($rows, ($state->page - 1) * $state->perPage, $state->perPage, true) as $id => $name) {
            $records[] = $this->record($context, $id, $name);
        }

        return new ResourcePage($records, count($rows), $state->page, $state->perPage);
    }

    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord
    {
        $name = $this->scoped($context)[$id] ?? null;

        return $name === null ? null : $this->record($context, $id, $name);
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        throw new RuntimeException('private-detail');
    }

    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord
    {
        return null;
    }

    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool
    {
        return false;
    }

    public function resolve(ServerRequestInterface $request): ?AdminRequestContext
    {
        return new AdminRequestContext(
            new AuthorizationPrincipal('user', 'synthetic', 'public-actions', 'v1'),
            new AuthorizationContext(new TenantReference('text', $this->tenant)),
            'Conta sintética',
        );
    }

    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return $permission->value === $this->denied ? [] : [AuthorizationVote::GRANT];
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
        return $tenant->value === 'alpha';
    }
}

$legacyOnly = in_array('--legacy', $argv, true);
$app = new PublicActionsApp();

/** Marks every received record, so a partial effect is visible, and then finishes with the given outcome. */
$handler = static fn (Closure $outcome): Closure => static function (AdminRequestContext $context, AdminRecord|array $records) use ($app, $outcome): mixed {
    ++$app->runs;
    foreach ($records instanceof AdminRecord ? [$records] : $records as $record) {
        $app->rows['alpha'][$record->id] = 'Marcado ' . $record->id;
    }

    return $outcome();
};
$outcomes = [
    'false' => [static fn (): bool => false, 409],
    'true' => [static fn (): bool => true, 303],
    'null' => [static fn (): mixed => null, 303],
    'void' => [static function (): void {
    }, 303],
    'zero' => [static fn (): int => 0, 303],
    'string-zero' => [static fn (): string => '0', 303],
    'empty-string' => [static fn (): string => '', 303],
    'empty-array' => [static fn (): array => [], 303],
    'object' => [static fn (): object => new stdClass(), 303],
    'throw-runtime' => [static function (): void {
        throw new RuntimeException('private-detail');
    }, 500],
    'throw-argument' => [static function (): void {
        throw new InvalidArgumentException('private-detail');
    }, 500],
    'throw-denied' => [static function (): void {
        throw new AccessDeniedException('private-detail');
    }, 404],
];
$update = new PermissionName('items.update');
$actions = [];
foreach ($legacyOnly ? ['true' => $outcomes['true']] : $outcomes as $id => [$outcome]) {
    $actions[] = new ResourceActionDefinition($id, 'Ação ' . $id, $update, $handler($outcome));
    $actions[] = new ResourceActionDefinition($id . '-bulk', 'Lote ' . $id, $update, $handler($outcome), bulk: true, destructive: true);
}
$actions[] = new ResourceActionDefinition('erase', 'Apagar', $update, $handler($outcomes['true'][0]), destructive: true);
$actions[] = new ResourceActionDefinition('erase-custom', 'Apagar <b>', $update, $handler($outcomes['true'][0]), destructive: true, confirmationLabel: 'Apagar "mesmo" & <b>já</b>');

$permissions = [];
foreach (['index', 'view', 'create', 'update', 'delete'] as $operation) {
    $permissions[$operation] = new PermissionName('items.' . $operation);
}
$name = Field::text('name')->label('Nome')->required()->maxLength(60);
$resources = [];
foreach ($legacyOnly ? ['items' => null] : ['items' => null, 'items-en' => 'en-US', 'items-pt' => 'pt-BR'] as $id => $locale) {
    $grid = (new GridBuilder($id, 'Itens'))->column('name', 'Nome', 'name')->searchable('name')->pageSizes([2, 5], 5);
    if ($locale !== null) {
        $grid->locale($locale);
    }
    $resources[] = new ResourceDefinition($id, 'Item', 'Itens', '/' . $id, ['name'], ['name'], $grid->build(),
        Form::post($id . '-create')->add($name)->submit('save', 'Criar')->build(),
        Form::post($id . '-edit')->add($name)->submit('save', 'Salvar')->build(),
        $permissions, $app, actions: $actions);
}

$sessions = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gt-admin-actions-' . bin2hex(random_bytes(4));
mkdir($sessions, 0700);
ini_set('session.use_cookies', '0');
session_save_path($sessions);
session_id('actions' . bin2hex(random_bytes(8)));
session_start();
register_shutdown_function(static function () use ($sessions): void {
    session_status() === PHP_SESSION_ACTIVE && session_destroy();
    foreach (glob($sessions . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($sessions);
});

$csrf = new CsrfProtector(new NativeSessionCsrfTokenStore('public_actions_csrf'));
$kernel = new AdminKernel(
    new AdminPanelDefinition('Consumidor', 'Consumidor', '/admin', ThemeMode::Auto, [], new PermissionName('admin.dashboard')),
    new ResourceRegistry($resources),
    $app,
    new AdminAuthorization(new AuthorizationManager($app, $app, AuthorizationTenantMode::STRICT_MULTITENANT, $app), $app),
    $csrf,
    new Psr17Factory(),
);
$get = static function (string $path, array $query = []) use ($kernel): string {
    $response = $kernel->handle((new Psr17Factory())->createServerRequest('GET', 'http://127.0.0.1' . $path)->withQueryParams($query));

    return $response->getStatusCode() . "\n" . $response->getBody();
};

if ($legacyOnly) {
    $pages = '';
    foreach ([[], ['gtg_items_q' => 'alpha'], ['gtg_items_per_page' => '2', 'gtg_items_page' => '2'], ['gtg_items_q' => 'zzz']] as $query) {
        $pages .= $get('/admin/items', $query);
    }
    foreach (['/admin', '/admin/items/new', '/admin/items/a1', '/admin/items/a1/edit', '/admin/items/a1/delete', '/admin/items/b1'] as $path) {
        $pages .= $get($path);
    }
    $pages = (string) preg_replace('/value="[A-Za-z0-9_-]{43}"/', 'value="TOKEN"', $pages);
    echo hash('sha256', $pages), ' ', strlen($pages), "\n";
    exit(0);
}

$post = static fn (string $path, array $body, string $method = 'POST'): ResponseInterface => $kernel->handle((new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)->withParsedBody($body));
$failed = [];
$count = 0;
$check = static function (string $label, bool $passed) use (&$failed, &$count): void {
    ++$count;
    if (!$passed) {
        $failed[] = $label;
    }
};

// The code under test is the published package, not a checkout.
$file = str_replace('\\', '/', (string) (new ReflectionClass(AdminKernel::class))->getFileName());
$check('Admin is loaded from vendor', str_starts_with($file, str_replace('\\', '/', (string) getcwd()) . '/vendor/gouveatech/admin/src/'));
$check('installed version', Composer\InstalledVersions::getPrettyVersion('gouveatech/admin') === 'v' . getenv('RELEASE_VERSION'));
$check('installed reference', Composer\InstalledVersions::getReference('gouveatech/admin') === getenv('RELEASE_SHA'));

$initial = $app->rows;
foreach (['items', 'items-en', 'items-pt'] as $grid) {
    $path = '/admin/' . $grid;
    $prefix = 'gtg_' . $grid . '_';
    $portuguese = $grid === 'items-pt';
    $single = [$prefix . 'record_id' => 'a1'];
    $bulk = [$prefix . 'select_0' => '1', $prefix . 'selected_id_0' => 'a1', $prefix . 'select_1' => '1', $prefix . 'selected_id_1' => 'a2', $prefix . 'confirmed' => '1'];

    // Locale, confirmation, search, pagination and escaping.
    $html = $get($path, ['locale' => 'pt-BR', $prefix . 'locale' => 'pt-BR']);
    $check($grid . ' search label', str_contains($html, $portuguese ? 'aria-label="Buscar Itens"' : 'aria-label="Search Itens"'));
    $check($grid . ' default confirmation', str_contains($html, $portuguese ? 'Confirmar esta ação' : 'Confirm this action') && !str_contains($html, $portuguese ? 'Confirm this action' : 'Confirmar esta ação'));
    $check($grid . ' explicit confirmation kept and escaped', str_contains($html, 'Apagar &quot;mesmo&quot; &amp; &lt;b&gt;já&lt;/b&gt;') && !str_contains($html, '<b>'));
    $check($grid . ' record data escaped', str_contains($html, '&lt;img') && !str_contains($html, '<img'));
    $check($grid . ' tenant isolated', !str_contains($html, 'Beta Secreto'));
    $found = $get($path, [$prefix . 'q' => 'quatro']);
    $check($grid . ' search', str_contains($found, 'Alpha Quatro') && !str_contains($found, 'Alpha Cinco'));
    $second = $get($path, [$prefix . 'per_page' => '2', $prefix . 'page' => '2']);
    $check($grid . ' pagination', str_contains($second, 'Alpha Quatro') && !str_contains($second, 'Alpha Um') && !str_contains($second, 'Alpha Cinco'));

    // Every handler outcome, one record and a confirmed destructive selection; the same token never runs twice.
    foreach ($outcomes as $id => [, $status]) {
        foreach ([[$id, $single, ['a1']], [$id . '-bulk', $bulk, ['a1', 'a2']]] as [$action, $fields, $marked]) {
            $label = $grid . ' ' . $action;
            $app->rows = $initial;
            $app->runs = 0;
            $body = ['csrf_token' => $csrf->issueToken(), $prefix . 'action' => $action, ...$fields];
            $response = $post($path, $body);
            $check($label . ' status', $response->getStatusCode() === $status);
            $check($label . ' redirect', $response->getHeaderLine('Location') === ($status === 303 ? $path : ''));
            $expected = $initial;
            foreach ($marked as $record) {
                $expected['alpha'][$record] = 'Marcado ' . $record;
            }
            $check($label . ' effect is kept and limited to the selection', $app->rows === $expected);
            $replay = $post($path, $body);
            $check($label . ' replay refused without another run', $replay->getStatusCode() === 400 && $app->runs === 1);
            foreach ([$status === 303 ? null : $response, $replay] as $page) {
                if ($page !== null) {
                    $text = (string) $page->getBody();
                    $check($label . ' safe page', !str_contains($text, 'private-detail') && !str_contains($text, (string) $body['csrf_token'])
                        && stripos($text, 'tente novamente') === false && ($status === 404 && $page === $response || str_contains($text, 'estado atual')));
                }
            }
        }
    }

    // A new token is a new legitimate submission.
    $app->runs = 0;
    foreach ([1, 2] as $run) {
        $post($path, ['csrf_token' => $csrf->issueToken(), $prefix . 'action' => 'false', ...$single]);
        $check($grid . ' new submission ' . $run, $app->runs === $run);
    }

    // Requests refused before the handler.
    $confirmed = [...$single, $prefix . 'confirmed' => '1'];
    foreach ([
        'missing csrf' => [['csrf_token' => null], 400, ''],
        'invalid csrf' => [['csrf_token' => str_repeat('A', 43)], 400, ''],
        'unconfirmed' => [[$prefix . 'confirmed' => null], 400, ''],
        'other tenant' => [[$prefix . 'record_id' => 'b1'], 400, ''],
        'unknown record' => [[$prefix . 'record_id' => 'zz'], 400, ''],
        'unknown action' => [[$prefix . 'action' => 'drop'], 400, ''],
        'forged selection' => [[$prefix . 'action' => 'true-bulk', $prefix . 'select_0' => '1', $prefix . 'selected_id_0' => 'b1'], 400, ''],
        'selection outside the page' => [[$prefix . 'action' => 'true-bulk', $prefix . 'select_9' => '1', $prefix . 'selected_id_9' => 'a1'], 400, ''],
        'action permission denied' => [[], 400, 'items.update'],
        'listing denied' => [[], 403, 'items.index'],
    ] as $scenario => [$changes, $status, $denied]) {
        $app->rows = $initial;
        $app->runs = 0;
        $app->denied = $denied;
        $body = ['csrf_token' => $csrf->issueToken(), $prefix . 'action' => 'erase', ...$confirmed, ...$changes];
        $response = $post($path, array_filter($body, static fn (mixed $value): bool => $value !== null));
        $check($grid . ' ' . $scenario, $response->getStatusCode() === $status && $app->runs === 0 && $app->rows === $initial);
    }
    $app->denied = '';
    $app->tenant = 'beta';
    $check($grid . ' non-member tenant', $post($path, ['csrf_token' => $csrf->issueToken(), $prefix . 'action' => 'erase', ...$confirmed])->getStatusCode() === 403 && $app->runs === 0);
    $app->tenant = 'alpha';
    $confirmedRun = $post($path, ['csrf_token' => $csrf->issueToken(), $prefix . 'action' => 'erase', ...$confirmed]);
    $check($grid . ' confirmed destructive action', $confirmedRun->getStatusCode() === 303 && $app->runs === 1);
}

if ($failed !== []) {
    fwrite(STDERR, 'Failed: ' . implode('; ', $failed) . "\n");
    exit(1);
}
echo $count, " checks passed\n";
