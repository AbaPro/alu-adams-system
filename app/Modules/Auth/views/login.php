<form method="post" action="<?= url('/login') ?>" novalidate>
  <?= csrf_field() ?>
  <h1 class="h5 mb-3">Sign in</h1>
  <div class="mb-3">
    <label class="form-label" for="login">Username or email</label>
    <input class="form-control" id="login" name="login" value="<?= e(old('login')) ?>" autocomplete="username" required autofocus>
  </div>
  <div class="mb-4">
    <label class="form-label" for="password">Password</label>
    <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
  </div>
  <button class="btn btn-primary w-100 justify-content-center" type="submit"><?= icon('login-2') ?> Sign in</button>
</form>
