<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationResourceScope;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\FormBuilder\Definition\FormDefinition;
use GouveaTech\FormBuilder\Definition\HttpMethod;
use InvalidArgumentException;

/** Immutable declarative resource. Data access and business rules remain owned by the application. */
final class ResourceDefinition
{
    /** @var list<string> */
    public readonly array $fields;

    /** @var list<string> */
    public readonly array $detailFields;

    /** @var array<string, PermissionName> */
    public readonly array $permissions;

    /** @var list<ResourceActionDefinition> */
    public readonly array $actions;

    /**
     * @param array<array-key, mixed> $fields
     * @param array<array-key, mixed> $detailFields
     * @param array<array-key, mixed> $permissions operation value => application-defined permission
     * @param array<array-key, mixed> $actions
     */
    public function __construct(
        public readonly string $id,
        public readonly string $singular,
        public readonly string $plural,
        public readonly string $route,
        array $fields,
        array $detailFields,
        public readonly GridDefinition $grid,
        public readonly FormDefinition $createForm,
        public readonly FormDefinition $editForm,
        array $permissions,
        public readonly ResourceRepositoryInterface $repository,
        public readonly AuthorizationResourceScope $scope = AuthorizationResourceScope::TENANT_SCOPED,
        array $actions = [],
    ) {
        if (!preg_match('/\A[a-z][a-z0-9-]{0,63}\z/D', $id) || trim($singular) === '' || trim($plural) === ''
            || strlen($singular) > 120 || strlen($plural) > 120 || !AdminUrl::isInternalPath($route)
            || $route === '/' || str_ends_with($route, '/') || $grid->id !== $id || $grid->actions !== []
        ) {
            throw new InvalidArgumentException('Admin resource identity, route or grid definition is invalid.');
        }
        if ($createForm->method() !== HttpMethod::Post || $editForm->method() !== HttpMethod::Post
            || !$createForm->requiresCsrf() || !$editForm->requiresCsrf()
            || $createForm->actionUrl() !== null || $editForm->actionUrl() !== null
        ) {
            throw new InvalidArgumentException('Resource create and edit forms must POST with CSRF to their current same-origin route.');
        }
        if ($fields === [] || count($fields) > 200) {
            throw new InvalidArgumentException('Resource fields must be a non-empty unique list.');
        }
        $fieldSet = [];
        $checkedFields = [];
        foreach ($fields as $field) {
            if (!is_string($field)
                || !preg_match('/\A[a-z][a-zA-Z0-9_-]*(?:\.(?:[a-z][a-zA-Z0-9_-]*|\*))*\z/D', $field)
                || str_starts_with($field, '__gt_admin_')
                || isset($fieldSet[$field])
            ) {
                throw new InvalidArgumentException('Resource field names must be safe, unique and cannot use reserved names.');
            }
            $fieldSet[$field] = true;
            $checkedFields[] = $field;
        }
        foreach ([$createForm, $editForm] as $form) {
            foreach (array_keys($form->fields()) as $field) {
                if (!isset($fieldSet[$field])) {
                    throw new InvalidArgumentException('A resource form references a field outside the resource field list.');
                }
            }
        }
        $checkedDetailFields = [];
        $seenDetailFields = [];
        foreach ($detailFields as $field) {
            if (!is_string($field) || !isset($fieldSet[$field]) || isset($seenDetailFields[$field])) {
                throw new InvalidArgumentException('Resource detail fields must be declared resource fields.');
            }
            $seenDetailFields[$field] = true;
            $checkedDetailFields[] = $field;
        }
        foreach ($grid->columns as $column) {
            if (str_starts_with($column->id, 'gt-admin')) {
                throw new InvalidArgumentException('Grid column ids starting with "gt-admin" are reserved for the Admin.');
            }
            if (!isset($fieldSet[$column->field])) {
                throw new InvalidArgumentException('A grid column references an undeclared resource field.');
            }
        }
        foreach ($grid->searchFields as $field) {
            if (!isset($fieldSet[$field])) {
                throw new InvalidArgumentException('A grid search references an undeclared resource field.');
            }
        }
        foreach ($grid->filters as $filter) {
            if (!isset($fieldSet[$filter->field])) {
                throw new InvalidArgumentException('A grid filter references an undeclared resource field.');
            }
        }
        $checkedPermissions = [];
        foreach ($permissions as $operation => $permission) {
            if (!is_string($operation) || AdminOperation::tryFrom($operation) === null || !$permission instanceof PermissionName) {
                throw new InvalidArgumentException('Resource permissions must map known operations to PermissionName.');
            }
            $checkedPermissions[$operation] = $permission;
        }
        if (count($actions) > 50) {
            throw new InvalidArgumentException('A resource can define at most 50 custom actions.');
        }
        $actionIds = [];
        $checkedActions = [];
        foreach ($actions as $action) {
            if (!$action instanceof ResourceActionDefinition || isset($actionIds[$action->id])) {
                throw new InvalidArgumentException('Resource actions must be typed and have unique identifiers.');
            }
            $actionIds[$action->id] = true;
            $checkedActions[] = $action;
        }
        $this->fields = $checkedFields;
        $this->detailFields = $checkedDetailFields;
        $this->permissions = $checkedPermissions;
        $this->actions = $checkedActions;
    }

    public function permission(AdminOperation $operation): ?PermissionName
    {
        return $this->permissions[$operation->value] ?? null;
    }

    public function action(string $id): ?ResourceActionDefinition
    {
        foreach ($this->actions as $action) {
            if ($action->id === $id) {
                return $action;
            }
        }

        return null;
    }

    public function path(string $panelBasePath): string
    {
        return AdminUrl::join($panelBasePath, ltrim($this->route, '/'));
    }
}
