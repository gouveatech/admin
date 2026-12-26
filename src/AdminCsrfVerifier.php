<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\DataGrid\CsrfVerifierInterface;
use GouveaTech\Security\Csrf\CsrfProtector;

final class AdminCsrfVerifier implements CsrfVerifierInterface
{
    public function __construct(
        private readonly CsrfProtector $protector,
        private readonly AdminPostReplayGuardInterface $replayGuard,
    ) {
    }

    public function verify(mixed $candidate): bool
    {
        return is_string($candidate) && $this->protector->verify($candidate) && $this->replayGuard->consume($candidate);
    }
}
