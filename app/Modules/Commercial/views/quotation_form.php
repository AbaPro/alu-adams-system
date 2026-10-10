<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>[t('Quotations')=>route('quotations.index'),$title=>null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('quotations.update',['id'=>$record['id']]) : route('quotations.store',['id'=>$lead['id']]) ?>"><?= csrf_field() ?><div class="panel-body">
<div class="row"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div>
<?php if ($isEdit): ?><?= Form::input('reason',t('Reason for the change (optional)'),null,['maxlength'=>500]) ?><?php endif; ?>
<p class="form-text"><?= e(t('Save the draft, add items, then submit it for commercial approval. Discount is an amount before VAT.')) ?></p>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('quotations.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save draft')) ?></button></div></form>
