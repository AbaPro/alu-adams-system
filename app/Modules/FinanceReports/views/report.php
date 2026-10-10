<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>'<a class="btn btn-light" href="'.route('finance.reports.index').'">'.e(t('Finance reports')).'</a>']) ?>
<div class="panel"><div class="panel-body"><p><?= e($help) ?></p><p><?= e(t('Amounts belong to the currency on each row. Export access also requires permission to export the source records.')) ?></p>
<?php if($kind==='accounts'): ?><p><?= e(t('Balanced means the account cache and ledger agree; it does not confirm the external bank statement or a physical cash count. Investigate differences against supporting papers. Real cash corrections use an approved balance adjustment.')) ?></p><?php endif; ?>
</div></div>
<?= View::partial('partials/list',['list'=>'finance_report_'.$kind]) ?>
