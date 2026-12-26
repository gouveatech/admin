<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Dashboards\DashboardResources;
use GouveaTech\DataGrid\GridDefinition;
use GouveaTech\DesignSystem\Stylesheet;
use GouveaTech\FormBuilder\FormBuilderResources;
use GouveaTech\Ui\UiResources;
use ReflectionClass;
use RuntimeException;

/** Deterministic external CSS bundle for the framework components used by the Admin renderer. */
final class AdminStylesheet
{
    private function __construct()
    {
    }

    public static function stylesheet(): Stylesheet
    {
        return new Stylesheet(self::contents());
    }

    public static function contents(): string
    {
        $gridFile = (new ReflectionClass(GridDefinition::class))->getFileName();
        if (!is_string($gridFile)) {
            throw new RuntimeException('The DataGrid component source is unavailable.');
        }
        $gridRoot = dirname(dirname($gridFile));
        $dashboardFile = DashboardResources::root() . DIRECTORY_SEPARATOR . DashboardResources::STYLESHEET;
        $adminFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'css'
            . DIRECTORY_SEPARATOR . 'admin.css';

        return implode("\n", [
            UiResources::foundation()->css,
            UiResources::stylesheet()->css,
            FormBuilderResources::stylesheet(),
            self::read($gridRoot . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'datagrid.css'),
            self::read($dashboardFile),
            self::read($adminFile),
        ]);
    }

    private static function read(string $path): string
    {
        $contents = file_get_contents($path);
        if (!is_string($contents)) {
            throw new RuntimeException('A required Admin component stylesheet is unavailable.');
        }

        return $contents;
    }
}
