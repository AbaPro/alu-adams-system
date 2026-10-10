<?php
use App\Core\Form;
use App\Core\Permission;
use App\Core\View;

$actions = '';
if (can('users.edit')) {
    $actions .= '<a class="btn btn-primary" href="' . route('users.edit', ['id' => $user['id']]) . '">' . icon('pencil') . ' Edit</a>';
}
if (can('users.reset_password') || can('users.delete')) {
    $actions .= '<div class="dropdown"><button class="btn btn-light" data-bs-toggle="dropdown">' . icon('dots') . ' More</button><ul class="dropdown-menu dropdown-menu-end">';
    if (can('users.reset_password')) {
        $actions .= '<li><form method="post" action="' . route('users.reset_password', ['id' => $user['id']]) . '">' . csrf_field()
            . '<button class="dropdown-item" data-confirm="Reset the password and end all sessions of this user?">' . icon('key') . ' Reset password</button></form></li>'
            . '<li><form method="post" action="' . route('users.revoke_sessions', ['id' => $user['id']]) . '">' . csrf_field()
            . '<button class="dropdown-item" data-confirm="Log this user out of every device?">' . icon('logout') . ' End all sessions</button></form></li>';
    }
    if (can('users.delete') && (int) $user['id'] !== (int) user('id')) {
        $actions .= '<li><hr class="dropdown-divider"></li><li><form method="post" action="' . route('users.delete', ['id' => $user['id']]) . '">' . csrf_field()
            . '<button class="dropdown-item text-danger" data-confirm="Delete this user? They will no longer be able to sign in.">' . icon('trash') . ' Delete user</button></form></li>';
    }
    $actions .= '</ul></div>';
}
$status = $user['is_active'] ? '<span class="chip chip-success">Active</span>' : '<span class="chip chip-neutral">Disabled</span>';
if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
    $status .= ' <span class="chip chip-danger">Locked</span>';
}
if ($user['must_change_password']) {
    $status .= ' <span class="chip chip-warning">Must change password</span>';
}
?>
<?= View::partial('partials/page_header', [
    'title' => $user['name'],
    'subtitle' => trim(($user['job_title'] ?? '') . ' · ' . ($user['role_name'] ?? 'No role'), ' ·'),
    'crumbs' => ['Users' => route('users.index'), $user['name'] => null],
    'badges' => $status,
    'actions' => $actions,
]) ?>

