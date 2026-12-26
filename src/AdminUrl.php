<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use InvalidArgumentException;

final class AdminUrl
{
    public static function isInternalPath(string $path): bool
    {
        return $path !== ''
            && str_starts_with($path, '/')
            && !str_starts_with($path, '//')
            && strlen($path) <= 2048
            && preg_match('/[\x00-\x20\x7f\\\\]/', $path) !== 1
            && preg_match('/[<>"\'&]/', $path) !== 1
            && preg_match('/%(?:2f|5c|00)/i', $path) !== 1
            && preg_match('/(?:\A|\/)\.\.?(?:\/|\z)/', rawurldecode($path)) !== 1
            && !str_contains($path, '?')
            && !str_contains($path, '#');
    }

    public static function assertInternalPath(string $path): void
    {
        if (!self::isInternalPath($path)) {
            throw new InvalidArgumentException('Admin URLs must be safe same-origin paths.');
        }
    }

    public static function join(string $base, string $relative): string
    {
        self::assertInternalPath($base);
        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, '?') || str_contains($relative, '#')) {
            throw new InvalidArgumentException('Admin route suffixes must be non-empty relative paths.');
        }
        $path = rtrim($base, '/') . '/' . $relative;
        self::assertInternalPath($path);

        return $path;
    }
}
