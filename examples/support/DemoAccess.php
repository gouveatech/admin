<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\PermissionAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\RoleAssignmentProviderInterface;
use GouveaTech\Authorization\Contract\TenantMembershipProviderInterface;
use GouveaTech\Authorization\Decision\AuthorizationVote;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Role\RoleName;

/** Static permissions for synthetic local demonstration identities only. */
final class DemoAccess implements PermissionAssignmentProviderInterface, RoleAssignmentProviderInterface, TenantMembershipProviderInterface
{
    private const PERMISSIONS = [
        'owner-a' => ['admin.dashboard', 'records.index', 'records.view', 'records.create', 'records.update', 'records.delete', 'records.close'],
        'editor-a' => ['admin.dashboard', 'records.index', 'records.view', 'records.create', 'records.update', 'records.close'],
        'viewer-b' => ['admin.dashboard', 'records.index', 'records.view'],
    ];

    public function directVotesFor(AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return in_array($permission->value, self::PERMISSIONS[$principal->identifier] ?? [], true)
            ? [AuthorizationVote::GRANT]
            : [];
    }

    public function roleVotesFor(RoleName $role, AuthorizationPrincipal $principal, PermissionName $permission, AuthorizationContext $context): iterable
    {
        return [];
    }

    public function rolesFor(AuthorizationPrincipal $principal, AuthorizationContext $context): iterable
    {
        return [];
    }

    public function belongsTo(AuthorizationPrincipal $principal, TenantReference $tenant): bool
    {
        $expected = match ($principal->identifier) {
            'owner-a', 'editor-a' => 'tenant-a',
            'viewer-b' => 'tenant-b',
            default => null,
        };

        return $expected !== null && $tenant->type === 'text' && hash_equals($expected, $tenant->value);
    }
}
