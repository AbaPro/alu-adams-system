<?php use App\Core\{Form, View}; $edit=!empty($record['id']); ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>[t('Contracts')=>route('contracts.index'),$title=>null]]) ?>
<form class="panel" method="post" action="<?= route($edit ? 'contracts.update' : 'contracts.store',$edit ? ['id'=>$record['id']] : []) ?>"><?= csrf_field() ?>
<div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div>
<?php if ($edit): ?><?= Form::input('reason',t('Reason for change (optional)'),null,['maxlength'=>500]) ?><?php endif; ?>
<p class="form-text"><?= e(t('The project supplies the client and sub-client. Save a draft, upload the signed contract and scope documents, then record signing. Values include VAT; budgets require their own approval.')) ?></p>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('contracts.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save draft')) ?></button></div></form>
