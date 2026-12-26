<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Contract\AuthorizationManagerInterface;
use GouveaTech\Authorization\Contract\TenantMembershipProviderInterface;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Authorization\Request\AuthorizationRequest;
use GouveaTech\Authorization\Request\AuthorizationResource;
use GouveaTech\Authorization\Request\AuthorizationResourceScope;
use Throwable;

/** Small fail-closed adapter used consistently by routes, menus, dashboards and grid actions. */
final class AdminAuthorization
{
    public function __construct(
        private readonly AuthorizationManagerInterface $manager,
        private readonly ?TenantMembershipProviderInterface $membership = null,
    ) {
    }

    public function allows(
        AdminRequestContext $context,
        PermissionName $permission,
        string $resourceType,
        string $identifier,
        AuthorizationResourceScope $scope = AuthorizationResourceScope::GLOBAL,
        ?TenantReference $recordTenant = null,
    ): bool {
        $tenant = null;
        if ($scope === AuthorizationResourceScope::TENANT_SCOPED) {
            $tenant = $context->authorization->tenant;
            if ($tenant === null || $this->membership === null) {
                return false;
            }
            if ($recordTenant !== null && !$recordTenant->equals($tenant)) {
                return false;
            }
            try {
                if (!$this->membership->belongsTo($context->principal, $tenant)) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        } elseif ($recordTenant !== null) {
            return false;
        }

        try {
            return $this->manager->allows(new AuthorizationRequest(
                $context->principal,
                $permission,
                $context->authorization,
                new AuthorizationResource($resourceType, $identifier, null, $tenant, null, $scope),
            ));
        } catch (Throwable) {
            return false;
        }
    }

    public function allowsResource(
        AdminRequestContext $context,
        ResourceDefinition $resource,
        PermissionName $permission,
        string $identifier,
        ?TenantReference $recordTenant = null,
    ): bool {
        return $this->allows(
            $context,
            $permission,
            'admin.resource.' . $resource->id,
            $identifier,
            $resource->scope,
            $recordTenant,
        );
    }

    public function ownsRecord(AdminRequestContext $context, ResourceDefinition $resource, AdminRecord $record): bool
    {
        if ($resource->scope === AuthorizationResourceScope::TENANT_SCOPED) {
            $tenant = $context->authorization->tenant;
            return $tenant !== null && $record->tenant !== null && $tenant->equals($record->tenant)
                && $this->membership !== null && $this->isMember($context->principal, $tenant);
        }

        return $record->tenant === null;
    }

    public function tenantAvailable(AdminRequestContext $context, AuthorizationResourceScope $scope): bool
    {
        if ($scope === AuthorizationResourceScope::GLOBAL) {
            return true;
        }
        $tenant = $context->authorization->tenant;

        return $tenant !== null && $this->membership !== null && $this->isMember($context->principal, $tenant);
    }

    private function isMember(AuthorizationPrincipal $principal, TenantReference $tenant): bool
    {
        try {
            return $this->membership?->belongsTo($principal, $tenant) ?? false;
        } catch (Throwable) {
            return false;
        }
    }
}
