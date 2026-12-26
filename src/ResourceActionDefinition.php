<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use Closure;
use GouveaTech\Authorization\Permission\PermissionName;
use InvalidArgumentException;

/** A permission-checked POST action for one record or a bounded selection. */
final class ResourceActionDefinition
{
    /**
     * @param Closure(AdminRequestContext, AdminRecord|list<AdminRecord>): mixed $handler
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly PermissionName $permission,
        public readonly Closure $handler,
        public readonly bool $bulk = false,
        public readonly bool $destructive = false,
        public readonly string $confirmationLabel = 'Confirm this action',
    ) {
        if (!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $id) || trim($label) === '' || strlen($label) > 120
            || trim($confirmationLabel) === '' || strlen($confirmationLabel) > 160
        ) {
            throw new InvalidArgumentException('Admin resource action metadata is invalid.');
        }
    }
}
