<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>t('Physical units'),'crumbs'=>[t('Project output items')=>route('outputs.index'),t('Physical units')=>null]]) ?>
<?= View::partial('partials/list',['list'=>'project_item_units']) ?>
