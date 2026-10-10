<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Clients') => route('clients.index'), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('clients.update', ['id' => $record['id']]) : route('clients.store') ?>">
  <?= csrf_field() ?><div class="panel-body">
    <?= Form::select('parent_client_id', t('Parent client'), $parentOptions, $record['parent_client_id'] ?? null, ['class' => 'js-select', 'placeholder' => t('Main client (no parent)')]) ?>
    <div class="row"><?= View::partial('partials/directory_fields', ['fields' => array_diff_key($fields, ['parent_client_id' => true]), 'record' => $record]) ?></div>
    <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
    <p class="form-text"><?= e(t('Save the client, then add contacts and documents from its details page.')) ?></p>
  </div><div class="panel-foot"><a class="btn btn-light" href="<?= route('clients.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
