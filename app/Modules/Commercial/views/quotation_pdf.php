<h1><?= e(t('Quotation')) ?> <?= e($record['number']) ?> · R<?= e($record['revision']) ?></h1>
<p><?= e($record['lead_name']) ?> · <?= e($clientName) ?></p>
<p><?= e(t('Quotation date')) ?>: <?= e(fmt_date($record['date'])) ?> · <?= e(t('Valid until')) ?>: <?= e(fmt_date($record['valid_until'])) ?> · <?= e(t(App\Modules\Commercial\QuotationRepository::STATUSES[$record['status']])) ?></p>
<table width="100%" border="1" cellpadding="5" cellspacing="0"><thead><tr><?php foreach (['Description','Unit','Quantity','Unit price','Line total'] as $label): ?><th><?= e(t($label)) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($items as $line): ?><tr><td><?= nl2br(e($line['description'])) ?></td><td><?= e($line['unit']) ?></td><td><?= e(qty($line['qty'])) ?></td><td><?= e(money($line['unit_price'])) ?></td><td><?= e(money($line['total'])) ?></td></tr><?php endforeach; ?></tbody></table>
<?php foreach (['subtotal'=>'Subtotal','discount'=>'Discount amount','vat_amount'=>'VAT amount','total'=>'Total'] as $key=>$label): ?><p><?= e(t($label)) ?>: <?= e(money($record[$key])) ?></p><?php endforeach; ?>
<p><?= e(t('VAT rate (%)')) ?>: <?= e($record['vat_rate']) ?></p><p><?= nl2br(e($record['notes'] ?? '')) ?></p>
