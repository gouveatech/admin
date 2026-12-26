<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use InvalidArgumentException;

final class NavigationGroup
{
    /** @var list<NavigationItem> */
    public readonly array $items;

    /** @param array<array-key, mixed> $items */
    public function __construct(public readonly string $label, array $items)
    {
        if (trim($label) === '' || strlen($label) > 120 || $items === [] || count($items) > 100) {
            throw new InvalidArgumentException('Admin navigation groups need a bounded label and items.');
        }
        $ids = [];
        $checkedItems = [];
        foreach ($items as $item) {
            if (!$item instanceof NavigationItem || isset($ids[$item->id])) {
                throw new InvalidArgumentException('Admin navigation items must be typed and unique in a group.');
            }
            $ids[$item->id] = true;
            $checkedItems[] = $item;
        }
        $this->items = $checkedItems;
    }
}
