<?php use App\Core\View; $actions='';
if (can('projects.budget.import')) { $actions.='<a class="btn btn-light" href="' . route('imports.show',['type'=>'budget_lines']) . '">' . e(t('Import budget lines')) . '</a>'; }
if (can('projects.budget.create')) { $actions.='<a class="btn btn-primary" href="' . route('budgets.create') . '">' . e(t('New budget')) . '</a>'; } ?>
<?= View::partial('partials/page_header',['title'=>t('Project budgets'),'subtitle'=>t('Original approved limits, amendments and consumption.'),'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'budgets']) ?>
