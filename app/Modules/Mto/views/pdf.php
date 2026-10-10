<?php
// MTO printed as the company "Material Allocation" form (doc 10 D1, design/paper-forms/01).
use App\Core\View;
use App\Modules\Mto\MtoRepository as R;

$mm = fn ($m) => $m === null || $m === '' ? '' : rtrim(rtrim(bcmul((string) $m, '1000', 3), '0'), '.');
$num = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim((string) $v, '0'), '.');
$approved = $record['status'] === 'approved';
$grid = [
    [['Date', $record['date']], ['Project name', $project['name'] ?? '—'], ['Project code', $project['code'] ?? '—'], ['Project manager', $manager ?? '—']],
    [['MTO#', $record['number']], ['Revision no.', $record['revision']], ['Total no. of pages', '{nbpg}'], ['Origin', $record['origin'] ?? '']],
];
$columns = ['S.N', 'Inventory reference', 'Description', 'QTY', 'QTY with spare', 'Unit', 'Length (mm)', 'Width (mm)', 'Weight (kg/m)',
    'Total weight (kg)', 'Alloy', 'Finish', 'Drawing reference', 'Remarks / location', 'Required date'];
if ($priced) {
    array_push($columns, 'Unit price incl. VAT', 'Total incl. VAT');
}
?>
<?= View::partial('pdf/title', ['title' => t('Material Allocation'), 'version' => setting('pdf.mto.version', ''),
    'status' => $approved ? '' : t('Not approved') . ' · ' . t(ucfirst($record['status']))]) ?>
<table width="100%" style="margin-top:6px"><tr><td class="tab" width="18%"><?= e(t('Allocation info.')) ?></td><td class="rule ref"><?= e(t('Ref No.')) ?> <span class="mono"><?= e($record['number']) ?></span> · <?= e(t('Rev')) ?> <?= e($record['revision']) ?></td></tr></table>
<table width="100%"><tr>
  <td width="72%" style="vertical-align:top">
    <table class="grid" width="100%">
      <?php foreach ($grid as $row): ?><tr><?php foreach ($row as [$label, $value]): ?><td class="label"><?= e(t($label)) ?>:</td><td class="value"><?= $value === '{nbpg}' ? '{nbpg}' : e((string) $value) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
      <tr><td class="label"><?= e(t('Location reference')) ?>:</td><td class="value" colspan="7"><?= e(trim(($record['zone_code'] ?? '') . ' ' . ($record['location_ref'] ?? ''))) ?></td></tr>
      <tr><td class="label"><?= e(t('Opt. report reference')) ?>:</td><td class="value" colspan="7"><?= e($record['opt_report_ref'] ?? '') ?></td></tr>
      <tr><td class="label"><?= e(t('BOQ reference')) ?>:</td><td class="value" colspan="3"><?= e($record['boq_ref'] ?? '') ?></td>
        <td class="label"><?= e(t('BOQ type')) ?>:</td><td colspan="3"><?php foreach (R::BOQ_TYPES as $key => $label): ?><span class="box"><?= ($record['boq_type'] ?? '') === $key ? 'X' : '&nbsp;&nbsp;' ?></span> <?= e(t($label)) ?>&nbsp;&nbsp;&nbsp;<?php endforeach; ?></td></tr>
    </table>
  </td>
  <td width="28%" style="vertical-align:top">
    <table class="auth" width="100%" style="border:0.5px solid #2B2B2B">
      <tr><td class="head" colspan="2"><?= e(t('Authorization')) ?></td></tr>
      <?php foreach (['preparer' => 'Prepared by', 'checker' => 'Reviewed by', 'approver' => 'Approved by'] as $key => $label): ?>
      <tr><td class="label" style="color:#972832;font-weight:bold;text-align:right"><?= e(t($label)) ?>:</td><td style="border-bottom:0.5px solid #CACAC5"><?= e($record[$key] ?? '') ?></td></tr>
      <?php endforeach; ?>
      <?php if ($approved): ?><tr><td colspan="2" style="color:#6B6B68;font-size:6.5pt"><?= e(t('Approved in the system')) ?> <?= e($record['approved_at']) ?></td></tr><?php endif; ?>
    </table>
  </td>
</tr></table>
<table width="100%" style="margin-top:6px"><tr><td class="tab" width="18%"><?= e(t('Material details')) ?></td><td class="rule">&nbsp;</td></tr></table>
<table class="lines" width="100%" style="margin-top:4px">
  <thead><tr><?php foreach ($columns as $h): ?><th><?= e(t($h)) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php foreach (R::SECTIONS as $section => $label):
      $group = array_values(array_filter($lines, fn ($l) => $l['section'] === $section));
      if (!$group) { continue; } ?>
    <tr class="category"><td colspan="<?= count($columns) ?>"><?= e(t('Item category')) ?>: <?= e(t($label)) ?></td></tr>
    <?php foreach ($group as $n => $l): ?>
    <tr>
      <td class="num"><?= $n + 1 ?></td><td class="mono"><?= e($l['art_no'] ?? '') ?></td><td><?= e($l['description']) ?></td>
      <td class="num"><?= e($num($l['qty'])) ?></td><td class="num"><?= e($num($l['qty_with_spare'])) ?></td><td><?= e($l['unit']) ?></td>
      <td class="num"><?= e($mm($l['length_m'])) ?></td><td class="num"><?= e($mm($l['width_m'])) ?></td><td class="num"><?= e($num($l['weight_per_m'])) ?></td>
      <td class="num"><?= e($num($l['total_weight_kg'])) ?></td><td><?= e($l['alloy'] ?? '') ?></td><td><?= e($l['finish'] ?? '') ?></td>
      <td><?= e($l['drawing_ref'] ?? '') ?></td><td><?= e($l['remarks'] ?? '') ?></td><td><?= e($l['required_date']) ?></td>
      <?php if ($priced): ?><td class="num"><?= e($l['price_with_vat'] ?? t('Unpriced')) ?></td><td class="num"><?= e($l['total_price'] ?? t('Unpriced')) ?></td><?php endif; ?>
    </tr>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <?php if (!empty($record['notes'])): ?><tr class="category"><td colspan="<?= count($columns) ?>" style="text-align:center"><?= e($record['notes']) ?></td></tr><?php endif; ?>
  </tbody>
</table>
<?php if ($priced): ?><p style="margin-top:6px"><?= e(t('Priced total incl. VAT')) ?>: <strong><?= e($record['total_amount']) ?></strong> · <?= e(t('VAT rate (%)')) ?> <?= e($record['vat_rate']) ?> · <?= e(t('Unpriced lines are excluded from the priced total.')) ?></p><?php endif; ?>
