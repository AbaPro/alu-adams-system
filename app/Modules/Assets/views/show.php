<?php use App\Core\{Form, View}; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['asset_code'], 'crumbs' => [t('Assets') => route('assets.index'), $record['name'] => null],
    'actions' => $canEdit ? '<a class="btn btn-primary" href="' . route('assets.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
<?= View::partial('partials/directory_details', ['record' => $record, 'fields' => $fields]) ?>
</dl></div></div>
<div class="panel"><div class="panel-head"><h2><?= e(t('Maintenance history')) ?></h2><div class="ms-auto gap-row">
<?php if ($canEdit): ?><a class="btn btn-light btn-sm" href="<?= route('assets.maintenance.create', ['id' => $record['id']]) ?>"><?= icon('plus') ?> <?= e(t('Log maintenance')) ?></a><?php endif; ?>
<?php if (can('assets.export')): foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $format => $label): ?>
<a class="btn btn-light btn-sm" href="<?= route('lists.export', ['list' => 'asset_maintenance'], ['format' => $format, 'f' => ['asset_id' => $record['id']]]) ?>"><?= e(t($label)) ?></a>
<?php endforeach; endif; ?></div></div>

<div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('Maintenance date')) ?></th><th><?= e(t('Maintenance type')) ?></th><th><?= e(t('Vendor')) ?></th><th><?= e(t('Next maintenance date')) ?></th><th><?= e(t('Notes')) ?></th><?php if (can('assets.view_values')): ?><th><?= e(t('Cost')) ?></th><?php endif; ?>
<?php if ($canEdit): ?><th><?= e(t('Actions')) ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($lines as $line): ?><tr><td><?= e(fmt_date($line['date'])) ?></td><td><?= e($line['type']) ?></td><td><?= e($line['vendor_name'] ?? '—') ?></td><td><?= e(fmt_date($line['next_due_at'])) ?></td><td><?= e($line['notes']) ?></td><?php if (can('assets.view_values')): ?><td><?= $line['cost'] === null ? '—' : e(money($line['cost'])) ?></td><?php endif; ?>
<?php if ($canEdit): ?><td><a class="btn btn-light btn-sm" href="<?= route('assets.maintenance.edit', ['id' => $record['id'], 'link' => $line['id']]) ?>"><?= e(t('Edit')) ?></a>
<form class="d-inline" data-justify="<?= e(t('Reason for removing this record')) ?>" method="post" action="<?= route('assets.maintenance.delete', ['id' => $record['id'], 'link' => $line['id']]) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Remove')) ?></button></form></td><?php endif; ?>
</tr><?php endforeach; ?>
</tbody></table></div><?php if (!$lines): ?><div class="panel-body text-muted"><?= e(t('No records yet.')) ?></div><?php endif; ?></div>
<?= View::partial('partials/attachments', ['entity' => 'asset', 'id' => (int) $record['id'], 'title' => t('Asset documents')]) ?>
<?= View::partial('partials/record_history', ['entity' => 'asset', 'id' => (int) $record['id']]) ?>
<?php if ($canDelete): ?><form class="panel" method="post" action="<?= route('assets.delete', ['id' => $record['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?><button class="btn btn-danger" data-confirm="<?= e(t('Delete this asset and its child records?')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button></div></form><?php endif; ?>
