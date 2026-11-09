<?php use App\Core\{Form, View}; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['code'], 'crumbs' => [t('Projects') => route('projects.index'), $record['name'] => null],
    'actions' => $canEdit ? '<a class="btn btn-primary" href="' . route('projects.edit', ['id' => $record['id']]) . '">' . icon('pencil') . ' ' . e(t('Edit')) . '</a>' : '']) ?>
<?php $tabs = []; ?>
<?php ob_start(); ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid"><?= View::partial('partials/directory_details', ['record' => $record, 'fields' => $fields]) ?></dl></div></div>
<?php if (can('projects.stages.view')): ?><?= View::partial('stages::project_strip',['record'=>$record]) ?><?php endif; ?>
<?php $tabs['overview'] = ['label' => 'Overview', 'content' => (string) ob_get_clean()]; ?>
<?php if (can('projects.items.view') || \App\Modules\Projects\ProjectSummaryRepository::moneyAllowed()): ?><?php $tabs['summary'] = ['label' => 'Money and progress', 'content' => View::partial('projects::summary', ['record' => $record])]; ?><?php endif; ?>
<?php ob_start(); ?>
<?php foreach (['zones' => $zones, 'members' => $members] as $kind => $lines): ?>
<div class="panel"><div class="panel-head"><h2><?= e(t($kind === 'zones' ? 'Zones' : 'Project team')) ?></h2><div class="ms-auto gap-row">
<?php if ($canEdit): ?><a class="btn btn-light btn-sm" href="<?= route('projects.children.create', ['id' => $record['id'], 'kind' => $kind]) ?>"><?= icon('plus') ?> <?= e(t($kind === 'zones' ? 'Add zone' : 'Add team member')) ?></a><?php endif; ?>
<?php if (can('projects.export')): foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label): ?>
<a class="btn btn-light btn-sm" href="<?= route('lists.export', ['list' => 'project_' . $kind], ['format' => $format, 'f' => ['project_id' => $record['id']]]) ?>"><?= e(t($label)) ?></a>
<?php endforeach; endif; ?></div></div>
<div class="table-wrap"><table class="table"><thead><tr>
<?php foreach ($kind === 'zones' ? ['Zone code', 'Zone name', 'Parent zone'] : ['Team member', 'Username', 'Role in project'] as $label): ?><th><?= e(t($label)) ?></th><?php endforeach; ?>
<?php if ($canEdit): ?><th><?= e(t('Actions')) ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($lines as $line): ?><tr>
<?php foreach ($kind === 'zones' ? [$line['code'], $line['name'], $line['parent_code']] : [$line['user_name'], $line['username'], $line['role_in_project']] as $value): ?><td><?= e($value ?? '—') ?></td><?php endforeach; ?>
<?php if ($canEdit): ?><td><a class="btn btn-light btn-sm" href="<?= route('projects.children.edit', ['id' => $record['id'], 'kind' => $kind, 'link' => $line['id']]) ?>"><?= e(t('Edit')) ?></a>
<form class="d-inline" method="post" data-justify="<?= e(t('Reason for removing this project record')) ?>" action="<?= route('projects.children.delete', ['id' => $record['id'], 'kind' => $kind, 'link' => $line['id']]) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Remove')) ?></button></form></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div><?php if (!$lines): ?><div class="panel-body text-muted"><?= e(t('No records yet.')) ?></div><?php endif; ?></div>
<?php endforeach; ?>
<?php $tabs['team'] = ['label' => 'Team & zones', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if (can('contracts.view')): $contract=\App\Modules\Contracts\ContractRepository::forProject((int)$record['id']); ?><div class="panel"><div class="panel-head"><h2><?= e(t('Contract')) ?></h2></div><div class="panel-body">
<?php if ($contract): ?><a href="<?= route('contracts.show',['id'=>$contract['id']]) ?>"><?= e($contract['number']) ?></a><?php elseif (can('contracts.create')): ?><a class="btn btn-light" href="<?= route('contracts.create',[],['project_id'=>$record['id']]) ?>"><?= e(t('New contract')) ?></a><?php else: ?><p><?= e(t('No contract yet.')) ?></p><?php endif; ?></div></div><?php endif; ?>

<?php if (can('projects.budget.view')): $budget=\App\Modules\Budgets\BudgetRepository::forProject((int)$record['id']); ?><div class="panel"><div class="panel-head"><h2><?= e(t('Budget')) ?></h2></div><div class="panel-body">
<?php if ($budget): ?><a href="<?= route('budgets.show',['id'=>$budget['id']]) ?>"><?= e(t('Open budget')) ?> #<?= e($budget['id']) ?></a><?php elseif (can('projects.budget.create')): ?><a class="btn btn-light" href="<?= route('budgets.create',[],['project_id'=>$record['id']]) ?>"><?= e(t('New budget')) ?></a><?php else: ?><p><?= e(t('No budget yet.')) ?></p><?php endif; ?></div></div><?php endif; ?>

<?php if(can('finance.ipcs.view')): ?><div class="panel"><div class="panel-head"><h2><?= e(t('Progress billings')) ?></h2></div><div class="panel-body"><a class="btn btn-light" href="<?= route('receivables.ipcs.index') ?>"><?= e(t('Progress billing register')) ?></a><?php if(can('finance.ipcs.create')): ?><a class="btn btn-light" href="<?= route('receivables.ipcs.create',[],['project'=>$record['id']]) ?>"><?= e(t('New IPC draft')) ?></a><?php endif; ?></div></div><?php endif; ?>
<?php $tabs['commercial'] = ['label' => 'Contract & budget', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if (can('projects.items.view')): ?><?= View::partial('outputs::project_panel',['record'=>$record]) ?><?php endif; ?>
<?php $tabs['outputs'] = ['label' => 'Outputs', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if (can('technical.visits.view') || can('technical.submittals.view') || can('technical.mto.view')): ?><?= View::partial('technical::project_panel',['record'=>$record]) ?><?php endif; ?>
<?php $tabs['technical'] = ['label' => 'Technical office', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if(can('technical.work_orders.view')): ?><div class="panel"><div class="panel-head"><h2><?= e(t('Work orders')) ?></h2></div><div class="panel-body"><a class="btn btn-light" href="<?= route('work_orders.index',[],['f'=>['project_id'=>$record['id']]]) ?>"><?= e(t('Project work orders')) ?></a><?php if(can('technical.work_orders.create')): ?><a class="btn btn-light" href="<?= route('work_orders.create',[],['project_id'=>$record['id']]) ?>"><?= e(t('New work order')) ?></a><?php endif; ?></div></div><?php endif; ?>
<?php $tabs['work-orders'] = ['label' => 'Work orders', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if(can('site_work.view')): ?><div class="panel"><div class="panel-head"><h2><?= e(t('Installation and handover')) ?></h2></div><div class="panel-body"><?php foreach(\App\Modules\SiteWorks\SiteWorkRepository::forProject((int)$record['id']) as $s): ?><p><a href="<?= route('site_work.show',['id'=>$s['id']]) ?>"><?= e($s['number']) ?></a> · <?= e(t(\App\Modules\SiteWorks\SiteWorkRepository::STATES[$s['status']])) ?></p><?php endforeach; ?><?php if(can('site_work.create')): ?><a class="btn btn-light" href="<?= route('site_work.create',[],['project_id'=>$record['id']]) ?>"><?= e(t('New site record')) ?></a><?php endif; ?></div></div><?php endif; ?>
<?php $tabs['site'] = ['label' => 'Installation & handover', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?= View::partial('partials/attachments', ['entity' => 'project', 'id' => (int) $record['id'], 'title' => t('Project documents')]) ?>
<?php $tabs['documents'] = ['label' => 'Documents', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?= View::partial('partials/record_history', ['entity' => 'project', 'id' => (int) $record['id']]) ?>
<?php $tabs['history'] = ['label' => 'History', 'content' => (string) ob_get_clean()]; ?>
<?php ob_start(); ?>
<?php if ($canDelete): ?><form class="panel" method="post" action="<?= route('projects.delete', ['id' => $record['id']]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::textarea('reason', t('Reason for deletion'), null, ['required' => true, 'maxlength' => 500]) ?>
<button class="btn btn-danger" data-confirm="<?= e(t('Delete this project and its zones and team records? Linked business records must be reassigned first.')) ?>"><?= e(t('Delete')) ?></button></div></form><?php endif; ?>
<?php $tabs['manage'] = ['label' => 'Manage', 'content' => (string) ob_get_clean()]; ?>
<?= View::partial('partials/detail_tabs', ['id' => 'project', 'label' => t('Project sections'), 'tabs' => $tabs]) ?>
