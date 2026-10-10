<?php use App\Core\Cron; use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Scheduled jobs',
    'subtitle' => 'Run by the server cron every 5 minutes (bin/cron.php). If "Last run" is old, the cron line is missing on the server.',
]) ?>
<div class="row g-3">
  <div class="col-sm-4"><div class="kpi"><small>Emails waiting</small><span class="kpi-value"><?= (int) ($queue['pending'] ?? 0) ?></span></div></div>
  <div class="col-sm-4"><div class="kpi"><small>Emails sent (kept 30 days)</small><span class="kpi-value"><?= (int) ($queue['sent'] ?? 0) ?></span></div></div>
  <div class="col-sm-4"><div class="kpi"><small>Emails failed</small><span class="kpi-value"><?= (int) ($queue['failed'] ?? 0) ?></span></div></div>
</div>
<div class="panel">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Job</th><th>Schedule</th><th>Last run</th><th>Result</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($jobs as $key => $job): $s = $state[$key] ?? null; ?>
      <tr>
        <td><span class="code"><?= e($key) ?></span><div class="small text-muted"><?= e($job['label'] ?? '') ?></div></td>
        <td class="small"><?= isset($job['at']) ? 'Daily at ' . e(isset($job['at_setting']) ? setting($job['at_setting'], $job['at']) : $job['at']) : 'Every ' . (int) $job['every'] . ' min' ?></td>
        <td class="small"><?= $s && $s['last_run_at'] ? e(fmt_date($s['last_run_at'], true)) : '<span class="text-muted">Never</span>' ?></td>
        <td class="small">
          <?php if ($s && $s['last_status']): ?><span class="chip chip-<?= $s['last_status'] === 'ok' ? 'success' : 'danger' ?>"><?= e($s['last_status']) ?></span>
            <span class="text-muted"><?= e(mb_strimwidth((string) $s['last_message'], 0, 120, '…')) ?></span><?php endif; ?>
        </td>
        <td class="row-actions">
          <form method="post" action="<?= route('jobs.run') ?>"><?= csrf_field() ?><input type="hidden" name="job" value="<?= e($key) ?>">
            <button class="btn btn-light btn-sm"><?= icon('player-play') ?> Run now</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
