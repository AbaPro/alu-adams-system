<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Lookups') => route('lookups.index'), t($definition['label']) => route('lookups.list', ['type' => $type]), $title => null]]) ?>
<form class="panel" method="post" action="<?= route($isEdit ? 'lookups.update' : 'lookups.store', ['type' => $type] + ($isEdit ? ['id' => $record['id']] : [])) ?>">
  <?= csrf_field() ?>
  <div class="panel-body">
    <?php foreach ($definition['fields'] as $key => $field):
      $value = $record[$key] ?? $field['default'] ?? null;
      $opts = ['required' => str_contains($field['rules'], 'required')];
      if ($field['rules'] === 'bool') {
          echo Form::checkbox($key, t($field['label']), (bool) $value);
      } elseif (isset($field['reference']) || isset($field['options'])) {
          echo Form::select($key, t($field['label']), isset($field['options']) ? array_map('t', $field['options']) : $options[$key], $value, $opts + ['class' => 'js-select']);
      } elseif (!empty($field['textarea'])) {
          echo Form::textarea($key, t($field['label']), $value, $opts);
      } else {
          echo Form::input($key, t($field['label']), $value, $opts + ($key === 'decimals' ? ['type' => 'number', 'min' => 0, 'max' => 3, 'step' => 1] : []));
      }
    endforeach; ?>
    <?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
  </div>
  <div class="panel-foot"><a class="btn btn-light" href="<?= route('lookups.list', ['type' => $type]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= e(t('Save')) ?></button></div>
</form>
