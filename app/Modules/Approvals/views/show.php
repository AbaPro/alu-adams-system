<?php use App\Core\View; ?>
<?php
$statusChip = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'neutral'][$approval['status']] ?? 'neutral';
$actions = $approval['url'] ? '<a class="btn btn-light" href="' . e($approval['url']) . '">' . icon('external-link') . ' Open record</a>' : '';
?>
<?= View::partial('partials/page_header', [
    'title' => $approval['title'],
    'crumbs' => ['Approvals' => route('approvals.index'), '#' . $approval['id'] => null],
    'subtitle' => $typeLabel . ' · requested by ' . $approval['requested_by_name'] . ' · ' . fmt_date($approval['created_at'], true),
    'badges' => '<span class="chip chip-' . $statusChip . '">' . e(ucfirst($approval['status'])) . '</span>',
    'actions' => $actions,
]) ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel mb-3">
      <div class="panel-head"><?= icon('file-description') ?><h2>Request</h2></div>
      <div class="panel-body">
        <dl class="dl-grid">
          <?php if ($approval['amount'] !== null): ?><dt>Amount</dt><dd class="fw-semibold"><?= e(money($approval['amount'], true)) ?></dd><?php endif; ?>
          <dt>Reason</dt><dd><?= $approval['reason'] ? nl2br(e($approval['reason'])) : '<span class="text-muted">—</span>' ?></dd>
          <?php foreach ($payload as $k => $v): ?>
            <dt><?= e(ucfirst(str_replace('_', ' ', (string) $k))) ?></dt><dd><?= e(is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)) ?></dd>
          <?php endforeach; ?>
        </dl>
      </div>
    </div>

    <?php if ($canAct): ?>
    <form method="post" action="<?= route('approvals.decide', ['id' => $approval['id']]) ?>" class="panel">
      <?= csrf_field() ?>
      <div class="panel-head"><?= icon('gavel') ?><h2>Your decision</h2><span class="ms-auto small text-muted">Step <?= (int) $current['step_no'] ?><?= $current['label'] ? ' · ' . e($current['label']) : '' ?></span></div>
      <div class="panel-body">
        <label class="form-label" for="note">Note <span class="text-muted fw-normal">(required when rejecting)</span></label>
        <textarea class="form-control<?= error_for('note') ? ' is-invalid' : '' ?>" id="note" name="note" rows="3"><?= e(old('note')) ?></textarea>
        <?php if (error_for('note')): ?><div class="invalid-feedback d-block"><?= e(error_for('note')) ?></div><?php endif; ?>
      </div>
      <div class="panel-foot">
        <button class="btn btn-outline-danger" name="decision" value="reject" type="submit"><?= icon('x') ?> Reject</button>
        <button class="btn btn-primary" name="decision" value="approve" type="submit"><?= icon('check') ?> Approve</button>
      </div>
    </form>
    <?php elseif ($approval['status'] === 'pending' && (int) $approval['requested_by'] === (int) user('id')): ?>
    <form method="post" action="<?= route('approvals.cancel', ['id' => $approval['id']]) ?>" class="panel">
      <?= csrf_field() ?>
      <div class="panel-body gap-row">
        <span class="text-muted me-auto">Waiting for approval. You can withdraw the request.</span>
        <div style="max-width: 280px"><label class="form-label" for="withdraw_reason"><?= e(t('Reason for withdrawal (optional)')) ?></label><input class="form-control form-control-sm" id="withdraw_reason" name="reason"></div>
        <button class="btn btn-light btn-sm" data-confirm="Withdraw this request?"><?= icon('arrow-back-up') ?> Withdraw</button>
      </div>
    </form>
    <?php endif; ?>
  </div>

  <div class="col-lg-5">
    <div class="panel">
      <div class="panel-head"><?= icon('list-check') ?><h2>Approval steps</h2></div>
      <ol class="steps">
        <li class="done">
          <span class="step-dot"><?= icon('send') ?></span>
          <div><strong>Requested</strong><div class="small text-muted"><?= e($approval['requested_by_name']) ?> · <?= e(fmt_date($approval['created_at'], true)) ?></div></div>
        </li>
        <?php foreach ($steps as $s):
            $who = $s['user_name'] ?? $s['role_name'] ?? ($s['approver_permission'] ? 'Anyone with ' . $s['approver_permission'] : '—');
            $cls = ['approved' => 'done', 'rejected' => 'rejected', 'pending' => 'current', 'skipped' => 'skipped'][$s['status']] ?? '';
            $overdue = $s['status'] === 'pending' && $s['due_at'] && strtotime($s['due_at']) < time();
        ?>
          <li class="<?= $cls ?>">
            <span class="step-dot"><?= icon(['approved' => 'check', 'rejected' => 'x', 'pending' => 'hourglass', 'skipped' => 'minus'][$s['status']] ?? 'circle') ?></span>
            <div>
              <strong><?= e($s['label'] ?: 'Step ' . $s['step_no']) ?></strong>
              <div class="small text-muted"><?= e($who) ?></div>
              <?php if ($s['decided_at']): ?>
                <div class="small"><?= e(ucfirst($s['status'])) ?> by <?= e($s['decided_by_name'] ?? '?') ?> · <?= e(fmt_date($s['decided_at'], true)) ?></div>
                <?php if ($s['note']): ?><div class="small step-note"><?= nl2br(e($s['note'])) ?></div><?php endif; ?>
              <?php elseif ($s['status'] === 'pending'): ?>
                <div class="small"><?= $overdue ? '<span class="chip chip-danger">Overdue</span>' : 'Due ' . e(fmt_date($s['due_at'], true)) ?></div>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </div>
</div>
<?= View::partial('partials/record_history', ['entity' => $approval['entity_type'], 'id' => (int) $approval['entity_id'], 'limit' => 10]) ?>
