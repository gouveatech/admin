<?php

declare(strict_types=1);

namespace GouveaTech\Admin\Demo;

use GouveaTech\Admin\AdminDashboardProviderInterface;
use GouveaTech\Admin\AdminRequestContext;
use GouveaTech\Dashboards\Dashboard;
use GouveaTech\Dashboards\KpiCard;

final class DemoDashboard implements AdminDashboardProviderInterface
{
    public function __construct(private readonly DemoRepository $repository)
    {
    }

    public function dashboard(AdminRequestContext $context): Dashboard
    {
        return new Dashboard('Visão geral', [
            new KpiCard('Registros abertos', (string) $this->repository->countOpen($context), 'Contagem sintética no tenant ativo.'),
        ]);
    }
}
