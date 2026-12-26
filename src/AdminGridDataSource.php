<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\DataSourceInterface;
use GouveaTech\DataGrid\GridQuery;
use GouveaTech\DataGrid\GridResult;
use GouveaTech\DataGrid\RecordLookupInterface;
use GouveaTech\Admin\Exception\AccessDeniedException;
use LogicException;

/** Adapts the application repository to DataGrid and rejects records outside the trusted tenant. */
final class AdminGridDataSource implements DataSourceInterface, RecordLookupInterface
{
    public const ID_FIELD = '__gt_admin_id';

    public function __construct(
        private readonly ResourceDefinition $resource,
        private readonly AdminRequestContext $context,
        private readonly AdminAuthorization $authorization,
    ) {
        $this->assertTenantContext();
    }

    public function fetch(GridQuery $query): GridResult
    {
        if ($query->definition->id !== $this->resource->id) {
            throw new LogicException('Grid query belongs to a different resource.');
        }
        $page = $this->resource->repository->page($this->resource, $this->context, $query);
        if ($page->page !== $query->state->page || $page->perPage !== $query->state->perPage) {
            throw new LogicException('The resource repository returned an inconsistent page.');
        }
        $items = [];
        foreach ($page->records as $record) {
            $this->assertRecord($record);
            $items[] = [self::ID_FIELD => $record->id] + $record->values;
        }

        return new GridResult($items, $page->total, $page->page, $page->perPage);
    }

    /** @param list<string> $ids
     *  @return list<array<string, mixed>>
     */
    public function findByIds(array $ids): array
    {
        $records = [];
        foreach ($ids as $id) {
            $record = $this->resource->repository->find($this->resource, $this->context, $id);
            if ($record === null) {
                continue;
            }
            if ($record->id !== $id) {
                throw new AccessDeniedException('The resource repository returned a different record than requested.');
            }
            $this->assertRecord($record);
            $records[] = [self::ID_FIELD => $record->id] + $record->values;
        }

        return $records;
    }

    /** @param array<mixed> $record */
    public function idOf(array $record): string
    {
        $id = $record[self::ID_FIELD] ?? null;
        if (!is_string($id)) {
            throw new LogicException('A grid record has no trusted Admin record id.');
        }

        return $id;
    }

    /** @param array<mixed> $row */
    public function recordFromRow(array $row): AdminRecord
    {
        $id = $this->idOf($row);
        unset($row[self::ID_FIELD]);
        $record = new AdminRecord(
            $id,
            $this->resource->scope->value === 'tenant_scoped' ? $this->context->authorization->tenant : null,
            $row,
        );
        $this->assertRecord($record);

        return $record;
    }

    private function assertTenantContext(): void
    {
        if (!$this->authorization->tenantAvailable($this->context, $this->resource->scope)) {
            throw new AccessDeniedException('Tenant scope is unavailable for this resource.');
        }
    }

    private function assertRecord(AdminRecord $record): void
    {
        if (!$this->authorization->ownsRecord($this->context, $this->resource, $record)) {
            throw new AccessDeniedException('Resource record is outside the trusted tenant scope.');
        }
    }
}
