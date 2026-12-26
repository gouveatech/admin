<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

/** Atomically accepts each validated CSRF token at most once for state-changing Admin requests. */
interface AdminPostReplayGuardInterface
{
    public function consume(string $csrfToken): bool;
}
