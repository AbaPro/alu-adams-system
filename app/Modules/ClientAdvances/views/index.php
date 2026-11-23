<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Money received on account before invoicing. Apply it later or refund the unused balance through Finance approval.'),'actions'=>can('finance.client_advances.create')?'<a class="btn btn-primary" href="'.route('client_advances.create').'">'.e(t('New customer advance')).'</a>':'']) ?>
<?= View::partial('finance::nav') ?>
<?= View::partial('partials/list',['list'=>'customer_advances']) ?>
