<?php
/**
 * Reusable list: filters + server-side table + export + saved views + column toggle.
 * Usage: <?= View::partial('partials/list', ['list' => 'users']) ?>
 */
use App\Core\Auth;
use App\Core\DB;
use App\Core\ListQuery;

$def = ListQuery::definition($list);
$filters = $def['filters'];
$f = is_array($_GET['f'] ?? null) ? $_GET['f'] : [];
$exportPerm = $def['export_permission'] ?? $def['permission'];
$canExport = $exportPerm === 'auth' || can($exportPerm);
$views = DB::all('SELECT id, name, query_json FROM saved_filters WHERE user_id = ? AND list_key = ? ORDER BY name', [Auth::id(), $list]);
$columns = [];
foreach ($def['columns'] as $key => $col) {
    $columns[] = [
        'data' => $key,
        'title' => $col['label'],
        'orderable' => !empty($col['sql']) && ($col['sortable'] ?? true),
        'visible' => $col['visible'] ?? true,
        'className' => trim(($col['class'] ?? '') . (in_array($col['type'] ?? '', ['money', 'qty', 'number'], true) ? ' num' : '')),
    ];
}
$sortKeys = array_keys($def['columns']);
[$defaultSort, $defaultDir] = $def['default_sort'] ?? [$sortKeys[0], 'asc'];
$activeCount = count(array_filter($f, fn ($v) => is_array($v) ? array_filter($v, fn ($x) => $x !== '') : $v !== ''));
?>
<div class="panel list-panel" data-list="<?= e($list) ?>"
     data-columns='<?= e(json_encode($columns)) ?>'
     data-order='<?= e(json_encode([array_search($defaultSort, $sortKeys, true), $defaultDir])) ?>'
     data-page-size="<?= (int) setting('lists.default_page_size', 25) ?>">
  <div class="panel-head list-toolbar">
    <div class="list-search">
      <?= icon('search') ?>
      <input type="search" class="js-list-search" placeholder="Search…" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search this list">
    </div>
    <?php if ($filters): ?>
      <button class="btn btn-light btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#filters-<?= e($list) ?>" aria-expanded="<?= $activeCount ? 'true' : 'false' ?>">
        <?= icon('filter') ?> Filters<?php if ($activeCount): ?> <span class="chip chip-brand"><?= $activeCount ?></span><?php endif; ?>
      </button>
    <?php endif; ?>
    <div class="ms-auto gap-row">
      <div class="dropdown">
        <button class="btn btn-light btn-sm" type="button" data-bs-toggle="dropdown"><?= icon('bookmark') ?> Views</button>
        <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 260px">
          <?php foreach ($views as $v): $q = json_decode($v['query_json'], true)['query'] ?? ''; ?>
            <div class="d-flex align-items-center gap-1">
              <a class="dropdown-item rounded" href="?<?= e($q) ?>"><?= e($v['name']) ?></a>
              <form method="post" action="<?= route('lists.views.delete', ['list' => $list, 'id' => $v['id']]) ?>"><?= csrf_field() ?>
                <button class="btn btn-icon btn-sm" title="Remove view" data-confirm="Remove this saved view?"><?= icon('x') ?></button>
              </form>
            </div>
          <?php endforeach; ?>
          <?php if ($views): ?><hr class="dropdown-divider"><?php endif; ?>
          <form method="post" action="<?= route('lists.views.save', ['list' => $list]) ?>" class="js-save-view">
            <?= csrf_field() ?><input type="hidden" name="query">
            <label class="form-label" for="view_name_<?= e($list) ?>"><?= e(t('Saved view name')) ?></label>
            <div class="input-group input-group-sm">
              <input class="form-control" id="view_name_<?= e($list) ?>" name="name" placeholder="Save current view as…" required maxlength="120">
              <button class="btn btn-primary" type="submit"><?= icon('device-floppy') ?></button>
            </div>
          </form>
        </div>
      </div>
      <div class="dropdown">
        <button class="btn btn-light btn-sm" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside"><?= icon('columns-3') ?> Columns</button>
        <div class="dropdown-menu dropdown-menu-end p-2 js-col-toggle"></div>
      </div>
      <?php if ($canExport): ?>
        <div class="dropdown">
          <button class="btn btn-light btn-sm" type="button" data-bs-toggle="dropdown"><?= icon('download') ?> Export</button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item js-export" data-format="xlsx" href="#"><?= icon('file-spreadsheet') ?> Excel (.xlsx)</a></li>
            <li><a class="dropdown-item js-export" data-format="csv" href="#"><?= icon('file-text') ?> CSV</a></li>
            <li><a class="dropdown-item js-export" data-format="pdf" href="#"><?= icon('file-type-pdf') ?> PDF</a></li>
          </ul>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($filters): ?>
  <form class="collapse<?= $activeCount ? ' show' : '' ?> list-filters js-list-filters" id="filters-<?= e($list) ?>">
    <div class="row g-3 p-3">
      <?php foreach ($filters as $key => $filter): $val = $f[$key] ?? null; $name = "f[$key]"; $fid = 'filter_' . $list . '_' . $key; $label = $filter['label'] ?? $key; $range = in_array($filter['type'], ['date_range', 'number_range'], true); ?>
        <div class="col-sm-6 col-lg-3">
          <label class="form-label" for="<?= e($fid . ($range ? '_from' : '')) ?>"><?= e(t($label)) ?></label>
          <?php if (in_array($filter['type'], ['select', 'bool', 'multiselect'], true)): $opts = ListQuery::filterOptions($filter); $multi = $filter['type'] === 'multiselect'; ?>
            <select id="<?= e($fid) ?>" class="form-select form-select-sm js-select" name="<?= e($name) ?><?= $multi ? '[]' : '' ?>"<?= $multi ? ' multiple placeholder="Any"' : '' ?>>
              <?php if (!$multi): ?><option value="">Any</option><?php endif; ?>
              <?php foreach ($opts as $ov => $ol): $sel = $multi ? in_array((string) $ov, array_map('strval', (array) $val), true) : (string) $val === (string) $ov && $val !== null && $val !== ''; ?>
                <option value="<?= e($ov) ?>"<?= $sel ? ' selected' : '' ?>><?= e($ol) ?></option>
              <?php endforeach; ?>
            </select>
          <?php elseif ($filter['type'] === 'date_range'): ?>
            <div class="input-group input-group-sm">
              <input id="<?= e($fid) ?>_from" aria-label="<?= e(t($label) . ' — ' . t('From')) ?>" class="form-control js-date" name="<?= e($name) ?>[from]" value="<?= e($val['from'] ?? '') ?>" placeholder="From">
              <input id="<?= e($fid) ?>_to" aria-label="<?= e(t($label) . ' — ' . t('To')) ?>" class="form-control js-date" name="<?= e($name) ?>[to]" value="<?= e($val['to'] ?? '') ?>" placeholder="To">
            </div>
          <?php elseif ($filter['type'] === 'number_range'): ?>
            <div class="input-group input-group-sm">
              <input id="<?= e($fid) ?>_from" aria-label="<?= e(t($label) . ' — ' . t('Minimum')) ?>" class="form-control" type="number" step="any" name="<?= e($name) ?>[from]" value="<?= e($val['from'] ?? '') ?>" placeholder="Min">
              <input id="<?= e($fid) ?>_to" aria-label="<?= e(t($label) . ' — ' . t('Maximum')) ?>" class="form-control" type="number" step="any" name="<?= e($name) ?>[to]" value="<?= e($val['to'] ?? '') ?>" placeholder="Max">
            </div>
          <?php else: ?>
            <input id="<?= e($fid) ?>" class="form-control form-control-sm" name="<?= e($name) ?>" value="<?= e($val) ?>">
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="px-3 pb-3 gap-row">
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter-check') ?> Apply</button>
      <button class="btn btn-light btn-sm js-clear-filters" type="button"><?= icon('filter-off') ?> Clear</button>
    </div>
  </form>
  <?php endif; ?>

  <div class="table-wrap">
    <table class="table table-hover js-list-table w-100"><thead></thead></table>
  </div>
</div>
