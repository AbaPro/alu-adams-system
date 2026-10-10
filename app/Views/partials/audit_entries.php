<?php
/** $entries: rows from audit_log (optionally with user_name). Shows field-level changes. */
$show = static fn ($v) => $v === null || $v === '' ? '—' : (is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
?>
<?php if (!$entries): ?>
  <div class="empty-state"><?= icon('history') ?>No activity recorded yet.</div>
<?php else: ?>
<ul class="audit-list">
  <?php foreach ($entries as $a):
      $before = \App\Core\Audit::visibleData($a['entity_type'], (array) json_decode((string) $a['before_json'], true));
      $after = \App\Core\Audit::visibleData($a['entity_type'], (array) json_decode((string) $a['after_json'], true));
      $keys = array_unique(array_merge(array_keys($before ?: []), array_keys($after ?: [])));
  ?>
    <li>
      <div class="audit-head">
        <span class="chip chip-<?= e(match ($a['action']) { 'create' => 'success', 'delete' => 'danger', 'update' => 'info', 'login' => 'neutral', default => 'brand' }) ?>"><?= e(str_replace('_', ' ', $a['action'])) ?></span>
        <span class="code"><?= e($a['entity_type']) ?><?= $a['entity_id'] ? ' #' . (int) $a['entity_id'] : '' ?></span>
        <?php if (!empty($a['user_name'])): ?><span>by <?= e($a['user_name']) ?></span><?php endif; ?>
        <time class="text-muted ms-auto"><?= e(fmt_date($a['created_at'], true)) ?></time>
      </div>
      <?php if ($a['reason']): ?><div class="audit-reason"><?= icon('message-2') ?> <?= e($a['reason']) ?></div><?php endif; ?>
      <?php if ($keys && $a['action'] !== 'login'): ?>
        <table class="audit-diff">
          <?php foreach (array_slice($keys, 0, 25) as $k): ?>
            <tr><th><?= e($k) ?></th>
              <?php if ($a['action'] === 'update'): ?><td class="old"><?= e($show($before[$k] ?? null)) ?></td><td>→</td><?php endif; ?>
              <td><?= e($show($a['action'] === 'update' || array_key_exists($k, $after ?: []) ? ($after[$k] ?? null) : ($before[$k] ?? null))) ?></td></tr>
          <?php endforeach; ?>
        </table>
      <?php endif; ?>
    </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
