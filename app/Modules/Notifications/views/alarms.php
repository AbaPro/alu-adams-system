<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Alarms',
    'subtitle' => 'Conditions the system watches (overdue items, thresholds, security). An alarm closes by itself when its condition clears.',
    'actions' => can('system.tools') ? '<a class="btn btn-light" href="' . route('jobs.index') . '">' . icon('clock-play') . ' Scheduled jobs</a>' : '',
]) ?>
<div class="panel">
  <div class="panel-head">
    <a class="btn btn-sm <?= $show === 'open' ? 'btn-primary' : 'btn-light' ?>" href="?show=open">Open</a>
    <a class="btn btn-sm <?= $show === 'resolved' ? 'btn-primary' : 'btn-light' ?>" href="?show=resolved">Resolved</a>
    <span class="ms-auto small text-muted"><?= count($rules) ?> rules active</span>
  </div>
  <?php if (!$alarms): ?>
    <div class="empty-state"><?= icon('circle-check') ?><?= $show === 'open' ? 'No open alarms.' : 'No resolved alarms yet.' ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Severity</th><th>Alarm</th><th>Rule</th><th>Raised</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($alarms as $a): ?>
      <tr>
        <td><span class="chip chip-<?= $a['severity'] === 'critical' ? 'danger' : ($a['severity'] === 'warning' ? 'warning' : 'info') ?>"><?= e($a['severity']) ?></span></td>
        <td><?= $a['url'] ? '<a href="' . e($a['url']) . '">' . e($a['title']) . '</a>' : e($a['title']) ?></td>
        <td class="small text-muted"><?= e($rules[$a['rule_key']]['label'] ?? $a['rule_key']) ?></td>
        <td class="small"><?= e(fmt_date($a['first_raised_at'], true)) ?><?= $a['escalation_level'] ? ' <span class="chip chip-danger">escalated ×' . (int) $a['escalation_level'] . '</span>' : '' ?></td>
        <td class="small">
          <?php if ($a['resolved_at']): ?>Resolved <?= e(fmt_date($a['resolved_at'], true)) ?>
          <?php elseif ($a['acknowledged_at']): ?>Acknowledged by <?= e($a['acknowledged_by_name'] ?? '?') ?>
          <?php else: ?><span class="chip chip-warning">New</span><?php endif; ?>
        </td>
        <td class="row-actions">
          <?php if (!$a['resolved_at'] && !$a['acknowledged_at'] && can('alarms.acknowledge')): ?>
            <form method="post" action="<?= route('alarms.acknowledge', ['id' => $a['id']]) ?>"><?= csrf_field() ?>
              <button class="btn btn-light btn-sm"><?= icon('check') ?> Acknowledge</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
