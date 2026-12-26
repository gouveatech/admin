<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Admin\AdminAuthorization;
use GouveaTech\Admin\AdminKernel;
use GouveaTech\Admin\AdminPanelDefinition;
use GouveaTech\Admin\AdminOperation;
use GouveaTech\Admin\AdminPostReplayGuardInterface;
use GouveaTech\Admin\NavigationGroup;
use GouveaTech\Admin\NavigationItem;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\ResourceRegistry;
use GouveaTech\Authorization\Authorization\AuthorizationManager;
use GouveaTech\Authorization\Authorization\AuthorizationTenantMode;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationResourceScope;
use GouveaTech\DataGrid\GridBuilder;
use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Field;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use GouveaTech\Ui\Theme\ThemeMode;
use Nyholm\Psr7\Factory\Psr17Factory;
use PDO;

final class DemoKernelFactory
{
    public static function create(
        ?string $databasePath = null,
        ?CsrfProtector $csrf = null,
        ?AdminPostReplayGuardInterface $postReplayGuard = null,
    ): AdminKernel
    {
        $path = $databasePath ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gouveatech-admin-demo.sqlite');
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE IF NOT EXISTS demo_records (id TEXT PRIMARY KEY, tenant_id TEXT NOT NULL, name TEXT NOT NULL, status TEXT NOT NULL)');
        $countQuery = $pdo->query('SELECT COUNT(*) FROM demo_records');
        if ($countQuery === false) {
            throw new \RuntimeException('The demo database could not count its synthetic records.');
        }
        $count = (int) $countQuery->fetchColumn();
        if ($count === 0) {
            $insert = $pdo->prepare('INSERT INTO demo_records (id, tenant_id, name, status) VALUES (?, ?, ?, ?)');
            foreach ([
                ['record-a-1', 'tenant-a', 'Ametista Dental', 'open'],
                ['record-a-2', 'tenant-a', 'Boreal Cerâmica', 'open'],
                ['record-a-3', 'tenant-a', '<script>alert("synthetic")</script>', 'closed'],
                ['record-b-1', 'tenant-b', 'Calcedônia Técnica', 'open'],
                ['record-b-2', 'tenant-b', 'Duna Laboratório', 'closed'],
            ] as $row) {
                $insert->execute($row);
            }
        }
        $repository = new DemoRepository($pdo);
        $access = new DemoAccess();
        $manager = new AuthorizationManager($access, $access, AuthorizationTenantMode::STRICT_MULTITENANT, $access);
        $authorization = new AdminAuthorization($manager, $access);
        $permissions = [
            'index' => new PermissionName('records.index'),
            'view' => new PermissionName('records.view'),
            'create' => new PermissionName('records.create'),
            'update' => new PermissionName('records.update'),
            'delete' => new PermissionName('records.delete'),
        ];
        $grid = (new GridBuilder('records', 'Registros'))
            ->column('name', 'Nome', 'name', sortable: true)
            ->column('status', 'Status', 'status', sortable: true)
            ->filter('status', 'Status', 'status', 'select', ['open' => 'Aberto', 'closed' => 'Fechado'])
            ->searchable('name')
            ->defaultSort([['name', 'ASC']])
            ->build();
        $fields = [
            Field::text('name')->label('Nome')->required()->maxLength(120),
            Field::text('status')->label('Status (open ou closed)')->required()->rules('in:open,closed'),
        ];
        $createForm = Form::post('records-create')->title('Novo registro')->add(...$fields)->submit('save', 'Criar')->build();
        $editForm = Form::post('records-edit')->title('Editar registro')->add(...$fields)->submit('save', 'Salvar alterações')->build();
        $close = new ResourceActionDefinition(
            'close',
            'Fechar',
            new PermissionName('records.close'),
            static function ($context, $record) use ($repository): bool {
                return $record instanceof \GouveaTech\Admin\AdminRecord && $repository->close($context, $record->id);
            },
        );
        $resource = new ResourceDefinition(
            'records',
            'Registro',
            'Registros',
            '/records',
            ['name', 'status'],
            ['name', 'status'],
            $grid,
            $createForm,
            $editForm,
            $permissions,
            $repository,
            AuthorizationResourceScope::TENANT_SCOPED,
            [$close],
        );
        $panel = new AdminPanelDefinition(
            'GouveaTech Admin Demo',
            'Admin Demo',
            '/admin',
            ThemeMode::Auto,
            [new NavigationGroup('Operação', [
                new NavigationItem('dashboard', 'Visão geral', '/admin', new PermissionName('admin.dashboard')),
                new NavigationItem('records', 'Registros', '/admin/records', resourceId: 'records'),
            ])],
            new PermissionName('admin.dashboard'),
            new DemoDashboard($repository),
            new DemoSearch($repository),
            new PermissionName('admin.dashboard'),
            progressiveScriptHref: '/assets/gouveatech/admin/admin-loading.mjs',
        );

        return new AdminKernel(
            $panel,
            new ResourceRegistry([$resource]),
            new DemoContextResolver(),
            $authorization,
            $csrf ?? new CsrfProtector(new NativeSessionCsrfTokenStore('admin_demo_csrf')),
            new Psr17Factory(),
            postReplayGuard: $postReplayGuard,
        );
    }
}
