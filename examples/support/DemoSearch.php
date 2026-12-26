<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Admin\AdminSearchProviderInterface;
use GouveaTech\Admin\AdminSearchResult;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Permission\PermissionName;

final class DemoSearch implements AdminSearchProviderInterface
{
    public function __construct(private readonly DemoRepository $repository)
    {
    }

    public function search(AdminRequestContext $context, string $query): array
    {
        $results = [];
        foreach ($this->repository->search($context, $query) as $record) {
            if ($record->tenant === null) {
                continue;
            }
            $name = $record->values['name'] ?? null;
            $status = $record->values['status'] ?? null;
            if (!is_string($name) || !is_string($status)) {
                continue;
            }
            $results[] = new AdminSearchResult(
                $name . ' (' . $status . ')',
                '/admin/records/' . rawurlencode($record->id),
                new PermissionName('records.view'),
                $record->tenant,
                'Registro sintético do tenant ativo.',
            );
        }

        return $results;
    }
}
