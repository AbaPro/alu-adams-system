<?php use App\Modules\Contracts\ContractRepository as R; ?>
<h1><?= e(t('Contract')) ?> <?= e($record['number']) ?></h1><p><?= e(t(R::STATUSES[$record['status']])) ?></p>
<table cellpadding="6" width="100%">
<?php foreach (R::partyNames($record) as $label=>$name): ?><tr><td><strong><?= e(t($label)) ?></strong></td><td><?= e($name) ?></td></tr><?php endforeach; ?>
<?php foreach ($fields as $k=>$f): ?><tr><td><strong><?= e(t($f['label'])) ?></strong></td><td><?= e(isset($f['options']) ? ($f['options'][$record[$k]] ?? '—') : ($record[$k] ?? '—')) ?></td></tr><?php endforeach; ?>
<?php foreach (['signed_date'=>'Signing date','original_value'=>'Original signed value','original_end_date'=>'Original signed end date','original_scope'=>'Original signed scope'] as $k=>$label): ?><tr><td><?= e(t($label)) ?></td><td><?= e($record[$k] ?? '—') ?></td></tr><?php endforeach; ?></table>
<h2><?= e(t('Approved extensions')) ?></h2>
<?php foreach ($extensions as $e): if ($e['status']!=='approved') { continue; } ?><p><strong><?= e(t(R::TYPES[$e['type']])) ?> #<?= e($e['id']) ?></strong>: <?= e($e['new_end_date'] ?? $e['new_value'] ?? $e['new_scope']) ?><br><?= e($e['reason']) ?></p><?php endforeach; ?>
