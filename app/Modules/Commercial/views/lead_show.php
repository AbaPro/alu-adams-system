<?php use App\Core\{Form, View}; ?>
<?= View::partial('partials/page_header', ['title'=>$record['name'],'subtitle'=>$record['code'] . ' · ' . t(App\Modules\Commercial\LeadRepository::STATUSES[$record['status']]),'crumbs'=>[t('Leads')=>route('leads.index'),$record['name']=>null],
    'actions'=>$canEdit ? '<a class="btn btn-primary" href="' . route('leads.edit',['id'=>$record['id']]) . '">' . e(t('Edit')) . '</a>' : '']) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid"><?= View::partial('partials/directory_details',['record'=>$record,'fields'=>$fields]) ?></dl></div></div>
<?php if (can('quotations.view')): ?><div class="panel"><div class="panel-head"><h2><?= e(t('Quotations')) ?></h2>
<?php if (can('quotations.create') && !$quotations && !in_array($record['status'],['won','lost'],true)): ?><a class="btn btn-light ms-auto" href="<?= route('quotations.create',['id'=>$record['id']]) ?>"><?= e(t('New quotation')) ?></a><?php endif; ?></div>
<div class="table-wrap"><table class="table"><thead><tr><?php foreach (['Quotation number','Revision','Status','Valid until','Total'] as $label): ?><th><?= e(t($label)) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($quotations as $q): ?><tr><td><a href="<?= route('quotations.show',['id'=>$q['id']]) ?>"><?= e($q['number']) ?></a></td><td><?= e($q['revision']) ?></td><td><?= e(t(App\Modules\Commercial\QuotationRepository::STATUSES[$q['status']])) ?></td><td><?= e(fmt_date($q['valid_until'])) ?></td><td><?= e(money($q['total'])) ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?= View::partial('partials/attachments',['entity'=>'lead','id'=>(int)$record['id']]) ?>
<?= View::partial('partials/record_history',['entity'=>'lead','id'=>(int)$record['id']]) ?>
<?php if ($canEdit && !in_array($record['status'],['won','lost'],true)): ?><form class="panel" method="post" action="<?= route('leads.lost',['id'=>$record['id']]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::textarea('loss_reason',t('Reason for closing as lost'),null,['required'=>true,'maxlength'=>500]) ?><button class="btn btn-light"><?= e(t('Close as lost')) ?></button></div></form><?php endif; ?>
<?php if ($canDelete): ?><form class="panel" method="post" action="<?= route('leads.delete',['id'=>$record['id']]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::textarea('reason',t('Reason for deletion'),null,['required'=>true,'maxlength'=>500]) ?><button class="btn btn-danger" data-confirm="<?= e(t('Delete this lead? Linked quotations must be retained.')) ?>"><?= e(t('Delete')) ?></button></div></form><?php endif; ?>
