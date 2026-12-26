<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Security\Csrf\CsrfProtector;

/** Bounded replay store for applications using the standard PHP session handler. */
final class NativeSessionAdminPostReplayGuard implements AdminPostReplayGuardInterface
{
    public const DEFAULT_SESSION_KEY = '_gouveatech_admin_consumed_posts';

    private const MAX_TOKENS = 4096;

    public function __construct(private readonly string $sessionKey = self::DEFAULT_SESSION_KEY)
    {
        if (preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $sessionKey) !== 1) {
            throw new \InvalidArgumentException('The Admin replay session key is invalid.');
        }
    }

    public function consume(string $csrfToken): bool
    {
        if (preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $csrfToken) !== 1
            || !function_exists('session_status')
            || !defined('PHP_SESSION_ACTIVE')
            || session_status() !== PHP_SESSION_ACTIVE
            || !is_array($_SESSION ?? null)
        ) {
            return false;
        }

        $used = $_SESSION[$this->sessionKey] ?? [];
        if (!is_array($used)) {
            return false;
        }
        $now = time();
        foreach ($used as $digest => $expiresAt) {
            if (!is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1 || !is_int($expiresAt)) {
                return false;
            }
            if ($expiresAt <= $now) {
                unset($used[$digest]);
            }
        }

        $digest = hash('sha256', $csrfToken);
        if (isset($used[$digest]) || count($used) >= self::MAX_TOKENS) {
            $_SESSION[$this->sessionKey] = $used;
            return false;
        }

        $used[$digest] = $now + CsrfProtector::MAX_TTL_SECONDS;
        $_SESSION[$this->sessionKey] = $used;

        return true;
    }
}
