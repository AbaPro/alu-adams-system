<?php
declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Controller;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $this->view('dashboard::index', ['title' => t('Dashboard'), 'stats' => DashboardRepository::stats(), 'deadlines' => DashboardRepository::deadlines(), 'metrics'=>can('dashboard.kpis.view')?MetricRepository::rows():[]]);
    }
}
