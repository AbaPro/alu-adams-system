<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>(can('site_work.view')?'<a class="btn btn-light" href="'.route('site_work.index').'">'.e(t('Installation and handover')).'</a>':'').(can('delivery.create')?'<a class="btn btn-primary" href="'.route('delivery.create').'">'.e(t('New delivery note')).'</a>':'').(can('delivery.import')?'<a class="btn btn-light" href="'.route('imports.show',['type'=>'delivery_units']).'">'.e(t('Import physical units')).'</a>':'')]) ?>
<div class="panel"><div class="panel-body"><p><?= e(t('Deliver finished physical units from Work orders. Every assigned discipline must be ready. Dispatch and site receiving require signed scans and independent review.')) ?></p></div></div>
<?= View::partial('partials/list',['list'=>'delivery_notes']) ?>
<h2><?= e(t('Physical units')) ?></h2><?= View::partial('partials/list',['list'=>'delivery_units']) ?>
<h2><?= e(t('Site receiving reports')) ?></h2><?= View::partial('partials/list',['list'=>'delivery_receipts']) ?>
