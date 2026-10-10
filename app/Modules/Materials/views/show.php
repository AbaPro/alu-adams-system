<?php use App\Core\{Form, View}; $showPrices = can('materials.view_prices'); ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['code'], 'crumbs' => [t('Materials') => route('materials.index'), $record['name'] => null],
    'badges' => '<span class="chip chip-' . ($record['is_active'] ? 'success' : 'neutral') . '">' . e(t($record['is_active'] ? 'Active' : 'Inactive')) . '</span>',
    'actions' => $canEdit ? '<a class="btn btn-primary" href="' . route('materials.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
<?= View::partial('partials/directory_details', ['record' => $record, 'fields' => $fields]) ?>
</dl></div></div>
<div class="panel"><div class="panel-head"><?= icon('building-store') ?><h2><?= e(t('Suppliers')) ?></h2>
<div class="ms-auto gap-row">
<?php if ($canEdit): ?><a class="btn btn-light btn-sm" href="<?= route('materials.suppliers.create', ['id' => $record['id']]) ?>"><?= icon('plus') ?> <?= e(t('Add supplier')) ?></a><?php endif; ?>
<?php if (can('materials.export')): foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $format => $label): ?>
<a class="btn btn-light btn-sm" href="<?= route('lists.export', ['list' => 'material_vendors'], ['format' => $format, 'f' => ['material_id' => $record['id']]]) ?>"><?= e(t($label)) ?></a>
<?php endforeach; endif; ?>
</div></div><div class="table-wrap"><table class="table"><thead><tr>
<th><?= e(t('Vendor')) ?></th><th><?= e(t('Item code')) ?></th><th><?= e(t('Lead time (days)')) ?></th>
<?php if ($showPrices): ?><th><?= e(t('Supplier last price')) ?></th><th><?= e(t('Price basis')) ?></th><th><?= e(t('Price date')) ?></th><?php endif; ?>
<?php if ($canEdit): ?><th><?= e(t('Actions')) ?></th><?php endif; ?>
</tr></thead><tbody>
<?php foreach ($suppliers as $supplier): $default = (int) $supplier['vendor_id'] === (int) $record['default_vendor_id']; ?><tr>
<td><?php if (can('vendors.view')): ?><a href="<?= route('vendors.show', ['id' => $supplier['vendor_id']]) ?>"><?= e($supplier['vendor_code'] . ' · ' . $supplier['vendor_name']) ?></a><?php else: ?><?= e($supplier['vendor_code'] . ' · ' . $supplier['vendor_name']) ?><?php endif; ?>
<?= $default ? '<span class="chip chip-brand">' . e(t('Default')) . '</span>' : '' ?></td>
<td class="code"><?= e($supplier['vendor_item_code']) ?></td><td><?= e($supplier['lead_time_days'] ?? '—') ?></td>
<?php if ($showPrices): ?><td><?= $supplier['last_price'] === null ? '—' : e(money($supplier['last_price'])) ?></td><td><?= e(t(App\Modules\Materials\MaterialRepository::PRICE_UNITS[$supplier['price_unit'] ?? ''] ?? '—')) ?></td><td><?= e(fmt_date($supplier['last_price_date'])) ?></td><?php endif; ?>
<?php if ($canEdit): ?><td><a class="btn btn-light btn-sm" href="<?= route('materials.suppliers.edit', ['id' => $record['id'], 'link' => $supplier['id']]) ?>"><?= e(t('Edit')) ?></a>
<?php if (!$default): ?><form class="d-inline" data-justify="<?= e(t('Reason for removing this supplier')) ?>" method="post" action="<?= route('materials.suppliers.delete', ['id' => $record['id'], 'link' => $supplier['id']]) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Remove')) ?></button></form><?php endif; ?></td><?php endif; ?>
</tr><?php endforeach; ?>
</tbody></table></div></div>
<?= View::partial('partials/attachments', ['entity' => 'material', 'id' => (int) $record['id'], 'title' => t('Material documents')]) ?>
<?= View::partial('partials/record_history', ['entity' => 'material', 'id' => (int) $record['id']]) ?>
<?php if ($canDelete): ?><form class="panel" method="post" action="<?= route('materials.delete', ['id' => $record['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?><button class="btn btn-danger" data-confirm="<?= e(t('Delete this material? Linked business records must be reassigned first.')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button></div></form><?php endif; ?>
