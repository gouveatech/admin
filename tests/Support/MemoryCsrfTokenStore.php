<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Support;

use GouveaTech\Security\Csrf\CsrfTokenStoreInterface;

final class MemoryCsrfTokenStore implements CsrfTokenStoreInterface
{
    /** @var array<string, int> */
    private array $tokens = [];

    public function all(): array
    {
        return $this->tokens;
    }

    public function add(string $token, int $expiresAt, int $now, int $maximum): void
    {
        foreach ($this->tokens as $stored => $expiry) {
            if ($expiry <= $now) {
                unset($this->tokens[$stored]);
            }
        }
        $this->tokens[$token] = $expiresAt;
        asort($this->tokens);
        while (count($this->tokens) > $maximum) {
            array_shift($this->tokens);
        }
    }

    public function clear(): void
    {
        $this->tokens = [];
    }
}
