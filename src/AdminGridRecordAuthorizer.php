<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\GridAction;
use GouveaTech\DataGrid\RecordAuthorizerInterface;

final class AdminGridRecordAuthorizer implements RecordAuthorizerInterface
{
    public function __construct(
        private readonly ResourceDefinition $resource,
        private readonly AdminRequestContext $context,
        private readonly AdminAuthorization $authorization,
    ) {
    }

    public function allows(GridAction $action, array $record): bool
    {
        $definition = $this->resource->action($action->id);
        $id = $record[AdminGridDataSource::ID_FIELD] ?? null;
        return $definition !== null && is_string($id)
            && $this->authorization->allowsResource(
                $this->context,
                $this->resource,
                $definition->permission,
                $id,
                $this->resource->scope->value === 'tenant_scoped' ? $this->context->authorization->tenant : null,
            );
    }
}
