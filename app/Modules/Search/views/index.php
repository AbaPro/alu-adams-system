<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => 'Search', 'subtitle' => $q === '' ? 'Type at least 2 characters.' : (array_sum(array_map(fn ($g) => count($g['items']), $groups)) . ' result(s) for “' . $q . '”')]) ?>
<form class="panel panel-body" method="get" action="<?= route('search') ?>">
  <div class="list-search" style="flex: 1 1 auto; max-width: 640px"><?= icon('search') ?><input type="search" aria-label="<?= e(t('Search records')) ?>" name="q" value="<?= e($q) ?>" autofocus placeholder="Project code, vendor, material art no., cheque serial, person…"></div>
</form>
<?php if ($q !== '' && !$groups): ?>
  <div class="panel"><div class="empty-state"><?= icon('search-off') ?>Nothing found that you have access to.</div></div>
<?php endif; ?>
<?php foreach ($groups as $g): ?>
  <div class="panel">
    <div class="panel-head"><?= icon($g['icon']) ?><h2><?= e($g['label']) ?></h2><span class="text-muted small"><?= count($g['items']) ?></span></div>
    <ul class="file-list">
      <?php foreach ($g['items'] as $r): ?>
        <li style="grid-template-columns: minmax(0, 1fr)"><div><a class="file-name" href="<?= e($r['url']) ?>"><?= e($r['title']) ?></a>
          <?php if ($r['subtitle']): ?><div class="small text-muted"><?= e($r['subtitle']) ?></div><?php endif; ?></div></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endforeach; ?>
