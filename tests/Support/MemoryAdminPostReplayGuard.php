<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Support;

use GouveaTech\Admin\AdminPostReplayGuardInterface;

final class MemoryAdminPostReplayGuard implements AdminPostReplayGuardInterface
{
    /** @var array<string, true> */
    private array $used = [];

    public function consume(string $csrfToken): bool
    {
        if (isset($this->used[$csrfToken])) {
            return false;
        }

        $this->used[$csrfToken] = true;

        return true;
    }
}
