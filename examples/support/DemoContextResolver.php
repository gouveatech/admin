<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Admin\AdminContextResolverInterface;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use Psr\Http\Message\ServerRequestInterface;

/** Reads a server-side synthetic login selection; request query and form values never choose the tenant. */
final class DemoContextResolver implements AdminContextResolverInterface
{
    public function resolve(ServerRequestInterface $request): ?AdminRequestContext
    {
        $actor = $_SESSION['admin_demo_actor'] ?? null;
        if (!is_string($actor)) {
            return null;
        }
        $tenant = match ($actor) {
            'owner-a', 'editor-a' => 'tenant-a',
            'viewer-b' => 'tenant-b',
            default => null,
        };
        $name = match ($actor) {
            'owner-a' => 'Owner A (tenant-a)',
            'editor-a' => 'Editor A (tenant-a)',
            'viewer-b' => 'Viewer B (tenant-b)',
            default => null,
        };
        if ($tenant === null || $name === null) {
            return null;
        }

        $principal = new AuthorizationPrincipal('user', $actor, 'admin-demo', 'v1');
        return new AdminRequestContext(
            $principal,
            new AuthorizationContext(new TenantReference('text', $tenant)),
            $name,
        );
    }
}
