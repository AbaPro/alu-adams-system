<?php use App\Core\View;  $actions=can('technical.mto.create') ? '<a class="btn btn-primary" href="'.route('mto.create').'">'.e(t('New MTO')).'</a>' : ''; if(can('technical.mto.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'mto_items']).'">'.e(t('Import lines')).'</a>'; if(can('purchases.pr.view'))$actions.='<a class="btn btn-light" href="'.route('purchase_requests.index').'">'.e(t('Purchase requests')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'mtos']) ?>
