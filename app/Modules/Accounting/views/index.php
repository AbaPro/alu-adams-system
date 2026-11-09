<?php use App\Core\View;$actions='';if(can('gl.journals.create'))$actions.='<a class="btn btn-primary" href="'.route('gl.journals.create').'">'.e(t('New journal entry')).'</a>';if(can('gl.journals.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'journal_lines']).'">'.e(t('Import journal lines')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('The general ledger. Approved bills, invoices, payments, collections, advances and valued stock movements post here automatically; use manual entries for openings, depreciation, accruals and corrections.'),'actions'=>$actions]) ?>
<?= View::partial('accounting::nav') ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
<dt><?= e(t('Manual drafts')) ?></dt><dd><?= (int)$summary['draft'] ?></dd>
<dt><?= e(t('Waiting for approval')) ?></dt><dd><?= (int)$summary['pending'] ?></dd>
<dt><?= e(t('Documents waiting for ledger posting')) ?></dt><dd><?php if(can('gl.sync') && $summary['exceptions']): ?><a href="<?= route('gl.exceptions') ?>"><?= (int)$summary['exceptions'] ?></a><?php else: ?><?= (int)$summary['exceptions'] ?><?php endif; ?></dd>
<dt><?= e(t('Last automatic posting')) ?></dt><dd><?= e($summary['last_auto']?fmt_date($summary['last_auto'],true):'—') ?></dd>
<dt><?= e(t('Lock date')) ?></dt><dd><?= e($lock?fmt_date($lock):t('Not set')) ?></dd>
</dl><?php if(can('gl.sync')): ?><form method="post" action="<?= route('gl.sync') ?>"><?= csrf_field() ?><button class="btn btn-light"><?= e(t('Post approved documents now')) ?></button></form><?php endif; ?></div></div>
<?= View::partial('partials/list',['list'=>'gl_journal_entries']) ?>
