<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Install accepted site units, then hand over approved installations. Signed evidence and independent inspection approval are required. Final handover covers every active physical unit in the project.'),'actions'=>(can('site_work.create')?'<a class="btn btn-primary" href="'.route('site_work.create').'">'.e(t('New site record')).'</a>':'').(can('site_work.import')?'<a class="btn btn-light" href="'.route('imports.show',['type'=>'site_work_units']).'">'.e(t('Import physical units')).'</a>':'')]) ?>
<?= View::partial('partials/list',['list'=>'site_work_records']) ?>
<h2><?= e(t('Physical unit history')) ?></h2><?= View::partial('partials/list',['list'=>'site_work_units']) ?>
