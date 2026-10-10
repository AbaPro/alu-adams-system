<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => 'Import data', 'subtitle' => 'Load lists from Excel. Every import is checked row by row before anything is saved.']) ?>
<div class="row g-3">
  <?php foreach ($types as $key => $t): ?>
    <div class="col-sm-6 col-lg-4">
      <a class="panel panel-body d-block text-decoration-none h-100" href="<?= route('imports.show', ['type' => $key]) ?>">
        <div class="gap-row mb-1"><?= icon($t['icon'] ?? 'file-import') ?><strong class="text-body"><?= e($t['label']) ?></strong></div>
        <div class="small text-muted"><?= e($t['description'] ?? count($t['columns']) . ' columns') ?></div>
      </a>
    </div>
  <?php endforeach; ?>
</div>
