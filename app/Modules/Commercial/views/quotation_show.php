<?php use App\Core\{Form, View}; use App\Modules\Commercial\{LeadRepository, QuotationRepository}; $id = $record['id']; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>$record['lead_name'] . ' · ' . t(QuotationRepository::STATUSES[$record['status']]),'crumbs'=>[t('Quotations')=>route('quotations.index'),$title=>null],
    'actions'=>($canEdit ? '<a class="btn btn-primary" href="' . route('quotations.edit',['id'=>$id]) . '">' . e(t('Edit draft')) . '</a>' : '')
        . (can('quotations.export') ? '<a class="btn btn-light" href="' . route('quotations.pdf',['id'=>$id]) . '">' . e(t('Quotation PDF')) . '</a>' : '')]) ?>
<div class="panel"><div class="panel-body"><dl class="dl-grid">
<?php foreach (['date'=>'Quotation date','valid_until'=>'Valid until','subtotal'=>'Subtotal','discount'=>'Discount amount','vat_rate'=>'VAT rate (%)','vat_amount'=>'VAT amount','total'=>'Total','notes'=>'Notes / terms'] as $key=>$label): ?><dt><?= e(t($label)) ?></dt><dd><?= e(in_array($key,['subtotal','discount','vat_amount','total'],true) ? money($record[$key]) : $record[$key]) ?></dd><?php endforeach; ?>
</dl><?php if (LeadRepository::find($record['lead_id'])): ?><a href="<?= route('leads.show',['id'=>$record['lead_id']]) ?>"><?= e(t('Open lead')) ?></a><?php endif; ?>
<?php if ($record['supersedes_id'] && QuotationRepository::find($record['supersedes_id'])): ?><a class="ms-auto" href="<?= route('quotations.show',['id'=>$record['supersedes_id']]) ?>"><?= e(t('Previous revision')) ?></a><?php endif; ?></div></div>
<div class="panel"><div class="panel-head"><h2><?= e(t('Items')) ?></h2><div class="ms-auto gap-row">
<?php if ($canEdit): ?><a class="btn btn-light" href="<?= route('quotations.items.create',['id'=>$id]) ?>"><?= e(t('Add item')) ?></a><?php endif; ?>
<?php if (can('quotations.export')): foreach (['csv'=>'CSV','xlsx'=>'Excel','pdf'=>'PDF'] as $format=>$label): ?><a class="btn btn-light btn-sm" href="<?= route('lists.export',['list'=>'quotation_items'],['format'=>$format,'f'=>['quotation_id'=>$id]]) ?>"><?= e(t($label)) ?></a><?php endforeach; endif; ?>
</div></div><div class="table-wrap"><table class="table"><thead><tr><?php foreach (['Description','Unit','Quantity','Width (mm)','Height (mm)','Area per piece (m²)','Unit price','Line total'] as $label): ?><th><?= e(t($label)) ?></th><?php endforeach; ?><?php if ($canEdit): ?><th><?= e(t('Actions')) ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach ($items as $line): ?><tr><?php foreach (['description','unit','qty','width_mm','height_mm','area_m2','unit_price','total'] as $key): ?><td><?= e(in_array($key,['unit_price','total'],true) ? money($line[$key]) : ($line[$key] ?? '—')) ?></td><?php endforeach; ?>
<?php if ($canEdit): ?><td><a class="btn btn-light btn-sm" href="<?= route('quotations.items.edit',['id'=>$id,'link'=>$line['id']]) ?>"><?= e(t('Edit')) ?></a><form class="d-inline" data-justify="<?= e(t('Reason for removing this item')) ?>" method="post" action="<?= route('quotations.items.delete',['id'=>$id,'link'=>$line['id']]) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Remove')) ?></button></form></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div></div>
<div class="panel"><div class="panel-body gap-row">
<?php if ($canEdit && can('quotations.submit')): ?><form method="post" action="<?= route('quotations.submit',['id'=>$id]) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= e(t('Submit for approval')) ?></button></form><?php endif; ?>
<?php if ($canSend && $record['status']==='approved'): ?><form method="post" action="<?= route('quotations.send',['id'=>$id]) ?>"><?= csrf_field() ?><button class="btn btn-primary"><?= e(t('Mark as sent')) ?></button></form><?php endif; ?>
<?php if ($record['approval_id']): ?><a class="btn btn-light" href="<?= route('approvals.show',['id'=>$record['approval_id']]) ?>"><?= e(t('Approval request')) ?></a><?php endif; ?>
</div></div>
<?php if ($canSend && $record['status']==='sent'): ?><form class="panel" method="post" action="<?= route('quotations.decide',['id'=>$id]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::select('decision',t('Client decision'),['accepted'=>t('Accepted'),'rejected'=>t('Rejected')],null,['required'=>true]) ?>
<?= Form::textarea('reason',t('Client decision details'),null,['required'=>true,'maxlength'=>500]) ?><button class="btn btn-primary"><?= e(t('Record client decision')) ?></button></div></form><?php endif; ?>
<?php if (can('quotations.create') && QuotationRepository::find($id,'quotations.edit') && in_array($record['status'],['approved','sent','rejected','expired'],true)): ?><form class="panel" method="post" action="<?= route('quotations.revise',['id'=>$id]) ?>"><?= csrf_field() ?><div class="panel-body">
<?= Form::textarea('revision_reason',t('Reason for a new revision'),null,['required'=>true,'maxlength'=>500]) ?><button class="btn btn-light"><?= e(t('Create revision')) ?></button></div></form><?php endif; ?>
<?= View::partial('partials/attachments',['entity'=>'quotation','id'=>(int)$id]) ?>
<?= View::partial('partials/record_history',['entity'=>'quotation','id'=>(int)$id]) ?>

<?php if ($record['status']==='accepted' && can('contracts.create')): ?><a class="btn btn-primary" href="<?= route('contracts.create',[],['quotation_id'=>$id]) ?>"><?= e(t('Create project contract')) ?></a><?php endif; ?>
