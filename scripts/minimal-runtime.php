<?php

declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

$classes = [
    GouveaTech\Admin\AdminKernel::class,
    GouveaTech\Admin\AdminPanelDefinition::class,
    GouveaTech\Admin\AdminStylesheet::class,
    GouveaTech\Admin\ResourceDefinition::class,
    GouveaTech\Authorization\Authorization\AuthorizationManager::class,
    GouveaTech\DataGrid\DataGrid::class,
    GouveaTech\Dashboards\DashboardRenderer::class,
    GouveaTech\FormBuilder\Render\FormRenderer::class,
    GouveaTech\Ui\Ui::class,
];
foreach ($classes as $class) {
    if (!class_exists($class) && !interface_exists($class)) {
        fwrite(STDERR, 'Runtime class could not be autoloaded: ' . $class . "\n");
        exit(1);
    }
}
foreach ([
    'GouveaTech\\Console\\CommandInterface',
    'GouveaTech\\Generators\\Filesystem\\ProjectWriter',
] as $optionalClass) {
    if (class_exists($optionalClass) || interface_exists($optionalClass)) {
        fwrite(STDERR, 'Optional integration was installed in the runtime-only autoload: ' . $optionalClass . "\n");
        exit(1);
    }
}
$css = GouveaTech\Admin\AdminStylesheet::contents();
foreach (['.gt-admin-shell', '.gt-datagrid', '.gt-fb', '.gt-dashboard'] as $selector) {
    if (!str_contains($css, $selector)) {
        fwrite(STDERR, 'Runtime stylesheet bundle is missing ' . $selector . ".\n");
        exit(1);
    }
}

fwrite(STDOUT, 'Runtime-only autoload and stylesheet bundle passed for ' . count($classes) . " classes.\n");
