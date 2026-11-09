<?php use App\Core\View;$actions=can('finance.guarantees.create')?'<a class="btn btn-primary" href="'.route('guarantees.create').'">'.e(t('New letter of guarantee')).'</a>':''; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Guarantees requested from the bank before asking a client for payment. The bank keeps a cash margin from the chosen account until the guarantee is released.'),'actions'=>$actions]) ?>
<?= View::partial('finance::nav') ?>
<?= View::partial('partials/list',['list'=>'letters_of_guarantee']) ?>
