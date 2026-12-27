<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\DataGrid;
use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\GridColumn;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final class AdminGridFactory
{
    /** Column id reserved for the per-record view, edit and delete links rendered by the Admin. */
    public const RECORD_LINKS_COLUMN = 'gt-admin-record';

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

                    return self::runHandler($definition, $context, $records);
                }
                return self::runHandler($definition, $context, $source->recordFromRow($selected));
            };
            $actions[] = new GridAction(
                $definition->id,
                $definition->label,
                $endpoint,
                $handler,
                $definition->bulk,
                $definition->destructive,
                $definition->confirmationLabelOverride(),
                $visible,
            );
        }
        $grid = new GridDefinition(
            $baseGrid->id,
            $baseGrid->title,
            [...$baseGrid->columns, $this->recordLinksColumn($resource, $context, $endpoint)],
            $baseGrid->filters,
            $actions,
            $baseGrid->searchFields,
            $baseGrid->defaultSort,
            $baseGrid->pageSizes,
            $baseGrid->defaultPageSize,
            $baseGrid->maxPage,
            $baseGrid->maxSearchLength,
            $baseGrid->locale,
        );

        return new DataGrid($grid, $source);
    }

    /**
     * The kernel answers InvalidArgumentException (and DataGrid's InvalidGridStateException, a subclass) as a request
     * refused before anything ran. The same types raised by application code are unexpected failures that may follow a
     * partial effect, so they cross the grid under another type and reach the generic 500 path.
     *
     * @param AdminRecord|list<AdminRecord> $records
     */
    private static function runHandler(ResourceActionDefinition $definition, AdminRequestContext $context, AdminRecord|array $records): mixed
    {
        try {
            return ($definition->handler)($context, $records);
        } catch (InvalidArgumentException $exception) {
            throw new RuntimeException('An Admin action handler failed.', 0, $exception);
        }
    }

    /**
     * Each row links to its detail, edit and delete-confirmation pages; a link is rendered only when the current
     * permission allows the operation, and every route checks the permission again.
     */
    private function recordLinksColumn(ResourceDefinition $resource, AdminRequestContext $context, string $endpoint): GridColumn
    {
        $firstField = $resource->grid->columns[0]->field ?? null;
        $tenant = $resource->scope->value === 'tenant_scoped' ? $context->authorization->tenant : null;
        $formatter = function (mixed $value, array $row) use ($resource, $context, $endpoint, $firstField, $tenant): TrustedHtml {
            $id = $row[AdminGridDataSource::ID_FIELD] ?? null;
            if (!is_string($id) || !AdminRecord::isValidId($id)) {
                return TrustedHtml::text('');
            }
            $name = $firstField !== null && is_scalar($row[$firstField] ?? null) ? (string) $row[$firstField] : $id;
            $recordPath = AdminUrl::join($endpoint, rawurlencode($id));
            $links = [];
            foreach ([
                [AdminOperation::VIEW, $recordPath, 'Ver'],
                [AdminOperation::UPDATE, $recordPath . '/edit', 'Editar'],
                [AdminOperation::DELETE, $recordPath . '/delete', 'Excluir'],
            ] as [$operation, $href, $label]) {
                $permission = $resource->permission($operation);
                if ($permission === null || !$this->authorization->allowsResource($context, $resource, $permission, $id, $tenant)) {
                    continue;
                }
                $links[] = Element::render('a', Attributes::of([
                    'href' => $href,
                    'aria-label' => $label . ' ' . strtolower($resource->singular) . ': ' . $name,
                ])->withClass('gt-admin-record-link'), $label);
            }

            return $links === []
                ? TrustedHtml::text('')
                : Element::render('span', Attributes::of([])->withClass('gt-admin-record-links'), TrustedHtml::join(...$links));
        };

        return new GridColumn(
            self::RECORD_LINKS_COLUMN,
            'Registro',
            AdminGridDataSource::ID_FIELD,
            'custom',
            'start',
            'auto',
            true,
            false,
            false,
            false,
            1,
            '',
            $formatter,
        );
    }
}
