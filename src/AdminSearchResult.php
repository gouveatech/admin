<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Context\TenantReference;
use GouveaTech\Authorization\Permission\PermissionName;
use InvalidArgumentException;

final class AdminSearchResult
{
    public function __construct(
        public readonly string $label,
        public readonly string $href,
        public readonly PermissionName $permission,
        public readonly ?TenantReference $tenant = null,
        public readonly ?string $summary = null,
    ) {
        if (trim($label) === '' || strlen($label) > 200 || ($summary !== null && strlen($summary) > 500)) {
            throw new InvalidArgumentException('Admin search result text is invalid.');
        }
        AdminUrl::assertInternalPath($href);
    }
}
