<?php use App\Core\{Form, View};
$actions = can('lookups.edit') ? '<a class="btn btn-primary" href="' . route('lookups.edit', ['type' => $type, 'id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '';
?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'crumbs' => [t('Lookups') => route('lookups.index'), t($definition['label']) => route('lookups.list', ['type' => $type]), $record['name'] => null], 'actions' => $actions]) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
  <dt><?= e(t('ID')) ?></dt><dd class="code"><?= e($record['id']) ?></dd>
  <?php foreach ($definition['fields'] as $key => $field):
    $value = $record[$key];
    if (isset($field['reference'])) { $value = $options[$key][$value ?? ''] ?? ($value ? '#' . $value : '—'); }
    elseif (isset($field['options'])) { $value = t($field['options'][$value] ?? $value); }
    elseif ($field['rules'] === 'bool') { $value = t($value ? 'Yes' : 'No'); }
  ?>
    <dt><?= e(t($field['label'])) ?></dt><dd class="text-break"><?= nl2br(e($value ?? '—')) ?></dd>
  <?php endforeach; ?>
</dl></div></div>
<?= View::partial('partials/record_history', ['entity' => App\Modules\Lookups\LookupDefinition::entity($type), 'id' => (int) $record['id']]) ?>
<?php if (can('lookups.delete')): ?>
<form class="panel" method="post" action="<?= route('lookups.delete', ['type' => $type, 'id' => $record['id']]) ?>">
  <?= csrf_field() ?><div class="panel-body">
    <p class="text-muted"><?= e(t('Records in use cannot be deleted. Reassign them first.')) ?></p>
    <?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?>
    <button class="btn btn-danger" data-confirm="<?= e(t('Delete this lookup?')) ?>"><?= icon('trash') ?> <?= e(t('Delete')) ?></button>
  </div>
</form>
<?php endif; ?>
