<?php use App\Core\{Form, View}; $edit=!empty($record['id']); ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>[t('Project budgets')=>route('budgets.index'),$title=>null]]) ?>
<form class="panel" method="post" action="<?= route($edit ? 'budgets.update' : 'budgets.store',$edit ? ['id'=>$record['id']] : []) ?>"><?= csrf_field() ?><div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div>
<?php if ($edit): ?><?= Form::textarea('reason',t('Reason for change'),null,['required'=>true,'maxlength'=>500]) ?><?php endif; ?>
<p class="form-text"><?= e(t('Save the draft, add budget lines, then submit for finance approval. Approved limits can only increase through approved amendments.')) ?></p></div><div class="panel-foot"><a class="btn btn-light" href="<?= route('budgets.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save draft')) ?></button></div></form>
