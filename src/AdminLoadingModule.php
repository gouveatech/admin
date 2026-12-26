<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use RuntimeException;

/** Source of the optional external POST progress announcer. */
final class AdminLoadingModule
{
    private function __construct()
    {
    }

    public static function contents(): string
    {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'js'
            . DIRECTORY_SEPARATOR . 'admin-loading.mjs';
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException('The optional Admin loading module is unavailable.');
        }
        return $contents;
    }
}
