<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Assets') => route('assets.index'), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('assets.update', ['id' => $record['id']]) : route('assets.store') ?>">
  <?= csrf_field() ?><div class="panel-body">
    <div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
    <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
    <p class="form-text"><?= e(t('Save the asset, then log maintenance and upload documents from its details page.')) ?></p>
  </div><div class="panel-foot"><a class="btn btn-light" href="<?= route('assets.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
