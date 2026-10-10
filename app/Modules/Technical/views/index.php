<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>t('Technical office'),'subtitle'=>t('Site findings, consultant submittals, material allocations and work orders.')]) ?>
<div class="panel"><div class="panel-body gap-row">
<?php if (can('technical.visits.view')): ?><a class="btn btn-light" href="<?= route('technical.visits.index') ?>"><?= e(t('Site visits')) ?></a><?php endif; ?>
<?php if (can('technical.submittals.view')): ?><a class="btn btn-light" href="<?= route('technical.submittals.index') ?>"><?= e(t('Submittals')) ?></a><?php endif; ?><?php if(can('technical.mto.view')): ?><a class="btn btn-light" href="<?= route('mto.index') ?>"><?= e(t('Material takeoffs')) ?></a><?php endif; ?><?php if(can('technical.work_orders.view')): ?><a class="btn btn-light" href="<?= route('work_orders.index') ?>"><?= e(t('Work orders')) ?></a><?php endif; ?></div></div>
