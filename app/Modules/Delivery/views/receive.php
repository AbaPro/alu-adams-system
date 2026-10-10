<?php use App\Core\{Form,View};use App\Modules\Delivery\DeliveryRepository as R; ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>[t('Delivery notes')=>route('delivery.index'),$record['number']=>route('delivery.show',['id'=>$record['id']]),t('Site receiving')=>null]]) ?>
<form class="panel" method="post" action="<?= route('delivery.receive.store',['id'=>$record['id']]) ?>"><?= csrf_field() ?><div class="panel-body"><p><?= e(t('Choose units with the same outcome. Create separate reports for accepted and disputed units. A disputed unit stays shipped until a fresh signed acceptance is approved.')) ?></p>
<?php foreach($items as $l): ?><div class="form-check"><input class="form-check-input" id="receipt-unit-<?= (int)$l['id'] ?>" type="checkbox" name="units[]" value="<?= (int)$l['id'] ?>"><label class="form-check-label" for="receipt-unit-<?= (int)$l['id'] ?>"><?= e($l['unit_code'].' · '.t(ucfirst($l['status']))) ?></label></div><?php endforeach; ?>
<?= Form::select('outcome',t('Receiving outcome'),array_map('t',R::OUTCOMES),null,['required'=>true]) ?>
<?= Form::input('receiver_name',t('Site receiver name'),null,['required'=>true,'maxlength'=>190]) ?>
<?= Form::textarea('notes',t('Receipt details / damage or missing-unit explanation'),null,['required'=>true,'maxlength'=>5000]) ?>
<?= Form::textarea('reason',t('Reason for recording this report'),null,['required'=>true,'maxlength'=>1000]) ?>
<button class="btn btn-primary"><?= e(t('Create site report')) ?></button></div></form>
