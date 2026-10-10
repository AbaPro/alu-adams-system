<?php use App\Core\View; $actions = '';
if (can('leads.import')) { $actions .= '<a class="btn btn-light" href="' . route('imports.show', ['type'=>'leads']) . '">' . e(t('Import leads')) . '</a>'; }
if (can('quotations.view')) { $actions .= '<a class="btn btn-light" href="' . route('quotations.index') . '">' . e(t('Quotations')) . '</a>'; }
if (can('leads.create')) { $actions .= '<a class="btn btn-primary" href="' . route('leads.create') . '">' . e(t('New lead')) . '</a>'; }
?>
<?= View::partial('partials/page_header', ['title'=>t('Leads'),'subtitle'=>t('Client enquiries, sales owners and estimation assignments.'),'actions'=>$actions]) ?>
<?= View::partial('partials/list', ['list'=>'leads']) ?>
