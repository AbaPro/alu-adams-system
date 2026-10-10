<?php use App\Core\View;$actions='';if(can('finance.'.$kind.'.create'))$actions.='<a class="btn btn-primary" href="'.route($kind.'.create').'">'.e(t($kind==='transfers'?'New transfer':'New beneficiary')).'</a>';if($kind==='transfers' && can('finance.transfers.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'transfer_drafts']).'">'.e(t('Import transfer drafts')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$actions]) ?>
<?= View::partial('finance::nav') ?>
<?= View::partial('partials/list',['list'=>$list]) ?>
