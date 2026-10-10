<?php foreach ($fields as $key => $field):
    $value = $record[$key] ?? null;
    if ($field['rules'] === 'bool') { $value = t($value ? 'Yes' : 'No'); }
    elseif (isset($field['options'])) { $value = t($field['options'][$value ?? ''] ?? $value ?? '—'); }
?>
  <dt><?= e(t($field['label'])) ?></dt><dd class="text-break"><?= nl2br(e($value ?? '—')) ?></dd>
<?php endforeach; ?>
