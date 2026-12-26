<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

interface AdminSearchProviderInterface
{
    /**
     * Return only records visible in the trusted context; the panel checks each item's permission again.
     * @return list<AdminSearchResult>
     */
    public function search(AdminRequestContext $context, string $query): array;
}
