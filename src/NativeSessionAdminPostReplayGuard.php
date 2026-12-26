<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Security\Csrf\CsrfProtector;

/**
 * Bounded replay store for applications using the standard PHP session handler.
 *
 * With the CsrfProtector that issued the tokens, the guard forgets a consumed token as soon as the protector no
 * longer accepts it (expired or evicted from its bounded store): such a token can never be replayed, so the
 * remembered set stays as small as the protector's own store and a busy session is never locked out. Without a
 * protector, entries are kept for the maximum CSRF lifetime and the guard refuses new tokens when it is full.
 */
final class NativeSessionAdminPostReplayGuard implements AdminPostReplayGuardInterface
{
    public const DEFAULT_SESSION_KEY = '_gouveatech_admin_consumed_posts';
    public const MAX_TOKENS = 4096;
    private const PRUNE_THRESHOLD = 128;

    public function __construct(
        private readonly string $sessionKey = self::DEFAULT_SESSION_KEY,
        private readonly ?CsrfProtector $csrf = null,
    ) {
        if (preg_match('/\A[A-Za-z0-9_.:-]{1,128}\z/D', $sessionKey) !== 1) {
            throw new \InvalidArgumentException('The Admin replay session key is invalid.');
        }
    }

    public function consume(string $csrfToken): bool
    {
        if (!self::isToken($csrfToken)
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
        foreach ($used as $token => $expiresAt) {
            if (!is_string($token) || !self::isToken($token) || !is_int($expiresAt)) {
                return false;
            }
            if ($expiresAt <= $now) {
                unset($used[$token]);
            }
        }
        if (isset($used[$csrfToken])) {
            $_SESSION[$this->sessionKey] = $used;
            return false;
        }
        if ($this->csrf !== null && count($used) >= self::PRUNE_THRESHOLD) {
            foreach (array_keys($used) as $token) {
                if (!$this->csrf->verify($token)) {
                    unset($used[$token]);
                }
            }
        }
        if (count($used) >= self::MAX_TOKENS) {
            $_SESSION[$this->sessionKey] = $used;
            return false;
        }
        $used[$csrfToken] = $now + CsrfProtector::MAX_TTL_SECONDS;
        $_SESSION[$this->sessionKey] = $used;

        return true;
    }

    private static function isToken(string $token): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $token) === 1;
    }
}
