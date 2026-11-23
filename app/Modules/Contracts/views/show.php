<?php use App\Core\{Form, View}; use App\Modules\Contracts\ContractRepository as R; $id=$record['id']; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t(R::STATUSES[$record['status']]),'crumbs'=>[t('Contracts')=>route('contracts.index'),$title=>null],'actions'=>($canEdit ? '<a class="btn btn-primary" href="' . route('contracts.edit',['id'=>$id]) . '">' . e(t('Edit draft')) . '</a>' : '') . (R::find($id,'contracts.export') ? '<a class="btn btn-light" href="' . route('contracts.pdf',['id'=>$id]) . '">' . e(t('Contract PDF')) . '</a>' : '')]) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid"><?= View::partial('partials/directory_details',['record'=>$record,'fields'=>$fields]) ?>
<?php foreach (R::partyNames($record) as $label=>$name): ?><dt><?= e(t($label)) ?></dt><dd><?= e($name) ?></dd><?php endforeach; ?>
<?php foreach (['signed_date'=>'Signing date','original_value'=>'Original signed value','original_end_date'=>'Original signed end date','original_scope'=>'Original signed scope'] as $k=>$label): if ($record[$k]!==null): ?><dt><?= e(t($label)) ?></dt><dd><?= e($k==='original_value' ? money($record[$k]) : $record[$k]) ?></dd><?php endif; endforeach; ?></dl>
<?php if (\App\Modules\Projects\ProjectRepository::find($record['project_id'])): ?><a href="<?= route('projects.show',['id'=>$record['project_id']]) ?>"><?= e(t('Open project')) ?></a><?php endif; ?>
<?php if ($record['quotation_id'] && \App\Modules\Commercial\QuotationRepository::find($record['quotation_id'])): ?>
    <br />
    <a href="<?= route('quotations.show',['id'=>$record['quotation_id']]) ?>"><?= e(t('Open accepted quotation')) ?></a><?php endif; ?>
</div></div>
<?= View::partial('receivables::contract_terms',['contract'=>$record]) ?>
<?= View::partial('partials/attachments',['entity'=>'contract','id'=>(int)$id,'title'=>t('Signed contract, drawings, BOQ and specifications')]) ?>
<?php if ($record['status']==='draft' && $canSign): ?><form class="panel" method="post" action="<?= route('contracts.sign',['id'=>$id]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::input('signed_date',t('Signing date'),date('Y-m-d'),['type'=>'date','required'=>true,'max'=>date('Y-m-d')]) ?>
<p class="form-text"><?= e(t('Signing locks the terms and documents. Later changes require an approved extension.')) ?></p><button class="btn btn-primary"><?= e(t('Record signing')) ?></button></div></form><?php endif; ?>
<div class="panel"><div class="panel-head"><h2><?= e(t('Extensions')) ?></h2><div class="ms-auto gap-row">
<?php if ($record['status']==='signed' && $canExtend): ?><a class="btn btn-primary" href="<?= route('contracts.extensions.create',['id'=>$id]) ?>"><?= e(t('Request extension')) ?></a><?php endif; ?>
<?php if (R::find($id,'contracts.export')): foreach (['csv'=>'CSV','xlsx'=>'Excel','pdf'=>'PDF'] as $format=>$label): ?><a class="btn btn-light" href="<?= route('lists.export',['list'=>'contract_extensions'],['format'=>$format,'f'=>['contract_id'=>$id]]) ?>"><?= e(t($label)) ?></a><?php endforeach; endif; ?></div></div>
<div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('Extension')) ?></th><th><?= e(t('Reason')) ?></th><th><?= e(t('Status')) ?></th></tr></thead><tbody>
<?php foreach ($extensions as $e): ?><tr><td><a href="<?= route('contracts.extensions.show',['id'=>$e['id']]) ?>"><?= e(t(R::TYPES[$e['type']]) . ' #' . $e['id']) ?></a></td><td><?= e($e['reason']) ?></td><td><?= e(t($e['status'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?= View::partial('partials/record_history',['entity'=>'contract','id'=>(int)$id]) ?>
<?php if ($record['status']==='draft' && R::find($id,'contracts.delete')): ?><form class="panel" method="post" action="<?= route('contracts.delete',['id'=>$id]) ?>"><?= csrf_field() ?><div class="panel-body"><?= Form::textarea('deletion_reason',t('Reason for deletion'),null,['required'=>true,'maxlength'=>500]) ?><button class="btn btn-danger"><?= e(t('Delete draft')) ?></button></div></form><?php endif; ?>
