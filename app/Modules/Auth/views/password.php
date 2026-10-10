<?php use App\Core\Form; ?>
<?= App\Core\View::partial('partials/page_header', ['title' => 'Change password', 'subtitle' => $forced ? 'Set a new password to continue.' : 'Use at least ' . (int) setting('security.password_min_length', 10) . ' characters.']) ?>
<div class="panel" style="max-width: 520px">
  <form method="post" action="<?= url('/account/password') ?>">
    <?= csrf_field() ?>
    <div class="panel-body">
      <?= Form::input('current_password', 'Current password', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
      <?= Form::input('password', 'New password', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'help' => 'At least ' . (int) setting('security.password_min_length', 10) . ' characters.']) ?>
      <?= Form::input('password_confirmation', 'Confirm new password', null, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
    </div>
    <div class="panel-foot"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Save password</button></div>
  </form>
</div>
