<?php
declare(strict_types=1);
namespace App\Modules\Dashboard;
use App\Core\{Controller,Export,HttpException,ListQuery};
final class KpiController extends Controller
{
 public function index(): void {$rows=MetricRepository::rows($_GET);$this->view('dashboard::kpis',['title'=>t('Operational KPI report'),'rows'=>$rows,'links'=>MetricRepository::links($rows),'area'=>MetricRepository::params($_GET)['f']['area'],'canExport'=>count(MetricRepository::available(true))>0]);}
 public function export(): void {if(!MetricRepository::available(true))throw new HttpException(403,'No source export permission.');$def=MetricRepository::definition(true);ListQuery::authorize($def,true);Export::stream($def,MetricRepository::params($_GET),(string)($_GET['format']??'csv'));}
}
