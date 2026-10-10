<?php use App\Modules\Budgets\BudgetRepository as R; ?>
<h1><?= e(t('Project budget')) ?> #<?= e($record['id']) ?></h1><p><?= e(t(R::STATUSES[$record['status']])) ?></p>
<p><?= e(R::projectLabel($record)) ?></p>
<p><?= e(t('Original total')) ?>: <?= e(money($record['total'])) ?> · <?= e(t('Approved total with extensions')) ?>: <?= e(money($totals['effective_total'])) ?> · <?= e(t('Consumed amount')) ?>: <?= e(money($totals['used_amount'])) ?></p><p><?= e($record['notes']) ?></p>
<table width="100%" cellpadding="5"><thead><tr><?php foreach (['Description','Unit','Original quantity','Approved quantity','Consumed quantity','Original amount','Approved amount','Consumed amount'] as $label): ?><th><?= e(t($label)) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($lines as $l): ?><tr><?php foreach (['description','unit','qty','effective_qty','used_qty','amount','effective_amount','used_amount'] as $k): ?><td><?= e(str_contains($k,'amount') ? money($l[$k]) : $l[$k]) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
