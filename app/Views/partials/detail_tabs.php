<?php
/** Reusable detail tabs. Each entry has a label and trusted, rendered content. Empty tabs are omitted. */
$tabs = array_filter($tabs, fn ($tab) => trim($tab['content']) !== '');
?>
<div class="detail-tabs" data-detail-tabs="<?= e($id) ?>">
  <div class="detail-tab-nav" role="tablist" aria-label="<?= e($label) ?>" hidden>
    <?php foreach ($tabs as $key => $tab): ?>
      <button type="button" class="detail-tab" role="tab" id="<?= e($id . '-tab-' . $key) ?>"
              aria-controls="<?= e($id . '-' . $key) ?>" aria-selected="false" tabindex="-1">
        <?= e(t($tab['label'])) ?>
        <?php if (isset($tab['count'])): ?><span class="detail-tab-count"><?= (int) $tab['count'] ?></span><?php endif; ?>
      </button>
    <?php endforeach; ?>
  </div>
  <?php foreach ($tabs as $key => $tab): ?>
    <section class="detail-tab-panel" id="<?= e($id . '-' . $key) ?>" role="tabpanel"
             aria-labelledby="<?= e($id . '-tab-' . $key) ?>" tabindex="0">
      <?= $tab['content'] ?>
    </section>
  <?php endforeach; ?>
</div>
