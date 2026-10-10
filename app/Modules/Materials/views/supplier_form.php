<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Materials') => route('materials.index'), $material['name'] => route('materials.show', ['id' => $material['id']]), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('materials.suppliers.update', ['id' => $material['id'], 'link' => $record['id']]) : route('materials.suppliers.store', ['id' => $material['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
<?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('materials.show', ['id' => $material['id']]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save supplier')) ?></button></div></form>
