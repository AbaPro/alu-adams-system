<?php $color = ['critical' => '#D92D20', 'warning' => '#B26B00'][$severity ?? 'info'] ?? '#2E6A98'; ?>
<p style="margin:0 0 12px;">Hello <?= e($name) ?>,</p>
<p style="margin:0 0 8px;font-size:16px;font-weight:600;color:<?= $color ?>;"><?= e($title) ?></p>
<?php if (!empty($body)): ?><p style="margin:0 0 16px;color:#3A3A39;"><?= nl2br(e($body)) ?></p><?php endif; ?>
<?php if (!empty($url)): ?>
<p style="margin:20px 0 0;"><a href="<?= e($url) ?>" style="background:#972832;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:4px;display:inline-block;font-weight:600;">Open in the system</a></p>
<?php endif; ?>
