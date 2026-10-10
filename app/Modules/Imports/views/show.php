<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Import ' . $def['label'],
    'crumbs' => ['Import data' => route('imports.index'), $def['label'] => null],
    'subtitle' => $def['description'] ?? null,
    'actions' => '<a class="btn btn-light" href="' . route('imports.template', ['type' => $def['key']]) . '">' . icon('file-download') . ' Download template</a>',
]) ?>
<?php if (!empty($_GET['credentials'])): ?>
  <div class="alert alert-warning gap-row">
    <?= icon('key') ?> <span class="me-auto">New users need their temporary passwords.</span>
    <a class="btn btn-primary btn-sm" href="<?= route('imports.credentials', ['token' => $_GET['credentials']]) ?>"><?= icon('download') ?> Download passwords (once)</a>
  </div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-5">
    <form class="panel" method="post" action="<?= route('imports.preview', ['type' => $def['key']]) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="panel-head"><?= icon('upload') ?><h2>1. Upload the filled file</h2></div>
      <div class="panel-body">
        <label class="form-label" for="import_file"><?= e(t('Import file')) ?></label>
        <input class="form-control" id="import_file" type="file" name="file" accept=".xlsx,.xls,.csv" required>
        <div class="form-text">Use the template, or your own file with matching column titles. Nothing is saved until you confirm.</div>
      </div>
      <div class="panel-foot"><button class="btn btn-primary" type="submit"><?= icon('eye-check') ?> Check file</button></div>
    </form>
  </div>
  <div class="col-lg-7">
    <div class="panel">
      <div class="panel-head"><?= icon('columns-3') ?><h2>Columns</h2></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Column</th><th>Required</th><th>Notes</th></tr></thead>
        <tbody>
        <?php foreach ($def['columns'] as $c): ?>
          <tr><td><?= e($c['label']) ?></td><td><?= !empty($c['required']) ? '<span class="chip chip-brand">Required</span>' : '' ?></td><td class="small text-muted"><?= e($c['help'] ?? '') ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
