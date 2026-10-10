<?php use App\Core\View;
$ok = !$missing && !$errors && $rows;
?>
<?= View::partial('partials/page_header', [
    'title' => 'Check import',
    'crumbs' => ['Import data' => route('imports.index'), $def['label'] => route('imports.show', ['type' => $def['key']]), 'Check' => null],
    'subtitle' => $fileName . ' · ' . count($rows) . ' row(s)',
    'badges' => $ok ? '<span class="chip chip-success">Ready</span>' : '<span class="chip chip-danger">' . (count($errors) ?: 'Missing columns') . ($errors ? ' row(s) with errors' : '') . '</span>',
]) ?>
<?php if ($missing): ?>
  <div class="alert alert-danger">Required column(s) not found: <strong><?= e(implode(', ', array_map(fn ($k) => $def['columns'][$k]['label'], $missing))) ?></strong>. Check the column titles or use the template.</div>
<?php endif; ?>
<?php if ($unmatched): ?>
  <div class="alert alert-info">Ignored columns: <?= e(implode(', ', $unmatched)) ?></div>
<?php endif; ?>
<?php if (!$rows && !$missing): ?>
  <div class="alert alert-warning">The file has no data rows.</div>
<?php endif; ?>

<?php if ($rows): ?>
<div class="panel">
  <div class="panel-head"><?= icon('table') ?><h2>Rows</h2>
    <?php if ($errors): ?><span class="ms-auto small text-danger">Fix the highlighted rows in Excel and upload again. Nothing was saved.</span><?php endif; ?></div>
  <div class="table-wrap" style="max-height: 560px">
    <table class="table import-table">
      <thead><tr><th>Row</th><?php if ($errors): ?><th>Problems</th><?php endif; ?><?php foreach ($def['columns'] as $c): ?><th><?= e($c['label']) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php foreach ($rows as $n => $row): $rowErr = $errors[$n] ?? []; ?>
        <tr class="<?= $rowErr ? 'has-error' : '' ?>">
          <td class="text-muted"><?= (int) $n ?></td>
          <?php if ($errors): ?><td class="small text-danger import-problems"><?= e(implode(' ', $rowErr)) ?></td><?php endif; ?>
          <?php foreach ($def['columns'] as $key => $c): ?>
            <td class="<?= isset($rowErr[$key]) ? 'cell-error' : '' ?>"><?= e(is_scalar($row[$key] ?? null) ? $row[$key] : '') ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="panel-foot">
    <a class="btn btn-light" href="<?= route('imports.show', ['type' => $def['key']]) ?>">Upload another file</a>
    <?php if ($ok): ?>
      <form method="post" action="<?= route('imports.commit', ['type' => $def['key']]) ?>"><?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <button class="btn btn-primary" data-confirm="Import <?= count($rows) ?> row(s)?"><?= icon('database-import') ?> Import <?= count($rows) ?> row(s)</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