<div class="row g-3">
  <div class="col-lg-5">
    <div class="panel h-100">
      <div class="panel-head"><?= icon('id-badge-2') ?><h2>Details</h2></div>
      <div class="panel-body">
        <dl class="dl-grid">
          <dt>Username</dt><dd class="code"><?= e($user['username']) ?></dd>
          <dt>Email</dt><dd><?= $user['email'] ? '<a href="mailto:' . e($user['email']) . '">' . e($user['email']) . '</a>' : '—' ?></dd>
          <dt>Mobile</dt><dd><?= e($user['phone'] ?: '—') ?></dd>
          <dt>Role</dt><dd><?= e($user['role_name'] ?? '—') ?><?= $user['is_super'] ? ' <span class="chip chip-brand">Full access</span>' : '' ?></dd>
          <dt>Department</dt><dd><?= e($user['department_name'] ?? '—') ?></dd>
          <dt>Manager</dt><dd><?= e($user['manager_name'] ?? '—') ?></dd>
          <dt>IP exempt</dt><dd><?= $user['ip_exempt'] ? 'Yes' : 'No' ?></dd>
          <dt>Last login</dt><dd><?= $user['last_login_at'] ? e(fmt_date($user['last_login_at'], true)) . ' <span class="text-muted">from ' . e($user['last_login_ip']) . '</span>' : 'Never' ?></dd>
          <dt>Created</dt><dd><?= e(fmt_date($user['created_at'], true)) ?></dd>
        </dl>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="panel h-100">
      <div class="panel-head"><?= icon('login') ?><h2>Recent sign-ins</h2></div>
      <?php if (!$logins): ?>
        <div class="empty-state"><?= icon('login') ?>No sign-in attempts yet.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>IP</th><th>Result</th></tr></thead>
        <tbody>
        <?php foreach ($logins as $l): ?>
          <tr><td><?= e(fmt_date($l['created_at'], true)) ?></td><td class="code"><?= e($l['ip']) ?></td>
            <td><?= $l['success'] ? '<span class="chip chip-success">Success</span>' : '<span class="chip chip-danger">' . e(str_replace('_', ' ', (string) $l['reason'])) . '</span>' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="panel" id="overrides">
  <div class="panel-head"><?= icon('shield-lock') ?><h2>Individual permissions</h2>
    <span class="text-muted small ms-2">Exceptions on top of the <?= e($user['role_name'] ?? '') ?> role</span></div>
  <?php if ($user['is_super']): ?>
    <div class="panel-body text-muted">This user's role has full access, so individual permissions don't apply.</div>
  <?php else: ?>
    <?php if ($overrides): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Permission</th><th>Effect</th><th>Scope</th><th>Expires</th><th>Reason</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($overrides as $o): $expired = $o['expires_at'] && strtotime($o['expires_at']) < time(); ?>
        <tr<?= $expired ? ' class="text-muted"' : '' ?>>
          <td><span class="code"><?= e($o['key']) ?></span><div class="small text-muted"><?= e($o['label']) ?></div></td>
          <td><?= $o['effect'] === 'grant' ? '<span class="chip chip-success">Grant</span>' : '<span class="chip chip-danger">Deny</span>' ?></td>
          <td><?= e($o['scope'] ?? '—') ?></td>
          <td><?= $o['expires_at'] ? e(fmt_date($o['expires_at'])) . ($expired ? ' (expired)' : '') : 'Never' ?></td>
          <td class="small"><?= e($o['reason']) ?><div class="text-muted">by <?= e($o['created_by_name'] ?? '?') ?>, <?= e(fmt_date($o['created_at'])) ?></div></td>
          <td class="row-actions"><?php if (can('users.manage_permissions')): ?>
            <form method="post" action="<?= route('users.overrides.remove', ['id' => $user['id'], 'override_id' => $o['id']]) ?>"><?= csrf_field() ?>
              <button class="btn btn-icon btn-sm" title="Remove" data-confirm="Remove this override?"><?= icon('trash') ?></button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <?php if (can('users.manage_permissions')): ?>
    <form method="post" action="<?= route('users.overrides.add', ['id' => $user['id']]) ?>" class="panel-body border-top">
      <?= csrf_field() ?>
      <div class="row g-2 align-items-start">
        <div class="col-lg-4"><?= Form::select('permission_id', 'Permission', $permissionOptions, null, ['required' => true, 'class' => 'js-select']) ?></div>
        <div class="col-sm-4 col-lg-2"><?= Form::select('effect', 'Effect', ['grant' => 'Grant', 'deny' => 'Deny'], 'grant', ['placeholder' => false]) ?></div>
        <div class="col-sm-4 col-lg-2"><?= Form::select('scope', 'Scope', array_combine(Permission::SCOPES, array_map('ucfirst', Permission::SCOPES)), 'all', ['placeholder' => false]) ?></div>
        <div class="col-sm-4 col-lg-2"><?= Form::input('expires_at', 'Expires', null, ['class' => 'js-date', 'placeholder' => 'Never']) ?></div>
        <div class="col-lg-10"><?= Form::input('reason', 'Reason', null, ['required' => true, 'placeholder' => 'e.g. Covering the storekeeper during annual leave']) ?></div>
        <div class="col-lg-2 d-flex align-items-end pb-3"><button class="btn btn-primary w-100 justify-content-center" type="submit"><?= icon('plus') ?> Add</button></div>
      </div>
    </form>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?= View::partial('partials/attachments', ['entity' => 'user', 'id' => (int) $user['id'], 'title' => 'Documents']) ?>

<?= View::partial('partials/record_history', ['entity' => 'user', 'id' => (int) $user['id']]) ?>

<?php if ($activity): ?>
<div class="panel">
  <div class="panel-head"><?= icon('history') ?><h2>Recent activity by this user</h2></div>
  <div class="panel-body"><?= View::partial('partials/audit_entries', ['entries' => $activity]) ?></div>
</div>
<?php endif; ?>
