<?php use App\Core\View;$actions='';if(($kind??'')==='accounts'){if(can('gl.accounts.create'))$actions.='<a class="btn btn-primary" href="'.route('gl.accounts.create').'">'.e(t('New ledger account')).'</a>';if(can('gl.accounts.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'gl_accounts']).'">'.e(t('Import chart of accounts')).'</a>';} ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>$help,'actions'=>$actions]) ?>
<?= View::partial('accounting::nav') ?>
<?= View::partial('partials/list',['list'=>$list]) ?>
