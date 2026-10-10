<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Products') => route('products.index'), $parent['name'] => route('products.show', ['id' => $parent['id']]), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('products.bom.update', ['id' => $parent['id'], 'link' => $record['id']]) : route('products.bom.store', ['id' => $parent['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
<?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('products.show', ['id' => $parent['id']]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save')) ?></button></div></form>

<?php if ($isEdit): ?><?= View::partial('partials/record_history', ['entity' => 'product_bom', 'id' => (int) $record['id']]) ?><?php endif; ?>
