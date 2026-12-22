<?php use App\Core\{Form, View}; use App\Modules\Commercial\QuotationRepository; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Quotations') => route('quotations.index'), $parent['number'] => route('quotations.show', ['id' => $parent['id']]), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('quotations.items.update', ['id' => $parent['id'], 'link' => $record['id']]) : route('quotations.items.store', ['id' => $parent['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><p><?= e(t('Choose the pricing basis. The system calculates the billable quantity from the pieces and sizes; you can still adjust it with a reason, or choose Manual quantity.')) ?></p>
<div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?>
<div class="col-md-6" id="qitem-preview-wrap"><?= Form::input('qitem_preview', t('Calculated billable quantity'), null, ['readonly' => true, 'help' => t('Preview only. The saved value is calculated again by the system.')]) ?></div></div>
<?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('quotations.show', ['id' => $parent['id']]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save')) ?></button></div></form>
<script>
(() => {
 const form = document.querySelector('[name=qitem_preview]').form, units = <?= json_encode(QuotationRepository::BASIS_UNITS, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const field = n => form.elements.namedItem(n), num = n => { const c = field(n); return c && !c.disabled && c.value !== '' ? Number(c.value) : null; };
 let lastBasis = field('pricing_basis').value;
 function preview() {
  const basis = field('pricing_basis').value, pieces = num('pieces'), w = num('width_mm'), h = num('height_mm'), len = num('length_mm'), min = num('min_area_m2') || 0;
  const unit = field('unit');
  if (unit && (unit.value === '' || unit.value === (units[lastBasis] || ''))) unit.value = units[basis] || '';
  lastBasis = basis;
  document.querySelector('#qitem-preview-wrap').hidden = basis === 'manual';
  let per = null;
  if (basis === 'piece') per = 1;
  else if (basis === 'area' && w && h) per = Math.max(w * h / 1e6, min);
  else if (basis === 'length' && len) per = len / 1000;
  else if (basis === 'perimeter' && w && h) per = 2 * (w + h) / 1000;
  const total = per !== null && pieces ? (per * pieces).toFixed(3) : '';
  field('qitem_preview').value = total ? total + ' ' + (unit && unit.value ? unit.value : '') + (num('qty_override') ? ' — ' + <?= json_encode(t('adjusted quantity will be billed'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?> : '') : '';
 }
 // Run after the shared show/hide script has enabled or disabled the basis-specific fields.
 const later = () => setTimeout(preview); form.addEventListener('input', later); form.addEventListener('change', later); later();
})();
</script>

<?php if ($isEdit): ?><?= View::partial('partials/record_history', ['entity' => 'quotation_item', 'id' => (int) $record['id']]) ?><?php endif; ?>
