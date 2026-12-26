<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\GridQuery;
use GouveaTech\FormBuilder\Submission\ValidatedData;

/**
 * Application-owned persistence boundary. Implementations must scope queries, counts and lookups by the trusted
 * context tenant, and assign tenant ownership from that context on create; request fields are never tenant input.
 */
interface ResourceRepositoryInterface
{
    public function page(ResourceDefinition $resource, AdminRequestContext $context, GridQuery $query): ResourcePage;

    public function find(ResourceDefinition $resource, AdminRequestContext $context, string $id): ?AdminRecord;

    public function create(ResourceDefinition $resource, AdminRequestContext $context, ValidatedData $data): AdminRecord;

    public function update(ResourceDefinition $resource, AdminRequestContext $context, string $id, ValidatedData $data): ?AdminRecord;

    public function delete(ResourceDefinition $resource, AdminRequestContext $context, string $id): bool;
}
