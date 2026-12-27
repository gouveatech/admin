<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Support;

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminDashboardProviderInterface;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\AdminSearchProviderInterface;
use GouveaTech\Admin\AdminSearchResult;
use GouveaTech\Admin\NavigationGroup;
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
use GouveaTech\Dashboards\Dashboard;
use GouveaTech\Dashboards\KpiCard;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\FormBuilder\Submission\ValidatedData;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Ui\Theme\ThemeMode;
use GouveaTech\Ui\Ui;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Synthetic two-tenant Admin used by the P2 regressions. The switches simulate revoked permissions, revoked
 * membership, failing providers and an untrusted or missing tenant without touching the demo application.
 */
final class P2Fixture implements
    ResourceRepositoryInterface,
    AdminContextResolverInterface,
    PermissionAssignmentProviderInterface,
    RoleAssignmentProviderInterface,
    TenantMembershipProviderInterface,
    AdminSearchProviderInterface,
    AdminDashboardProviderInterface
{
    /** @var array<string, array<string, array{code: string, name: string}>> tenant => id => values */
    public array $rows = [
        'alpha' => ['r1' => ['code' => 'C-001', 'name' => 'Alpha One']],
        'beta' => ['b1' => ['code' => 'B-001', 'name' => 'Beta One']],
    ];
    public bool $permissionGranted = true;
    public ?string $deniedPermission = null;
    public bool $member = true;
    public bool $providerThrows = false;
    public ?string $tenant = 'alpha';
    public bool $authenticated = true;
    /** When set, find() answers with this record id instead of the one asked for (a broken repository). */
    public ?string $findAnswersWith = null;
    public ?ValidatedData $lastUpdate = null;
    public readonly CsrfProtector $csrf;
    public readonly MemoryAdminPostReplayGuard $replayGuard;

    public function __construct()
    {
        $this->csrf = new CsrfProtector(new MemoryCsrfTokenStore());
        $this->replayGuard = new MemoryAdminPostReplayGuard();
    }

    /** @param list<NavigationGroup> $navigation */
    public function kernel(?Ui $ui = null, array $navigation = [], ?ResourceDefinition $resource = null): AdminKernel
    {
        return new AdminKernel(
            new AdminPanelDefinition('P2', 'P2 Admin', '/admin', ThemeMode::Light, $navigation, new PermissionName('admin.dashboard'), $this, $this, new PermissionName('admin.search')),
            new ResourceRegistry([$resource ?? $this->resource()]),
            $this,
            new AdminAuthorization(new AuthorizationManager($this, $this, AuthorizationTenantMode::STRICT_MULTITENANT, $this), $this),
            $this->csrf,
            new Psr17Factory(),
            $ui,
            $this->replayGuard,
        );
    }

    public function resource(string $route = '/items'): ResourceDefinition
    {
        $fields = [
            Field::text('code')->label('Código')->readonly(),
            Field::text('name')->label('Nome')->required()->maxLength(20),
        ];

        return new ResourceDefinition(
            'items',
            'Item',
            'Itens',
            $route,
            ['code', 'name'],
            ['code', 'name'],
            (new GridBuilder('items', 'Itens'))->column('name', 'Nome', 'name')->column('code', 'Código', 'code')->build(),
            Form::post('items-create')->add(Field::text('name')->label('Nome')->required()->maxLength(20))->submit('save', 'Criar')->build(),
            Form::post('items-edit')->add(...$fields)->submit('save', 'Salvar')->build(),
            [
                'index' => new PermissionName('items.index'),
                'view' => new PermissionName('items.view'),
                'create' => new PermissionName('items.create'),
                'update' => new PermissionName('items.update'),
                'delete' => new PermissionName('items.delete'),
            ],
            $this,
            actions: [new \GouveaTech\Admin\ResourceActionDefinition(
                'rename',
                'Renomear',
                new PermissionName('items.update'),
                function (AdminRequestContext $context, mixed $record): bool {
                    if (!$record instanceof AdminRecord) {
                        return false;
                    }
                    $this->rows[$this->tenantOf($context)][$record->id]['name'] = 'Renomeado';
                    return true;
                },
            )],
        );
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     */
    public function handle(AdminKernel $kernel, string $method, string $path, array $body = [], array $query = []): ResponseInterface
    {
        return $kernel->handle($this->request($method, $path, $body, $query));
    }

    /** @param array<string, mixed> $body
     *  @param array<string, mixed> $query
     */
    public function request(string $method, string $path, array $body = [], array $query = []): ServerRequestInterface
    {
        return (new Psr17Factory())->createServerRequest($method, 'http://127.0.0.1' . $path)->withParsedBody($body)->withQueryParams($query);
    }

    public static function formToken(string $html, string $field = '_token'): string
    {
        if (preg_match('/name="' . preg_quote($field, '/') . '" value="([A-Za-z0-9_-]{43})"/', $html, $matches) !== 1) {
            throw new RuntimeException('The rendered page has no ' . $field . ' token.');
        }

        return $matches[1];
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
        $id = $this->findAnswersWith ?? $id;
        $values = $this->rows[$tenant][$id] ?? null;

        return $values === null ? null : new AdminRecord($id, new TenantReference('text', $tenant), $values);
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord
    {
        $tenant = $this->tenantOf($context);
        $id = 'n' . (count($this->rows[$tenant] ?? []) + 1);
        $this->rows[$tenant][$id] = ['code' => 'NEW', 'name' => (string) $data->string('name')];

        return new AdminRecord($id, new TenantReference('text', $tenant), $this->rows[$tenant][$id]);
    }

    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord
    {
        $tenant = $this->tenantOf($context);
        if (!isset($this->rows[$tenant][$id])) {
            return null;
        }
        $this->lastUpdate = $data;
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
        if (!$this->authenticated) {
            return null;
        }

        return new AdminRequestContext(
            new AuthorizationPrincipal('user', 'synthetic-alpha-admin', 'p2', 'v1'),
            new AuthorizationContext($this->tenant === null ? null : new TenantReference('text', $this->tenant)),
            'Administrador sintético',
        );
    }

    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        if ($this->providerThrows) {
            throw new RuntimeException('Synthetic permission provider outage.');
        }
        if ($this->deniedPermission === $permission->value) {
            return [];
        }

        return $this->permissionGranted ? [AuthorizationVote::GRANT] : [];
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
        return $this->member && $tenant->type === 'text' && $tenant->value === 'alpha';
    }

    public function search(AdminRequestContext $context, string $query): array
    {
        $tenant = $this->tenantOf($context);
        $results = [];
        foreach ($this->rows[$tenant] ?? [] as $id => $values) {
            $results[] = new AdminSearchResult($values['name'], '/admin/items/' . rawurlencode($id), new PermissionName('items.view'), new TenantReference('text', $tenant));
        }

        return $results;
    }

    public function dashboard(AdminRequestContext $context): Dashboard
    {
        $tenant = $this->tenantOf($context);

        return new Dashboard('Visão geral', [new KpiCard('Itens de ' . $tenant, (string) count($this->rows[$tenant] ?? []))]);
    }

    private function tenantOf(AdminRequestContext $context): string
    {
        $tenant = $context->authorization->tenant;
        if ($tenant === null) {
            throw new RuntimeException('The synthetic repository requires the trusted tenant.');
        }

        return $tenant->value;
    }
}
