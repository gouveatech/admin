<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Unit;

use GouveaTech\Admin\NativeSessionAdminPostReplayGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NativeSessionAdminPostReplayGuardTest extends TestCase
{
    private string $sessionId;
    private string $originalSavePath;

    protected function setUp(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            throw new RuntimeException('The replay guard test requires a fresh PHP session.');
        }
        $originalSavePath = session_save_path();
        if ($originalSavePath === false) {
            throw new RuntimeException('The replay guard test could not read the original session path.');
        }
        $this->originalSavePath = $originalSavePath;
        if (session_save_path(sys_get_temp_dir()) === false) {
            throw new RuntimeException('The replay guard test could not configure its temporary session path.');
        }
        $this->sessionId = 'gt-admin-' . bin2hex(random_bytes(8));
        session_id($this->sessionId);
        if (!session_start()) {
            throw new RuntimeException('The replay guard test session could not start.');
        }
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        session_id('');
        session_save_path($this->originalSavePath);
    }

    public function testSessionGuardConsumesAValidatedTokenExactlyOnce(): void
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $guard = new NativeSessionAdminPostReplayGuard();

        self::assertTrue($guard->consume($token));
        self::assertFalse($guard->consume($token));
    }

    public function testMalformedTokenAndCorruptSessionStateFailClosed(): void
    {
        $guard = new NativeSessionAdminPostReplayGuard();
        self::assertFalse($guard->consume('bad-token'));

        $_SESSION[NativeSessionAdminPostReplayGuard::DEFAULT_SESSION_KEY] = ['not-a-sha256-digest' => time() + 60];
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        self::assertFalse($guard->consume($token));
    }
}
