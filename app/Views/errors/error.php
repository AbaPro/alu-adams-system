<div class="error-page">
  <div class="error-code"><?= (int) $status ?></div>
  <h1 class="h4"><?= e(match ((int) $status) { 403 => 'Access denied', 404 => 'Page not found', 419 => 'Session expired', default => $status >= 500 ? 'Server error' : 'Something went wrong' }) ?></h1>
  <p class="text-muted"><?= e($message) ?></p>
  <?php if ($reference !== null): ?>
    <p>Error reference <code><?= e($reference) ?></code></p>
  <?php else: ?>
    <a class="btn btn-primary" href="<?= url('/') ?>"><?= icon('home') ?> Back to dashboard</a>
  <?php endif; ?>
  <?php if (!empty($debug)): ?><pre class="error-debug"><?= e($debug) ?></pre><?php endif; ?>
</div>
