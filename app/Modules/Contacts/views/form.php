<?php use App\Core\{Form, View};
$isEdit = !empty($record['id']);
$selectedType = old('owner_type', $record['owner_type'] ?? 'other');
$types = ['other' => t('Other')];
foreach ($ownerOptions as $type => $choices) { $types[$type] = t($owners[$type]['label']); }
?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Contacts') => route('contacts.index'), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('contacts.update', ['id' => $record['id']]) : route('contacts.store') ?>">
  <?= csrf_field() ?><div class="panel-body">
    <?= Form::select('owner_type', t('Contact for'), $types, $selectedType, ['placeholder' => false, 'id' => 'contact_owner_type']) ?>
    <?php foreach ($ownerOptions as $type => $choices): ?>
      <div data-contact-owner="<?= e($type) ?>"<?= $selectedType !== $type ? ' hidden' : '' ?>>
        <?= Form::select($type . '_owner_id', t($owners[$type]['label']), $choices, old('owner_id', $record['owner_id'] ?? null), ['required' => true, 'disabled' => $selectedType !== $type]) ?>
        <?php if (error_for('owner_id')): ?><div class="text-danger small mb-3"><?= e(error_for('owner_id')) ?></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <div data-contact-owner="other"<?= $selectedType !== 'other' ? ' hidden' : '' ?>><?= Form::input('organization', t('Organization'), $record['organization'] ?? null, ['maxlength' => 190]) ?></div>
    <div class="row"><?= View::partial('partials/directory_fields', ['record' => $record, 'fields' => array_diff_key($fields, array_flip(['owner_type', 'owner_id', 'organization']))]) ?></div>
    <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
  </div><div class="panel-foot"><a class="btn btn-light" href="<?= route('contacts.index') ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
<script>
(() => {
  const type = document.getElementById('contact_owner_type');
  const update = () => document.querySelectorAll('[data-contact-owner]').forEach(group => {
    const active = group.dataset.contactOwner === type.value;
    group.hidden = !active;
    group.querySelectorAll('input, select').forEach(field => { field.disabled = !active; });
  });
  type.addEventListener('change', update);
  update();
})();
</script>
