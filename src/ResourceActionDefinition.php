<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use Closure;
use GouveaTech\Authorization\Permission\PermissionName;
use InvalidArgumentException;

/** A permission-checked POST action for one record or a bounded selection. */
final class ResourceActionDefinition
{
    public readonly string $confirmationLabel;

    private readonly bool $usesDefaultConfirmationLabel;

    /**
     * Returning exactly `false` marks the action as not completed. Other values, including `null` from a void handler,
     * preserve the successful completion behavior.
     *
     * @param Closure(AdminRequestContext, AdminRecord|list<AdminRecord>): mixed $handler
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly PermissionName $permission,
        public readonly Closure $handler,
        public readonly bool $bulk = false,
        public readonly bool $destructive = false,
        ?string $confirmationLabel = null,
    ) {
        $this->usesDefaultConfirmationLabel = $confirmationLabel === null;
        $this->confirmationLabel = $confirmationLabel ?? 'Confirm this action';
        if (!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $id) || trim($label) === '' || strlen($label) > 120
            || trim($this->confirmationLabel) === '' || strlen($this->confirmationLabel) > 160
        ) {
            throw new InvalidArgumentException('Admin resource action metadata is invalid.');
        }
    }

    public function usesDefaultConfirmationLabel(): bool
    {
        return $this->usesDefaultConfirmationLabel;
    }

    public function confirmationLabelOverride(): ?string
    {
        return $this->usesDefaultConfirmationLabel ? null : $this->confirmationLabel;
    }
}
