<?php use App\Core\{Form, View}; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['code'], 'crumbs' => [t('Clients') => route('clients.index'), $record['name'] => null],
    'badges' => '<span class="chip chip-brand">' . e(t($record['parent_client_id'] ? 'Sub-client' : 'Main client')) . '</span>',
    'actions' => $canEdit ? '<a class="btn btn-primary" href="' . route('clients.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<?php if ($hasTotal): ?><div class="gap-row mb-3">
  <a class="btn btn-primary" aria-current="page" href="<?= route('clients.show', ['id' => $record['id']]) ?>"><?= e(t('Separate')) ?></a>
  <a class="btn btn-light" href="<?= route('clients.total', ['id' => $record['id']]) ?>"><?= e(t('Total (with sub-clients)')) ?></a>
</div><?php endif; ?>
<?php $tabs = []; ?>
<?php ob_start(); ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
  <dt><?= e(t('Parent client')) ?></dt><dd>
    <?php if ($parent): ?><a href="<?= route('clients.show', ['id' => $parent['id']]) ?>"><?= e($parent['code'] . ' · ' . $parent['name']) ?></a>
    <?php else: ?><?= e(t($record['parent_client_id'] ? 'Restricted parent' : 'Main client (no parent)')) ?><?php endif; ?>
  </dd>
  <?= View::partial('partials/directory_details', ['record' => $record, 'fields' => array_diff_key($fields, ['parent_client_id' => true])]) ?>
</dl></div></div>
<?php $tabs['overview'] = ['label' => 'Overview', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<div class="panel"><div class="panel-head"><?= icon('building') ?><h2><?= e(t('Sub-clients')) ?></h2>
  <?php if (can('clients.create')): ?><a class="btn btn-light btn-sm ms-auto" href="<?= route('clients.create', [], ['parent_client_id' => $record['id']]) ?>"><?= icon('plus') ?> <?= e(t('Add sub-client')) ?></a><?php endif; ?>
</div>
<?php if (!$children): ?><div class="empty-state"><?= e(t('No accessible sub-clients.')) ?></div><?php else: ?>
  <div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Client')) ?></th><th><?= e(t('Type')) ?></th></tr></thead><tbody>
  <?php foreach ($children as $child): ?><tr><td class="code"><?= e($child['code']) ?></td><td><a href="<?= route('clients.show', ['id' => $child['id']]) ?>"><?= e($child['name']) ?></a></td><td><?= e(t(App\Modules\Clients\ClientRepository::TYPES[$child['type']])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?></div>
<?php $tabs['sub-clients'] = ['label' => 'Sub-clients', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if (can('contacts.view')): ?>
<div class="panel"><div class="panel-head"><?= icon('users') ?><h2><?= e(t('Contacts')) ?></h2>
  <?php if (can('contacts.create')): ?><a class="btn btn-light btn-sm ms-auto" href="<?= route('contacts.create', [], ['owner_type' => 'client', 'owner_id' => $record['id']]) ?>"><?= icon('plus') ?> <?= e(t('Add contact')) ?></a><?php endif; ?>
</div><?= View::partial('clients::contacts', ['contacts' => $contacts]) ?></div>
<?php endif; ?>
<?php $tabs['contacts'] = ['label' => 'Contacts', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?= View::partial('partials/attachments', ['entity' => 'client', 'id' => (int) $record['id'], 'title' => t('Client documents')]) ?>
<?php $tabs['documents'] = ['label' => 'Documents', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?= View::partial('partials/record_history', ['entity' => 'client', 'id' => (int) $record['id']]) ?>
<?php $tabs['history'] = ['label' => 'History', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if ($canDelete): ?>
<form class="panel" method="post" action="<?= route('clients.delete', ['id' => $record['id']]) ?>">
  <?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?>
  <button class="btn btn-danger" data-confirm="<?= e(t('Delete this client? Linked contacts, sub-clients and records must be reassigned first.')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button></div>
</form>
<?php endif; ?>
<?php $tabs['manage'] = ['label' => 'Manage', 'content' => (string) ob_get_clean()]; ?>
<?= View::partial('partials/detail_tabs', ['id' => 'client', 'label' => t('Client sections'), 'tabs' => $tabs]) ?>
