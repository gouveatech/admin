<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Tests\Unit;

use GouveaTech\Admin\AdminStylesheet;
use GouveaTech\Admin\AdminLoadingModule;
use PHPUnit\Framework\TestCase;

final class AdminStylesheetTest extends TestCase
{
    public function testBundleContainsPublishedFrameworkLayersAndIsDeterministic(): void
    {
        $first = AdminStylesheet::contents();
        $second = AdminStylesheet::stylesheet()->css;

        self::assertSame($first, $second);
        self::assertStringContainsString('.gt-ui-container--sm', $first);
        self::assertStringContainsString('.gt-fb', $first);
        self::assertStringContainsString('.gt-datagrid', $first);
        self::assertStringContainsString('.gt-dashboard', $first);
        self::assertStringContainsString('.gt-admin-shell', $first);
        self::assertStringNotContainsString('@import', strtolower($first));
        self::assertSame(hash('sha256', $first), AdminStylesheet::stylesheet()->sha256());
    }

    public function testOptionalProgressModuleIsExternalAndOnlyAnnouncesPost(): void
    {
        $module = AdminLoadingModule::contents();

        self::assertStringContainsString("form.method.toLowerCase() === 'get'", $module);
        self::assertStringContainsString("form.setAttribute('aria-busy', 'true')", $module);
        self::assertStringContainsString("status.setAttribute('role', 'status')", $module);
        self::assertStringContainsString('Processando…', $module);
    }
}
