<?php
// Company paper-form frame (doc 10 §2). Colours mirror tokens.css (mPDF has no CSS variables):
// ink-800 #2B2B2B band, brand-500 #972832 tabs, ink-300 #CACAC5 grid, ink-100 #EFEFEB category rows.
// Params: $title, $version (optional), $status (optional watermark text, e.g. not approved).
?>
<style>
  body { font-family: dejavusans; font-size: 7.5pt; color: #1E1E1D; }
  table { border-collapse: collapse; }
  .band td { background: #2B2B2B; color: #FFFFFF; }
  .band .title { font-size: 17pt; font-weight: bold; padding: 8px 12px; }
  .band .version { font-size: 6.5pt; text-align: right; vertical-align: top; padding: 4px 6px; color: #E3E3DF; }
  .band .logo { background: #FFFFFF; text-align: center; width: 90px; padding: 4px; }
  .status { color: #D92D20; font-weight: bold; font-size: 8pt; }
  .tab { background: #972832; color: #FFFFFF; font-weight: bold; padding: 4px 10px; font-size: 8.5pt; }
  .rule { border-bottom: 1.5px solid #972832; }
  .ref { text-align: right; font-weight: bold; font-size: 8.5pt; padding: 0 4px 2px; }
  .mono { font-family: dejavusansmono; }
  .grid td { padding: 3px 4px; vertical-align: bottom; }
  .grid .label { color: #972832; font-weight: bold; white-space: nowrap; text-align: right; }
  .grid .value { border-bottom: 0.5px solid #CACAC5; }
  .lines th { background: #2B2B2B; color: #FFFFFF; font-weight: bold; padding: 4px 3px; font-size: 6.5pt; border: 0.5px solid #2B2B2B; }
  .lines td { border: 0.5px solid #CACAC5; padding: 3px; font-size: 7pt; }
  .lines .category td { background: #EFEFEB; font-weight: bold; }
  .lines .num { text-align: right; }
  .auth td { padding: 3px 5px; }
  .auth .head { background: #2B2B2B; color: #FFFFFF; font-weight: bold; }
  .box { border: 0.5px solid #2B2B2B; padding: 0 2px; font-weight: bold; }
</style>
<table class="band" width="100%"><tr>
  <td class="title"><?= e($title) ?><?php if (!empty($status)): ?> <span class="status"><?= e($status) ?></span><?php endif; ?></td>
  <td class="version"><?= !empty($version) ? e(t('Version')) . ': ' . e($version) : '' ?></td>
  <td class="logo"><img src="<?= e(BASE_PATH . '/public/assets/img/logo.png') ?>" height="34"></td>
</tr></table>
