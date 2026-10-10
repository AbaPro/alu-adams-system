<?php use App\Core\View;$actions='';if(can('finance.'.$kind.'.create'))$actions.='<a class="btn btn-primary" href="'.route('payments.'.$kind.'.create').'">'.e(t($kind==='bills'?'New vendor bill':'New payment voucher')).'</a>';if(can('finance.'.$kind.'.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>$kind.'_drafts']).'">'.e(t('Import drafts')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$actions]) ?>
<?= View::partial('finance::nav') ?>
<?= View::partial('partials/list',['list'=>$list]) ?>
