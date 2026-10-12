<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['subtitle'=>t(match($list){'stock_openings'=>'Initial counted stock quantities and independent opening approvals.','stock_reservations'=>'Material quantities reserved for approved project demand.',default=>'Stock movement history with source documents and quantity changes.'}),'title'=>$title,'actions'=>$actions??'','crumbs'=>(can('inventory.view')?[t('Warehouse stock')=>route('inventory.index')]:[])+[$title=>null]]) ?>
<?php if($list==='stock_openings' && can('inventory.opening.import')): ?><a class="btn btn-light mb-3" href="<?= route('imports.show',['type'=>'stock_opening_items']) ?>"><?= e(t('Import counted materials')) ?></a><?php endif; ?>
<?= View::partial('partials/list',['list'=>$list]) ?>
