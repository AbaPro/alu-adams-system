<?php use App\Core\View;
$actions='<a class="btn btn-light" href="' . route('outputs.units') . '">' . e(t('Physical units')) . '</a><a class="btn btn-light" href="' . route('outputs.estimates') . '">' . e(t('Material estimates')) . '</a>';
if (can('projects.items.import')) { $actions.='<a class="btn btn-light" href="' . route('imports.show',['type'=>'project_items']) . '">' . e(t('Import output items')) . '</a>'; }
if (can('projects.items.create')) { $actions.='<a class="btn btn-primary" href="' . route('outputs.create') . '">' . e(t('New output item')) . '</a>'; }
?>
<?= View::partial('partials/page_header',['subtitle'=>t('Project products, dimensions and quantities, with physical units and material estimates.'),'title'=>t('Project output items'),'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'project_items']) ?>
