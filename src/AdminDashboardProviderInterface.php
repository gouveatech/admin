<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Dashboards\Dashboard;

/** Builds display data from application-owned and already tenant-scoped sources. */
interface AdminDashboardProviderInterface
{
    public function dashboard(AdminRequestContext $context): Dashboard;
}
