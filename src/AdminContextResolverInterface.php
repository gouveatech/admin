<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use Psr\Http\Message\ServerRequestInterface;

/** Resolves identity and tenant from trusted authentication state, never from query or form fields. */
interface AdminContextResolverInterface
{
    public function resolve(ServerRequestInterface $request): ?AdminRequestContext;
}
