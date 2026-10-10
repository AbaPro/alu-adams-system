<?php use App\Core\View; $actions = '';
if (can('leads.view')) { $actions .= '<a class="btn btn-light" href="' . route('leads.index') . '">' . e(t('Leads')) . '</a>'; }
if (can('quotations.import')) { $actions .= '<a class="btn btn-light" href="' . route('imports.show',['type'=>'quotation_items']) . '">' . e(t('Import items')) . '</a>'; }
?>
<?= View::partial('partials/page_header',['title'=>t('Quotations'),'subtitle'=>t('Revisions, commercial approval and client decisions.'),'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'quotations']) ?>
