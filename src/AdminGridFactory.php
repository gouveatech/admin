<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridDefinition;
use LogicException;

final class AdminGridFactory
{
    public function __construct(private readonly AdminAuthorization $authorization)
    {
    }

    public function create(ResourceDefinition $resource, AdminRequestContext $context, string $endpoint): DataGrid
    {
        AdminUrl::assertInternalPath($endpoint);
        $baseGrid = $resource->grid;
        $source = new AdminGridDataSource($resource, $context, $this->authorization);
        $actions = [];
        foreach ($resource->actions as $definition) {
            $visible = function (array $row) use ($definition, $resource, $context): bool {
                $id = $row[AdminGridDataSource::ID_FIELD] ?? null;
                return is_string($id) && $this->authorization->allowsResource(
                    $context,
                    $resource,
                    $definition->permission,
                    $id,
                    $resource->scope->value === 'tenant_scoped' ? $context->authorization->tenant : null,
                );
            };
            $handler = function (array $selected) use ($definition, $source, $context): mixed {
                if ($definition->bulk) {
                    $records = [];
                    foreach ($selected as $row) {
                        if (!is_array($row)) {
                            throw new LogicException('Bulk action payload is invalid.');
                        }
                        $records[] = $source->recordFromRow($row);
                    }

                    return ($definition->handler)($context, $records);
                }
                return ($definition->handler)($context, $source->recordFromRow($selected));
            };
            $actions[] = new GridAction(
                $definition->id,
                $definition->label,
                $endpoint,
                $handler,
                $definition->bulk,
                $definition->destructive,
                $definition->confirmationLabel,
                $visible,
            );
        }
        $grid = new GridDefinition(
            $baseGrid->id,
            $baseGrid->title,
            $baseGrid->columns,
            $baseGrid->filters,
            $actions,
            $baseGrid->searchFields,
            $baseGrid->defaultSort,
            $baseGrid->pageSizes,
            $baseGrid->defaultPageSize,
            $baseGrid->maxPage,
            $baseGrid->maxSearchLength,
        );

        return new DataGrid($grid, $source);
    }
}
