<?php
/** @var string $content */
use App\Core\Flash;

$companyName = $companyName ?? setting('company.name', 'ALU ADAMS');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Sign in') . ' · ' . $companyName) ?></title>
<link rel="icon" href="<?= asset('img/logo-mark.png') ?>">
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('vendor/tabler/tabler-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="guest">
  <main class="guest-wrap">
    <div class="guest-card cut-corner">
      <img class="guest-logo" src="<?= asset('img/logo.png') ?>" alt="<?= e($companyName) ?>">
      <?php foreach (Flash::messages() as $msg): ?>
        <div class="alert alert-<?= e($msg['type']) ?> py-2" role="alert"><?= e($msg['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </div>
    <p class="guest-foot">Aluminium &amp; Glass Façade · Operations System</p>
  </main>
</body>
</html>
