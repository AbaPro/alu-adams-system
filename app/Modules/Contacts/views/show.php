<?php use App\Core\{Form, View}; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['owner_name'], 'crumbs' => [t('Contacts') => route('contacts.index'), $record['name'] => null],
    'actions' => can('contacts.edit') ? '<a class="btn btn-primary" href="' . route('contacts.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
  <dt><?= e(t('Organization')) ?></dt><dd>
  <?php if (isset($owners[$record['owner_type']]) && can($owners[$record['owner_type']]['view']) && (!isset($owners[$record['owner_type']]['can_assign']) || ($owners[$record['owner_type']]['can_assign'])($record['owner_id']))): ?>
    <a href="<?= route($owners[$record['owner_type']]['route'], ['id' => $record['owner_id']]) ?>"><?= e($record['owner_name']) ?></a>
  <?php else: ?><?= e($record['owner_name'] ?? '—') ?><?php endif; ?>
  </dd>
  <?= View::partial('partials/directory_details', ['record' => $record, 'fields' => array_diff_key($fields, array_flip(['owner_type', 'owner_id', 'organization']))]) ?>
</dl></div></div>
<?= View::partial('partials/record_history', ['entity' => 'contact', 'id' => (int) $record['id']]) ?>
<?php if (can('contacts.delete')): ?>
<form class="panel" method="post" action="<?= route('contacts.delete', ['id' => $record['id']]) ?>">
  <?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?>
    <button class="btn btn-danger" data-confirm="<?= e(t('Delete this contact?')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button>
  </div>
</form>
<?php endif; ?>
