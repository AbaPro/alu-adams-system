<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Vendors') => route('vendors.index'), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('vendors.update', ['id' => $record['id']]) : route('vendors.store') ?>">
  <?= csrf_field() ?><div class="panel-body"><div class="row">
    <?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?>
  </div>
  <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
  <p class="form-text"><?= e(t('Save the vendor, then add contacts and upload commercial register and tax card scans from its details page. Supplier approval is managed separately.')) ?></p>
  </div><div class="panel-foot"><a class="btn btn-light" href="<?= route('vendors.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
