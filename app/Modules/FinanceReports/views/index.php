<?php use App\Core\View; use App\Modules\FinanceReports\ReportRepository as R; ?>
<?= View::partial('partials/page_header',['title'=>$title]) ?>
<?= View::partial('finance::nav') ?>
<div class="panel"><div class="panel-body"><p><?= e(t('Reports use your access to the underlying records. Keep each currency separate when comparing or totaling exports. Aging shows current outstanding balances against today; it is not a historical snapshot.')) ?></p></div></div>
<?php foreach(R::REPORTS as $kind=>[$label,$permission,$help]): if(!can($permission))continue; ?>
<div class="panel"><div class="panel-head"><a href="<?= route('finance.reports.show',['kind'=>$kind]) ?>"><?= e(t($label)) ?></a></div><div class="panel-body"><p><?= e(t($help)) ?></p></div></div>
<?php endforeach; ?>
