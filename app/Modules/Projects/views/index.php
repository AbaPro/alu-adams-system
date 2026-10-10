<?php use App\Core\View;
$actions = can('contracts.view') ? '<a class="btn btn-light" href="' . route('contracts.index') . '">' . e(t('Contracts')) . '</a>' : '';
if (can('projects.budget.view')) { $actions .= '<a class="btn btn-light" href="' . route('budgets.index') . '">' . e(t('Project budgets')) . '</a>'; }
if (can('projects.stages.view')) { $actions .= '<a class="btn btn-light" href="' . route('stages.index') . '">' . e(t('Stage plans')) . '</a>'; }
if (can('projects.items.view')) { $actions .= '<a class="btn btn-light" href="' . route('outputs.index') . '">' . e(t('Project output items')) . '</a>'; }
if (can('technical.visits.view') || can('technical.submittals.view') || can('technical.mto.view') || can('technical.work_orders.view')) { $actions .= '<a class="btn btn-light" href="' . route('technical.index') . '">' . e(t('Technical office')) . '</a>'; }
if (can('technical.work_orders.view')) { $actions .= '<a class="btn btn-light" href="' . route('work_orders.index') . '">' . e(t('Work orders')) . '</a>'; }
if (can('site_work.view')) { $actions .= '<a class="btn btn-light" href="' . route('site_work.index') . '">' . e(t('Installation and handover')) . '</a>'; }
if (can('projects.import')) { foreach (['projects' => 'Import projects', 'project_zones' => 'Import zones', 'project_members' => 'Import team'] as $type => $label) { $actions .= '<a class="btn btn-light" href="' . route('imports.show', ['type' => $type]) . '">' . e(t($label)) . '</a>'; } }
if (can('projects.create')) { $actions .= '<a class="btn btn-primary" href="' . route('projects.create') . '">' . icon('plus') . ' ' . e(t('New project')) . '</a>'; }
?>
<?= View::partial('partials/page_header', ['title' => t('Projects'), 'subtitle' => t('Project register, client links, zones and team assignments.'), 'actions' => $actions]) ?>
<?= View::partial('partials/list', ['list' => 'projects']) ?>
