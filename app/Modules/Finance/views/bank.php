<?php use App\Core\{View,Form};$id=$record['id']; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$edit?'<a class="btn btn-primary" href="'.route('finance.banks.edit',['id'=>$id]).'">'.e(t('Edit bank')).'</a>':'']) ?>
<?= View::partial('finance::nav') ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid"><?php foreach(['name'=>'Bank name','branch'=>'Branch','swift'=>'SWIFT code'] as $k=>$label): ?><dt><?= e(t($label)) ?></dt><dd><?= e($record[$k]??'—') ?></dd><?php endforeach; ?><dt><?= e(t('Active')) ?></dt><dd><?= e(t($record['is_active']?'Yes':'No')) ?></dd></dl></div></div>
<?php if($delete): ?><form class="panel" method="post" action="<?= route('finance.banks.delete',['id'=>$id]) ?>"><?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason',t('Reason for deleting bank'),null,['required'=>true]) ?><button class="btn btn-danger"><?= e(t('Delete unused bank')) ?></button></div></form><?php endif; ?>
<?= View::partial('partials/record_history',['entity'=>'bank','id'=>(int)$id]) ?>
