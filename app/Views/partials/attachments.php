<?php
/**
 * Files panel for any record:
 *   <?= View::partial('partials/attachments', ['entity' => 'user', 'id' => 5, 'title' => 'Documents']) ?>
 * The entity type must be declared in a manifest 'attachments' section.
 */
use App\Core\Attachments;

if (!Attachments::canView($entity)) {
    return;
}
$files = Attachments::forRecord($entity, (int) $id);
$canManage = Attachments::canManage($entity, (int) $id);
$canDelete = Attachments::canDelete($entity, (int) $id);
$uid = 'att_' . preg_replace('/\W/', '', $entity) . '_' . (int) $id;
$required = $required ?? null; // e.g. 'scan' — shows a warning badge until one exists
$missing = $required && !array_filter($files, fn ($f) => $f['category'] === $required);
?>
<div class="panel" id="<?= e($uid) ?>">
  <div class="panel-head"><?= icon('paperclip') ?><h2><?= e($title ?? 'Files') ?></h2>
    <span class="text-muted small"><?= count($files) ?></span>
    <?php if ($missing): ?><span class="chip chip-warning ms-2"><?= e(Attachments::CATEGORIES[$required] ?? $required) ?> required</span><?php endif; ?>
  </div>
  <?php if ($files): ?>
    <ul class="file-list">
      <?php foreach ($files as $f): $url = route('files.download', ['id' => $f['id']]); $preview = Attachments::isPreviewable($f['mime']); ?>
        <li>
          <?php if (str_starts_with($f['mime'], 'image/')): ?>
            <a href="<?= e($url) ?>?inline=1" target="_blank" rel="noopener" class="file-thumb"><img src="<?= e($url) ?>?inline=1" alt="" loading="lazy"></a>
          <?php else: ?>
            <span class="file-thumb file-icon"><?= icon($f['mime'] === 'application/pdf' ? 'file-type-pdf' : (str_contains($f['mime'], 'sheet') || str_contains($f['mime'], 'excel') ? 'file-spreadsheet' : 'file')) ?></span>
          <?php endif; ?>
          <div class="file-meta">
            <a href="<?= e($url) ?><?= $preview ? '?inline=1' : '' ?>"<?= $preview ? ' target="_blank" rel="noopener"' : '' ?> class="file-name"><?= e($f['original_name']) ?></a>
            <div class="small text-muted">
              <span class="chip chip-neutral"><?= e(Attachments::CATEGORIES[$f['category']] ?? $f['category']) ?></span>
              <?= e(Attachments::humanSize((int) $f['size'])) ?> · <?= e($f['uploaded_by_name'] ?? '—') ?> · <?= e(fmt_date($f['created_at'], true)) ?>
            </div>
            <?php if ($f['note']): ?><div class="small"><?= e($f['note']) ?></div><?php endif; ?>
          </div>
          <div class="file-actions">
            <a class="btn btn-icon btn-sm" href="<?= e($url) ?>" title="Download"><?= icon('download') ?></a>
            <?php if ($canDelete): ?>
              <button class="btn btn-icon btn-sm" type="button" title="Remove" data-bs-toggle="collapse" data-bs-target="#rm<?= (int) $f['id'] ?>"><?= icon('trash') ?></button>
            <?php endif; ?>
          </div>
          <?php if ($canDelete): ?>
            <form class="collapse file-remove" id="rm<?= (int) $f['id'] ?>" method="post" action="<?= route('files.delete', ['id' => $f['id']]) ?>">
              <?= csrf_field() ?>
              <label class="form-label" for="remove_reason_<?= (int) $f['id'] ?>"><?= e(t('Reason for removing this file')) ?></label>
              <div class="input-group input-group-sm">
                <input class="form-control" id="remove_reason_<?= (int) $f['id'] ?>" name="reason" required minlength="<?= (int) setting('justification.min_length', 15) ?>" placeholder="Why remove this file? (kept in the audit log)">
                <button class="btn btn-outline-danger" type="submit">Remove</button>
              </div>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php elseif (!$canManage): ?>
    <div class="empty-state"><?= icon('files-off') ?>No files.</div>
  <?php endif; ?>

  <?php if ($canManage): ?>
  <form class="file-drop js-file-drop" method="post" action="<?= route('files.upload') ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="entity_type" value="<?= e($entity) ?>">
    <input type="hidden" name="entity_id" value="<?= (int) $id ?>">
    <label class="file-drop-zone">
      <input type="file" name="files[]" multiple class="visually-hidden js-file-input"
             accept="<?= e(implode(',', array_map(fn ($x) => '.' . $x, (array) setting('uploads.allowed_types', [])))) ?>">
      <?= icon('cloud-upload') ?>
      <span class="js-file-label"><strong>Choose files</strong> or drag them here · up to <?= (int) setting('uploads.max_mb', 20) ?> MB each</span>
    </label>
    <div class="file-drop-fields">
      <div><label class="form-label" for="<?= e($uid) ?>_category"><?= e(t('File category')) ?></label>
      <select id="<?= e($uid) ?>_category" name="category" class="form-select form-select-sm">
        <?php foreach (Attachments::CATEGORIES as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $k === ($required ?? 'document') ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></div>
      <div class="flex-grow-1"><label class="form-label" for="<?= e($uid) ?>_note"><?= e(t('Note (optional)')) ?></label>
      <input id="<?= e($uid) ?>_note" name="note" class="form-control form-control-sm" maxlength="500"></div>
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('upload') ?> Upload</button>
    </div>
  </form>
  <?php endif; ?>
</div>
