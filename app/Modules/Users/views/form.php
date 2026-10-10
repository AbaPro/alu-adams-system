<?php
use App\Core\Form;
use App\Core\View;

$isEdit = !empty($user['id']);
?>
<?= View::partial('partials/page_header', [
    'title' => $title,
    'crumbs' => ['Users' => route('users.index'), ($isEdit ? $user['name'] : 'New user') => null],
]) ?>
<form method="post" action="<?= $isEdit ? route('users.update', ['id' => $user['id']]) : route('users.store') ?>" class="panel" autocomplete="off">
  <?= csrf_field() ?>
  <div class="panel-body">
    <div class="row">
      <div class="col-lg-6">
        <div class="form-section-title">Identity</div>
        <?= Form::input('name', 'Full name', $user['name'] ?? null, ['required' => true, 'autofocus' => !$isEdit]) ?>
        <div class="row">
          <div class="col-sm-6"><?= Form::input('username', 'Username', $user['username'] ?? null, ['required' => true, 'help' => 'Letters, numbers, dot, dash, underscore.']) ?></div>
          <div class="col-sm-6"><?= Form::input('job_title', 'Job title', $user['job_title'] ?? null) ?></div>
        </div>
        <div class="row">
          <div class="col-sm-6"><?= Form::input('email', 'Email', $user['email'] ?? null, ['type' => 'email']) ?></div>
          <div class="col-sm-6"><?= Form::input('phone', 'Mobile', $user['phone'] ?? null, ['inputmode' => 'tel']) ?></div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="form-section-title">Access</div>
        <?= Form::select('role_id', 'Role', $roles, $user['role_id'] ?? null, ['required' => true, 'class' => 'js-select']) ?>
        <div class="row">
          <div class="col-sm-6"><?= Form::select('department_id', 'Department', $departments, $user['department_id'] ?? null, ['class' => 'js-select']) ?></div>
          <div class="col-sm-6"><?= Form::select('manager_id', 'Direct manager', $managers, $user['manager_id'] ?? null, ['class' => 'js-select']) ?></div>
        </div>
        <?= Form::checkbox('is_active', 'Active (can sign in)', (bool) ($user['is_active'] ?? 1)) ?>
        <?= Form::checkbox('ip_exempt', 'IP exempt (can sign in from any network)', (bool) ($user['ip_exempt'] ?? 0), [
            'disabled' => !can('users.set_ip_exempt'),
            'help' => can('users.set_ip_exempt') ? 'Use only for the CEO or people who must work remotely.' : 'Only users with the "Mark users as IP-exempt" permission can change this.',
        ]) ?>
        <div class="form-section-title mt-2"><?= $isEdit ? 'Set a new password (optional)' : 'Password (optional)' ?></div>
        <div class="row">
          <div class="col-sm-6"><?= Form::input('password', 'Password', null, ['type' => 'password', 'autocomplete' => 'new-password']) ?></div>
          <div class="col-sm-6"><?= Form::input('password_confirmation', 'Confirm password', null, ['type' => 'password', 'autocomplete' => 'new-password']) ?></div>
        </div>
        <p class="form-text mt-n2"><?= $isEdit ? 'Leave empty to keep the current password.' : 'Leave empty to generate a temporary password.' ?> The user must change it at next sign-in.</p>
      </div>
    </div>
  </div>
  <div class="panel-foot">
    <a class="btn btn-light" href="<?= $isEdit ? route('users.show', ['id' => $user['id']]) : route('users.index') ?>">Cancel</a>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isEdit ? 'Save changes' : 'Create user' ?></button>
  </div>
</form>
