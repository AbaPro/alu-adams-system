<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>t('Contracts'),'subtitle'=>t('Signed project terms and approved extensions.'),'actions'=>can('contracts.create') ? '<a class="btn btn-primary" href="' . route('contracts.create') . '">' . e(t('New contract')) . '</a>' : '']) ?>
<?= View::partial('partials/list',['list'=>'contracts']) ?>
