<?php
/**
 * $title, optional: $subtitle, $crumbs ([label => url|null]), $actions (HTML), $badges (HTML)
 */
$hasParentCrumb = !empty($crumbs) && count(array_filter($crumbs)) > 0;
?>
<?php if ($hasParentCrumb): ?>
<nav class="breadcrumbs" aria-label="Breadcrumb">
  <?php $i = 0; foreach ($crumbs as $label => $href): ?>
    <?php if ($i++ > 0): ?><span aria-hidden="true">›</span><?php endif; ?>
    <?php if ($href): ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php else: ?><span><?= e($label) ?></span><?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="page-head cut-corner">
  <div class="page-heading">
    <div class="gap-row"><h1><?= e($title) ?></h1><?= $badges ?? '' ?></div>
    <?php if (!empty($subtitle)): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
  </div>
  <?php if (!empty($actions)): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
</div>
