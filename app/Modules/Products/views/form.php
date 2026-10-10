<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Products') => route('products.index'), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('products.update', ['id' => $record['id']]) : route('products.store') ?>">
  <?= csrf_field() ?><div class="panel-body">
    <div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
    <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
    <p class="form-text"><?= e(t('Save the product, then add BOM materials and drawings from its details page.')) ?></p>
  </div><div class="panel-foot"><a class="btn btn-light" href="<?= route('products.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
