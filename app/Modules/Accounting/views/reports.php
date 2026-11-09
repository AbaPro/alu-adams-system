<?php use App\Core\View;use App\Modules\Accounting\ReportRepository as R; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Built from posted journal entries only. Drafts, pending entries and documents still waiting for posting are not included.')]) ?>
<?= View::partial('accounting::nav') ?>
<?php foreach(R::REPORTS as $kind=>[$label,$help]): if($kind==='account')continue; ?>
<div class="panel"><div class="panel-head"><a href="<?= route('gl.reports.show',['kind'=>$kind]) ?>"><?= e(t($label)) ?></a></div><div class="panel-body"><p><?= e(t($help)) ?></p></div></div>
<?php endforeach; ?>
<div class="panel"><div class="panel-head"><a href="<?= route('gl.lines') ?>"><?= e(t('General ledger')) ?></a></div><div class="panel-body"><p><?= e(t('Every posted line with filters and exports. Open an account in the chart of accounts for its statement with a running balance.')) ?></p></div></div>
