<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Ui\Html\TrustedHtml;

/** Optional app-owned renderer for named shell slots; returned markup is trusted application code. */
interface AdminComponentRendererInterface
{
    /** @param array<string, mixed> $data */
    public function render(string $slot, AdminRequestContext $context, array $data = []): ?TrustedHtml;
}
