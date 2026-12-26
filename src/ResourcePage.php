<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use InvalidArgumentException;

/** Tenant-scoped page supplied by an application repository. */
final class ResourcePage
{
    /** @var list<AdminRecord> */
    public readonly array $records;

    /** @param array<array-key, mixed> $records */
    public function __construct(
        array $records,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
    ) {
        if ($total < count($records) || $page < 1 || $perPage < 1 || count($records) > $perPage) {
            throw new InvalidArgumentException('Admin resource page totals are inconsistent.');
        }
        $checkedRecords = [];
        foreach ($records as $record) {
            if (!$record instanceof AdminRecord) {
                throw new InvalidArgumentException('Admin resource pages may contain only AdminRecord values.');
            }
            $checkedRecords[] = $record;
        }
        $this->records = $checkedRecords;
    }
}
