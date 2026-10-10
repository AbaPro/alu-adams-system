<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>(can('delivery.view')?'<a class="btn btn-light" href="'.route('delivery.index').'">'.e(t('Delivery notes')).'</a>':'').(can('production.assign')?'<a class="btn btn-primary" href="'.route('production.assign').'">'.e(t('Assign physical units')).'</a>':'').(can('production.labels')?'<a class="btn btn-light" href="'.route('production.labels').'">'.e(t('Physical-unit labels')).'</a>':'').(can('production.import')?'<a class="btn btn-light" href="'.route('imports.show',['type'=>'production_assignments']).'">'.e(t('Import assignments')).'</a>':'')]) ?>
<div class="panel"><div class="panel-body"><p><?= e(t('Assign all required disciplines before any work starts. Progress is recorded separately per discipline. The physical unit shows the earliest progress across its assignments.')) ?></p></div></div>
<?= View::partial('partials/list',['list'=>'production_units']) ?>
<h2><?= e(t('Stage history')) ?></h2><?= View::partial('partials/list',['list'=>'production_logs']) ?>
<h2><?= e(t('Generated label batches')) ?></h2><?= View::partial('partials/list',['list'=>'production_label_batches']) ?>
