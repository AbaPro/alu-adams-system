<?php use App\Core\{Attachments, Form, View}; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['code'] . ' · ' . $record['category'],
    'crumbs' => [t('Vendors') => route('vendors.index'), $record['name'] => null],
    'badges' => '<span class="chip chip-' . ($record['is_approved_supplier'] ? 'success' : 'neutral') . '">' . e(t($record['is_approved_supplier'] ? 'Approved supplier' : 'Not approved')) . '</span>',
    'actions' => can('vendors.edit') ? '<a class="btn btn-primary" href="' . route('vendors.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
  <?= View::partial('partials/directory_details', ['fields' => $fields, 'record' => $record]) ?>
</dl></div></div>
<?php if (can('contacts.view')): ?>
<div class="panel"><div class="panel-head"><?= icon('users') ?><h2><?= e(t('Contacts')) ?></h2>
  <?php if (can('contacts.create')): ?><a class="btn btn-light btn-sm ms-auto" href="<?= route('contacts.create', [], ['owner_type' => 'vendor', 'owner_id' => $record['id']]) ?>"><?= icon('plus') ?> <?= e(t('Add contact')) ?></a><?php endif; ?>
</div>
<?php if (!$contacts): ?><div class="empty-state"><?= e(t('No contacts yet.')) ?></div><?php else: ?>
<div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Position')) ?></th><th><?= e(t('Mobile')) ?></th><th><?= e(t('Email')) ?></th></tr></thead><tbody>
<?php foreach ($contacts as $contact): ?><tr>
  <td><a href="<?= route('contacts.show', ['id' => $contact['id']]) ?>"><?= e($contact['name']) ?></a> <?= $contact['is_primary'] ? '<span class="chip chip-brand">' . e(t('Primary')) . '</span>' : '' ?></td>
  <td><?= e($contact['position']) ?></td><td><?= e($contact['mobile']) ?></td><td><?= e($contact['email']) ?></td>
</tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></div>
<?php endif; ?>
<div class="panel"><div class="panel-body">
  <?php foreach (['commercial_register' => 'Commercial register scan', 'tax_card' => 'Tax card scan'] as $category => $label): ?>
    <span class="chip chip-<?= Attachments::count('vendor', (int) $record['id'], $category) ? 'success' : 'warning' ?>"><?= e(t($label)) ?>: <?= e(t(Attachments::count('vendor', (int) $record['id'], $category) ? 'Uploaded' : 'Missing')) ?></span>
  <?php endforeach; ?>
</div></div>
<?= View::partial('partials/attachments', ['entity' => 'vendor', 'id' => (int) $record['id'], 'title' => t('Registration documents and scans')]) ?>
<?php if (can('vendors.approve')): ?>
<form class="panel" method="post" action="<?= route('vendors.approval', ['id' => $record['id']]) ?>">
  <?= csrf_field() ?><input type="hidden" name="approved" value="<?= $record['is_approved_supplier'] ? '0' : '1' ?>">
  <div class="panel-body"><?= Form::textarea('reason', t('Reason for changing supplier approval'), null, ['required' => true, 'maxlength' => 500]) ?>
    <button class="btn btn-primary"><?= e(t($record['is_approved_supplier'] ? 'Revoke supplier approval' : 'Approve supplier')) ?></button>
  </div>
</form>
<?php endif; ?>
<?= View::partial('partials/record_history', ['entity' => 'vendor', 'id' => (int) $record['id']]) ?>
<?php if (can('vendors.delete')): ?>
<form class="panel" method="post" action="<?= route('vendors.delete', ['id' => $record['id']]) ?>">
  <?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?>
    <button class="btn btn-danger" data-confirm="<?= e(t('Delete this vendor? Linked contacts and records must be reassigned first.')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button>
  </div>
</form>
<?php endif; ?>
