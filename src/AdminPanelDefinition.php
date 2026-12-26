<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Authorization\Permission\PermissionName;
use GouveaTech\Ui\Theme\ThemeMode;
use InvalidArgumentException;

/** Immutable app-facing panel configuration. */
final class AdminPanelDefinition
{
    /** @var list<NavigationGroup> */
    public readonly array $navigation;

    /** @param array<array-key, mixed> $navigation */
    public function __construct(
        public readonly string $title,
        public readonly string $brand,
        public readonly string $basePath,
        public readonly ThemeMode $theme,
        array $navigation,
        public readonly PermissionName $dashboardPermission,
        public readonly ?AdminDashboardProviderInterface $dashboardProvider = null,
        public readonly ?AdminSearchProviderInterface $searchProvider = null,
        public readonly ?PermissionName $searchPermission = null,
        public readonly string $stylesheetHref = '/assets/gouveatech/admin/admin.css',
        public readonly ?AdminComponentRendererInterface $components = null,
        public readonly ?string $progressiveScriptHref = null,
    ) {
        if (trim($title) === '' || strlen($title) > 160 || trim($brand) === '' || strlen($brand) > 100
            || !AdminUrl::isInternalPath($basePath) || $basePath === '/' || str_ends_with($basePath, '/')
            || count($navigation) > 50
        ) {
            throw new InvalidArgumentException('Admin panel title, brand, base path or navigation is invalid.');
        }
        if (($searchProvider === null) !== ($searchPermission === null)) {
            throw new InvalidArgumentException('Global search needs both a provider and an application-defined permission.');
        }
        AdminUrl::assertInternalPath($stylesheetHref);
        if ($progressiveScriptHref !== null) {
            AdminUrl::assertInternalPath($progressiveScriptHref);
        }
        $groupLabels = [];
        $itemIds = [];
        $checkedNavigation = [];
        foreach ($navigation as $group) {
            if (!$group instanceof NavigationGroup || isset($groupLabels[strtolower($group->label)])) {
                throw new InvalidArgumentException('Admin navigation groups must be typed and have unique labels.');
            }
            $groupLabels[strtolower($group->label)] = true;
            $checkedNavigation[] = $group;
            foreach ($group->items as $item) {
                if (isset($itemIds[$item->id])) {
                    throw new InvalidArgumentException('Admin navigation item ids must be unique across groups.');
                }
                $itemIds[$item->id] = true;
            }
        }
        $this->navigation = $checkedNavigation;
    }
}
