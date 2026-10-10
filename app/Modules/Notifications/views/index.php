<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Notifications',
    'subtitle' => $unread ? "$unread unread" : 'You are all caught up.',
    'actions' => '<a class="btn btn-light" href="' . route('notifications.preferences') . '">' . icon('adjustments') . ' Preferences</a>'
        . ($unread ? '<form method="post" action="' . route('notifications.read_all') . '">' . csrf_field() . '<button class="btn btn-primary">' . icon('checks') . ' Mark all read</button></form>' : ''),
]) ?>
<div class="panel">
  <div class="panel-head">
    <a class="btn btn-sm <?= $filter === 'all' ? 'btn-primary' : 'btn-light' ?>" href="?show=all">All</a>
    <a class="btn btn-sm <?= $filter === 'unread' ? 'btn-primary' : 'btn-light' ?>" href="?show=unread">Unread</a>
  </div>
  <?php if (!$items): ?>
    <div class="empty-state"><?= icon('bell-off') ?>No notifications.</div>
  <?php else: ?>
  <ul class="notif-list">
    <?php foreach ($items as $n): ?>
      <li class="<?= $n['read_at'] ? '' : 'unread' ?> sev-<?= e($n['severity']) ?>">
        <a href="<?= route('notifications.open', ['id' => $n['id']]) ?>">
          <span class="notif-icon"><?= icon(match ($n['severity']) { 'critical' => 'alert-octagon', 'warning' => 'alert-triangle', default => 'info-circle' }) ?></span>
          <span class="notif-body">
            <strong><?= e($n['title']) ?></strong>
            <?php if ($n['body']): ?><span class="d-block text-muted small"><?= e($n['body']) ?></span><?php endif; ?>
          </span>
          <time class="small text-muted"><?= e(fmt_date($n['created_at'], true)) ?></time>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($pages > 1): ?>
    <div class="panel-foot justify-content-between">
      <span class="text-muted small">Page <?= $page ?> of <?= $pages ?></span>
      <span class="gap-row">
        <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="?show=<?= e($filter) ?>&page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-light btn-sm" href="?show=<?= e($filter) ?>&page=<?= $page + 1 ?>">Next</a><?php endif; ?>
      </span>
    </div>
  <?php endif; ?>
  <?php endif; ?>
</div>
