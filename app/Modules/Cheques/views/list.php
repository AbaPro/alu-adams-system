<?php use App\Core\View;$actions='';if($kind==='books' && can('finance.cheque_books.create'))$actions='<a class="btn btn-primary" href="'.route('cheque_books.create').'">'.e(t('New cheque book')).'</a>';if($kind==='cheques' && can('finance.cheques.create'))$actions='<a class="btn btn-primary" href="'.route('cheques.create').'">'.e(t('New cheque draft')).'</a>';if($kind==='cheques' && can('finance.cheques.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'received_cheques']).'">'.e(t('Import received drafts')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$actions]) ?>
<?= View::partial('cheques::nav') ?>
<?= View::partial('partials/list',['list'=>$list]) ?>
