<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Permission\PermissionName;
use InvalidArgumentException;

final class NavigationItem
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $href,
        public readonly ?PermissionName $permission = null,
        public readonly ?string $resourceId = null,
    ) {
        if (!preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/D', $id) || trim($label) === '' || strlen($label) > 120) {
            throw new InvalidArgumentException('Admin navigation item metadata is invalid.');
        }
        AdminUrl::assertInternalPath($href);
        if ($resourceId !== null && !preg_match('/\A[a-z][a-z0-9-]{0,63}\z/D', $resourceId)) {
            throw new InvalidArgumentException('Admin navigation resource id is invalid.');
        }
        if ($permission === null && $resourceId === null) {
            throw new InvalidArgumentException('Every admin navigation item needs an application permission or a resource permission.');
        }
    }
}
