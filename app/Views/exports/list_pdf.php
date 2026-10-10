<style>
  h1 { font-size: 13pt; color: #972832; margin: 0 0 4px; }
  .meta { color: #6B6B68; font-size: 7.5pt; margin-bottom: 8px; }
  table { border-collapse: collapse; width: 100%; }
  th { background: #2B2B2B; color: #fff; font-weight: bold; text-align: left; padding: 4px 5px; font-size: 7.5pt; }
  td { border-bottom: 0.5px solid #CACAC5; padding: 3px 5px; font-size: 7.5pt; }
  tr.alt td { background: #F7F7F4; }
</style>
<h1><?= e($title) ?></h1>
<div class="meta"><?= (int) $count ?> records<?= $filters ? ' · ' . e(implode(' · ', $filters)) : '' ?></div>
<table>
  <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
  <tbody>
  <?php $i = 0; foreach ($rows as $row): ?>
    <tr<?= $i++ % 2 ? ' class="alt"' : '' ?>><?php foreach ($row as $v): ?><td><?= e(is_float($v) ? qty($v, 2) : $v) ?></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </tbody>
</table>
