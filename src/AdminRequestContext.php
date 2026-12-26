<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Context\AuthorizationContext;
use GouveaTech\Authorization\Identity\AuthorizationPrincipal;
use InvalidArgumentException;

/** Trusted, per-request identity and tenant context supplied by the host application. */
final class AdminRequestContext
{
    public function __construct(
        #[\SensitiveParameter] public readonly AuthorizationPrincipal $principal,
        #[\SensitiveParameter] public readonly AuthorizationContext $authorization,
        public readonly string $displayName,
        public readonly ?string $profileUrl = null,
    ) {
        if (trim($displayName) === '' || strlen($displayName) > 160 || preg_match('//u', $displayName) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $displayName) === 1
        ) {
            throw new InvalidArgumentException('The administrator display name is invalid.');
        }
        if ($profileUrl !== null && !AdminUrl::isInternalPath($profileUrl)) {
            throw new InvalidArgumentException('The profile URL must be a safe same-origin path.');
        }
    }
}
