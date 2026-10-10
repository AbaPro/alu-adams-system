<?php
use App\Core\Form;
use App\Core\IpRange;
use App\Core\View;

$myIpCovered = IpRange::inAny(array_column(array_filter($ranges, fn ($r) => $r['is_active']), 'cidr'), $myIp);
?>
<?= View::partial('partials/page_header', [
    'title' => 'IP whitelist',
    'crumbs' => ['Settings' => route('settings.index'), 'IP whitelist' => null],
    'subtitle' => 'When enforcement is on, users can only sign in from these networks. IP-exempt users (e.g. the CEO) can sign in from anywhere.',
    'badges' => $enabled ? '<span class="chip chip-success">Enforced</span>' : '<span class="chip chip-neutral">Not enforced</span>',
    'actions' => '<a class="btn btn-light" href="' . route('settings.index', [], ['group' => 'security']) . '">' . icon('settings') . ' Enforcement setting</a>',
]) ?>

<div class="alert <?= $myIpCovered ? 'alert-success' : 'alert-warning' ?>">
  Your current IP is <strong class="code"><?= e($myIp) ?></strong> —
  <?= $myIpCovered ? 'covered by the whitelist.' : 'not in the whitelist' . (user('ip_exempt') ? ' (you are IP-exempt, so you will not be locked out).' : '. Add it before turning on enforcement.') ?>
</div>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="panel">
      <div class="panel-head"><?= icon('list') ?><h2>Allowed networks</h2></div>
      <?php if (!$ranges): ?>
        <div class="empty-state"><?= icon('world') ?>No networks yet. Add the office and factory internet IPs.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>IP / range</th><th>Label</th><th>Status</th><th>Added</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($ranges as $r): ?>
          <tr>
            <td class="code"><?= e($r['cidr']) ?></td>
            <td><?= e($r['label']) ?></td>
            <td><?= $r['is_active'] ? '<span class="chip chip-success">Active</span>' : '<span class="chip chip-neutral">Disabled</span>' ?></td>
            <td class="small"><?= e(fmt_date($r['created_at'])) ?> · <?= e($r['created_by_name'] ?? '—') ?></td>
            <td class="row-actions">
              <form class="d-inline" method="post" action="<?= route('ip.toggle', ['id' => $r['id']]) ?>"><?= csrf_field() ?>
                <button class="btn btn-light btn-sm"><?= $r['is_active'] ? icon('player-pause') . ' Disable' : icon('player-play') . ' Enable' ?></button></form>
              <form class="d-inline" method="post" action="<?= route('ip.delete', ['id' => $r['id']]) ?>"><?= csrf_field() ?>
                <button class="btn btn-icon btn-sm" title="Remove" data-confirm="Remove <?= e($r['cidr']) ?> from the whitelist?"><?= icon('trash') ?></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
      <form method="post" action="<?= route('ip.store') ?>" class="panel-body border-top">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-sm-5"><?= Form::input('cidr', 'IP or CIDR range', $myIpCovered ? null : $myIp, ['required' => true, 'class' => 'code', 'help' => 'e.g. 41.33.10.25 or 41.33.10.0/24']) ?></div>
          <div class="col-sm-5"><?= Form::input('label', 'Label', null, ['required' => true, 'placeholder' => 'Factory — main line']) ?></div>
          <div class="col-sm-2 d-flex align-items-start" style="padding-top: 26px"><button class="btn btn-primary w-100 justify-content-center"><?= icon('plus') ?> Add</button></div>
        </div>
      </form>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="panel mb-3">
      <div class="panel-head"><?= icon('user-shield') ?><h2>IP-exempt users</h2></div>
      <div class="panel-body">
        <?php if (!$exemptUsers): ?><span class="text-muted">None.</span><?php endif; ?>
        <?php foreach ($exemptUsers as $u): ?>
          <div><a href="<?= route('users.show', ['id' => $u['id']]) ?>"><?= e($u['name']) ?></a></div>
        <?php endforeach; ?>
        <div class="form-text mt-2">Change this on each user's edit page.</div>
      </div>
    </div>
    <div class="panel">
      <div class="panel-head"><?= icon('alert-triangle') ?><h2>Blocked (30 days)</h2></div>
      <?php if (!$blocked): ?>
        <div class="panel-body text-muted">No blocked sign-ins.</div>
      <?php else: ?>
      <table class="table"><tbody>
        <?php foreach ($blocked as $b): ?>
          <tr><td class="code"><?= e($b['ip']) ?></td><td class="num"><?= (int) $b['attempts'] ?>×</td><td class="small text-muted"><?= e(fmt_date($b['last_at'], true)) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table>
      <?php endif; ?>
    </div>
  </div>
</div>
