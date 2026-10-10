<?php use App\Core\Notify; ?>
<p style="margin:0 0 12px;">Good morning <?= e($name) ?>,</p>
<p style="margin:0 0 16px;">You have <strong><?= (int) $total ?></strong> unread notification<?= $total === 1 ? '' : 's' ?>.</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
<?php foreach ($unread as $n): ?>
  <tr><td style="padding:8px 0;border-bottom:1px solid #EFEFEB;">
    <?php if ($n['url']): ?><a href="<?= e(Notify::absoluteUrl($n['url'])) ?>" style="color:#972832;text-decoration:none;"><?= e($n['title']) ?></a><?php else: ?><?= e($n['title']) ?><?php endif; ?>
    <div style="font-size:12px;color:#6B6B68;"><?= e(fmt_date($n['created_at'], true)) ?></div>
  </td></tr>
<?php endforeach; ?>
</table>
<p style="margin:20px 0 0;"><a href="<?= e(Notify::absoluteUrl(url('/notifications'))) ?>" style="background:#972832;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:4px;display:inline-block;font-weight:600;">See all notifications</a></p>
