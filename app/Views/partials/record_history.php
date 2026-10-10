<?php
/**
 * History panel for any record: <?= View::partial('partials/record_history', ['entity' => 'user', 'id' => 5]) ?>
 * Shown only to users who can read the audit log.
 */
use App\Core\DB;
use App\Core\View;

if (!can('system.audit.view')) {
    return;
}
$limit = $limit ?? 20;
$entries = DB::all(
    'SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
      WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.id DESC LIMIT ' . (int) $limit,
    [$entity, $id]
);
?>
<div class="panel" id="history">
  <div class="panel-head"><?= icon('history') ?><h2>History</h2>
    <a class="ms-auto small" href="<?= route('audit.index', [], ['f' => ['entity_type' => $entity, 'entity_id' => $id]]) ?>">Open in audit log</a></div>
  <div class="panel-body"><?= View::partial('partials/audit_entries', ['entries' => $entries]) ?></div>
</div>
