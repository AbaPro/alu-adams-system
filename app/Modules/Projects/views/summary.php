<?php use App\Modules\Projects\ProjectSummaryRepository as S;$id=(int)$record['id']; ?>
<?php if(can('projects.items.view')): $p=S::progress($id); ?>
<div class="panel"><div class="panel-head"><h2><?= e(t('Progress (supply and installation)')) ?></h2></div><div class="panel-body">
<?php if(!$p['total']): ?><p><?= e(t('No physical units yet. Progress appears once output items are recorded.')) ?></p><?php else: ?>
<dl class="dl-grid">
<dt><?= e(t('Physical units')) ?></dt><dd><?= (int)$p['total'] ?></dd>
<dt><?= e(t('Produced (ready or later)')) ?></dt><dd><?= (int)$p['produced'] ?> · <?= e($p['produced_pct']) ?>%</dd>
<dt><?= e(t('Supplied (received on site)')) ?></dt><dd><?= (int)$p['supplied'] ?> · <?= e($p['supplied_pct']) ?>%</dd>
<dt><?= e(t('Installed')) ?></dt><dd><?= (int)$p['installed'] ?> · <?= e($p['installed_pct']) ?>%</dd>
<dt><?= e(t('Handed over')) ?></dt><dd><?= (int)$p['handed_over'] ?> · <?= e($p['handed_pct']) ?>%</dd>
</dl><p><?= e(t('Percentages count physical units. Value-weighted progress by contract item follows with the progress billing update.')) ?></p><?php endif; ?></div></div>
<?php endif; ?>
<?php if(S::moneyAllowed()): $m=S::money($id); ?>
<div class="panel"><div class="panel-head"><h2><?= e(t('Contract money')) ?></h2></div><div class="panel-body">
<?php if(!$m): ?><p><?= e(t('No contract yet.')) ?></p><?php else: $cur=' '.$m['currency']; ?>
<dl class="dl-grid">
<dt><?= e(t('Contract')) ?></dt><dd><?= e($m['contract']) ?></dd>
<dt><?= e(t('Contract value (with approved extensions)')) ?></dt><dd><?= e(money($m['value']).$cur) ?></dd>
<dt><?= e(t('Certified work to date')) ?></dt><dd><?= e(money($m['certified']).$cur) ?> · <?= e($m['certified_pct']) ?>%</dd>
<dt><?= e(t('Billing in review (not yet certified)')) ?></dt><dd><?= e(money($m['in_review']).$cur) ?></dd>
<dt><?= e(t('Still to certify')) ?></dt><dd><?= e(money($m['remaining']).$cur) ?></dd>
<dt><?= e(t('Retention held by the client')) ?></dt><dd><?= e(money($m['retention']).$cur) ?></dd>
<dt><?= e(t('Advance recovered')) ?></dt><dd><?= e(money($m['advance_recovered']).$cur) ?></dd>
<dt><?= e(t('Invoiced')) ?></dt><dd><?= e(money($m['invoiced']).$cur) ?></dd>
<dt><?= e(t('Collected')) ?></dt><dd><?= e(money($m['collected']).$cur) ?></dd>
<dt><?= e(t('Outstanding from the client')) ?></dt><dd><?= e(money($m['outstanding']).$cur) ?></dd>
<dt><?= e(t('Active letters of guarantee')) ?></dt><dd><?= e(money($m['guarantees']).$cur) ?></dd>
</dl><?php endif; ?></div></div>
<?php endif; ?>
<?php if(can('finance.guarantees.view') && can('finance.guarantees.create')): ?><div class="panel"><div class="panel-body"><a class="btn btn-light" href="<?= route('guarantees.create',[],['project_id'=>$id]) ?>"><?= e(t('New letter of guarantee')) ?></a></div></div><?php endif; ?>
