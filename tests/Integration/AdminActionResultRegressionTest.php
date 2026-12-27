<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Integration;

use GouveaTech\Admin\AdminRecord;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\ResourceActionDefinition;
use GouveaTech\Admin\ResourceDefinition;
use GouveaTech\Admin\Tests\Support\P2Fixture;
use GouveaTech\Authorization\Permission\PermissionName;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AdminActionResultRegressionTest extends TestCase
{
    public function testFalseHandlerIsNotPresentedAsSuccessfulRedirect(): void
    {
        $fixture = new P2Fixture();
        $before = $fixture->rows;
        $kernel = $fixture->kernel(resource: $this->resource($fixture, [
            new ResourceActionDefinition(
                'refuse',
                'Recusar',
                new PermissionName('items.update'),
                static fn (AdminRequestContext $context, AdminRecord|array $records): bool => false,
            ),
        ]));

        $response = $fixture->handle($kernel, 'POST', '/admin/items', [
            'csrf_token' => $fixture->csrf->issueToken(),
            'gtg_items_action' => 'refuse',
            'gtg_items_record_id' => 'r1',
        ]);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame($before, $fixture->rows);
        self::assertStringContainsString('A operação não foi concluída.', (string) $response->getBody());
    }

    public function testOnlyBooleanFalseChangesSuccessfulRedirect(): void
    {
        $handlers = [
            'true' => static fn (AdminRequestContext $context, AdminRecord|array $records): bool => true,
            'null' => static fn (AdminRequestContext $context, AdminRecord|array $records): mixed => null,
            'void' => static function (AdminRequestContext $context, AdminRecord|array $records): void {
            },
            'zero' => static fn (AdminRequestContext $context, AdminRecord|array $records): int => 0,
            'empty-string' => static fn (AdminRequestContext $context, AdminRecord|array $records): string => '',
            'empty-array' => static fn (AdminRequestContext $context, AdminRecord|array $records): array => [],
            'other' => static fn (AdminRequestContext $context, AdminRecord|array $records): string => 'completed',
            'false' => static fn (AdminRequestContext $context, AdminRecord|array $records): bool => false,
        ];

        foreach ($handlers as $id => $handler) {
            $fixture = new P2Fixture();
            $kernel = $fixture->kernel(resource: $this->resource($fixture, [
                new ResourceActionDefinition($id, 'Executar', new PermissionName('items.update'), $handler),
            ]));
            $response = $fixture->handle($kernel, 'POST', '/admin/items', [
                'csrf_token' => $fixture->csrf->issueToken(),
                'gtg_items_action' => $id,
                'gtg_items_record_id' => 'r1',
            ]);

            self::assertSame($id === 'false' ? 409 : 303, $response->getStatusCode(), $id);
        }
    }

    public function testFalseBulkAndConfirmedDestructiveActionsReturnConflictWithoutMutation(): void
    {
        foreach ([
            'bulk' => ['gtg_items_select_0' => '1', 'gtg_items_selected_id_0' => 'r1'],
            'destructive' => ['gtg_items_record_id' => 'r1', 'gtg_items_confirmed' => '1'],
        ] as $kind => $fields) {
            $fixture = new P2Fixture();
            $before = $fixture->rows;
            $calls = 0;
            $handler = static function (AdminRequestContext $context, AdminRecord|array $records) use (&$calls): bool {
                ++$calls;

                return false;
            };
            $action = $kind === 'bulk'
                ? new ResourceActionDefinition('refuse-bulk', 'Recusar lote', new PermissionName('items.update'), $handler, bulk: true)
                : new ResourceActionDefinition('refuse-delete', 'Recusar remoção', new PermissionName('items.delete'), $handler, destructive: true);
            $kernel = $fixture->kernel(resource: $this->resource($fixture, [$action]));
            $response = $fixture->handle($kernel, 'POST', '/admin/items', [
                'csrf_token' => $fixture->csrf->issueToken(),
                'gtg_items_action' => $action->id,
                ...$fields,
            ]);

            self::assertSame(409, $response->getStatusCode(), $kind);
            self::assertSame(1, $calls, $kind);
            self::assertSame($before, $fixture->rows, $kind);
        }
    }

    public function testCsrfPermissionTenantAndReplayChecksRunBeforeFalseHandler(): void
    {
        foreach (['missing-csrf', 'permission-denied', 'action-permission-denied', 'other-tenant', 'replay'] as $scenario) {
            $fixture = new P2Fixture();
            $before = $fixture->rows;
            $calls = 0;
            $handler = static function (AdminRequestContext $context, AdminRecord|array $records) use (&$calls): bool {
                ++$calls;

                return false;
            };
            $kernel = $fixture->kernel(resource: $this->resource($fixture, [
                new ResourceActionDefinition('refuse', 'Recusar', new PermissionName('items.update'), $handler),
            ]));
            $body = [
                'gtg_items_action' => 'refuse',
                'gtg_items_record_id' => $scenario === 'other-tenant' ? 'b1' : 'r1',
            ];
            if ($scenario !== 'missing-csrf') {
                $body['csrf_token'] = $fixture->csrf->issueToken();
            }
            if ($scenario === 'permission-denied') {
                $fixture->permissionGranted = false;
            } elseif ($scenario === 'action-permission-denied') {
                $fixture->deniedPermission = 'items.update';
            }

            $first = $fixture->handle($kernel, 'POST', '/admin/items', $body);
            if ($scenario === 'replay') {
                self::assertSame(409, $first->getStatusCode(), 'The first false handler result must be returned as a conflict.');
                $second = $fixture->handle($kernel, 'POST', '/admin/items', $body);
                self::assertSame(400, $second->getStatusCode(), 'A replay must be rejected before another handler call.');
                self::assertSame(1, $calls);
            } else {
                self::assertSame(match ($scenario) {
                    'permission-denied' => 403,
                    default => 400,
                }, $first->getStatusCode(), $scenario);
                self::assertSame(0, $calls, $scenario);
            }
            self::assertSame($before, $fixture->rows, $scenario);
        }
    }

    public function testUnexpectedHandlerExceptionKeepsTheGenericServerErrorPath(): void
    {
        $fixture = new P2Fixture();
        $kernel = $fixture->kernel(resource: $this->resource($fixture, [
            new ResourceActionDefinition(
                'explode',
                'Falhar',
                new PermissionName('items.update'),
                static function (AdminRequestContext $context, AdminRecord|array $records): never {
                    throw new RuntimeException('private handler detail');
                },
            ),
        ]));
        $response = $fixture->handle($kernel, 'POST', '/admin/items', [
            'csrf_token' => $fixture->csrf->issueToken(),
            'gtg_items_action' => 'explode',
            'gtg_items_record_id' => 'r1',
        ]);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('Confira o estado atual dos registros', (string) $response->getBody());
        self::assertStringNotContainsString('private handler detail', (string) $response->getBody());
    }

    /** @param list<ResourceActionDefinition> $actions */
    private function resource(P2Fixture $fixture, array $actions): ResourceDefinition
    {
        $base = $fixture->resource();

        return new ResourceDefinition(
            $base->id,
            $base->singular,
            $base->plural,
            $base->route,
            $base->fields,
            $base->detailFields,
            $base->grid,
            $base->createForm,
            $base->editForm,
            $base->permissions,
            $base->repository,
            $base->scope,
            $actions,
        );
    }
}
