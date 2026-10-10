<?php
/** @var string $content */
use App\Core\Flash;
use App\Core\Menu;

$pageTitle = isset($title) ? $title . ' · ' . setting('company.name', 'ALU ADAMS') : setting('company.name', 'ALU ADAMS');
$menu = Menu::build();
$me = user();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($pageTitle) ?></title>
<link rel="icon" href="<?= asset('img/logo-mark.png') ?>">
<link rel="stylesheet" href="<?= asset('vendor/bootstrap/bootstrap.min.css') ?>">
<link rel="stylesheet" href="<?= asset('vendor/tabler/tabler-icons.min.css') ?>">
<link rel="stylesheet" href="<?= asset('vendor/datatables/dataTables.bootstrap5.min.css') ?>">
<link rel="stylesheet" href="<?= asset('vendor/tom-select/tom-select.bootstrap5.min.css') ?>">
<link rel="stylesheet" href="<?= asset('vendor/flatpickr/flatpickr.min.css') ?>">
<link rel="stylesheet" href="<?= asset('css/tokens.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body>
<div class="app-shell" id="appShell">
  <aside class="app-sidebar" id="appSidebar">
    <button class="app-sidebar-close d-lg-none" type="button" data-sidebar-close aria-label="<?= e(t('Close menu')) ?>"><?= icon('x') ?></button>
    <a class="app-brand" href="<?= url('/') ?>">
      <img src="<?= asset('img/logo-mark.png') ?>" alt="">
      <span><b>ALU</b> ADAMS</span>
    </a>
    <nav class="app-nav" aria-label="<?= e(t('Main navigation')) ?>">
      <?php foreach ($menu as $group): ?>
        <?php if ($group['label']): ?>
          <details class="app-nav-section" data-nav-group="<?= e($group['key']) ?>"<?= array_filter($group['items'], fn ($item) => $item['active']) ? ' open' : '' ?>>
            <summary class="app-nav-heading" title="<?= e(t($group['label'])) ?>">
              <?= icon($group['icon'] ?? 'folder') ?><span><?= e(t($group['label'])) ?></span><?= icon('chevron-down', 'app-nav-chevron') ?>
            </summary>
            <div class="app-nav-items">
        <?php endif; ?>
        <?php foreach ($group['items'] as $item): ?>
          <a href="<?= e($item['href']) ?>" title="<?= e(t($item['label'])) ?>" class="app-nav-link<?= $item['active'] ? ' active' : '' ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>>
            <?= icon($item['icon'] ?? 'point') ?><span><?= e(t($item['label'])) ?></span>
          </a>
        <?php endforeach; ?>
        <?php if ($group['label']): ?></div></details><?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </aside>
  <div class="app-backdrop" data-sidebar-close></div>

  <div class="app-main">
    <header class="app-topbar">
      <button class="btn btn-icon" type="button" data-sidebar-toggle aria-controls="appSidebar" aria-expanded="true" data-expand-label="<?= e(t('Expand sidebar')) ?>" data-collapse-label="<?= e(t('Collapse sidebar')) ?>" data-open-label="<?= e(t('Open menu')) ?>" data-close-label="<?= e(t('Close menu')) ?>" aria-label="<?= e(t('Collapse sidebar')) ?>"><?= icon('menu-2') ?></button>
      <form class="app-search" action="<?= url('/search') ?>" method="get" role="search">
        <?= icon('search') ?>
        <input type="search" name="q" placeholder="Search everything…" aria-label="Search" autocomplete="off" value="<?= e($_GET['q'] ?? '') ?>">
        <kbd>Ctrl K</kbd>
      </form>
      <div class="app-topbar-end">
        <a class="btn btn-icon position-relative" href="<?= url('/notifications') ?>" aria-label="Notifications" id="notifBell">
          <?= icon('bell') ?><span class="app-badge d-none" id="notifCount"></span>
        </a>
        <div class="dropdown">
          <button class="btn app-user" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="app-avatar"><?= e(mb_strtoupper(mb_substr($me['name'] ?? '?', 0, 1))) ?></span>
            <span class="d-none d-md-inline text-start"><span class="d-block lh-1"><?= e($me['name'] ?? '') ?></span><small class="text-muted"><?= e($me['role_name'] ?? '') ?></small></span>
            <?= icon('chevron-down', 'small') ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="<?= url('/account/password') ?>"><?= icon('key') ?> Change password</a></li>
            <li><a class="dropdown-item" href="<?= url('/account/notifications') ?>"><?= icon('bell-cog') ?> Notification preferences</a></li>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?>
                <button class="dropdown-item" type="submit"><?= icon('logout') ?> Log out</button>
              </form>
            </li>
          </ul>
        </div>
      </div>
    </header>

    <main class="app-content">
      <?php foreach (Flash::messages() as $msg): ?>
        <div class="alert alert-<?= e($msg['type']) ?> alert-dismissible fade show" role="alert">
          <?= e($msg['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>

<?= App\Core\View::partial('partials/justify_modal') ?>
<script>window.App = { baseUrl: <?= json_encode(rtrim(url('/'), '/')) ?>, csrf: <?= json_encode(csrf_token()) ?> };</script>
<script src="<?= asset('vendor/jquery/jquery.min.js') ?>"></script>
<script src="<?= asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
<script src="<?= asset('vendor/datatables/dataTables.min.js') ?>"></script>
<script src="<?= asset('vendor/datatables/dataTables.bootstrap5.min.js') ?>"></script>
<script src="<?= asset('vendor/tom-select/tom-select.complete.min.js') ?>"></script>
<script src="<?= asset('vendor/flatpickr/flatpickr.min.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
<script src="<?= asset('js/list.js') ?>"></script>
<?php foreach ($scripts ?? [] as $script): ?>
<script src="<?= asset($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>
