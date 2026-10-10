<?php use App\Core\{View,Form}; ?>
<?= View::partial('partials/page_header',['title'=>$title]) ?>
<form class="panel" method="post" action="<?= $action ?>"><?= csrf_field() ?><div class="panel-body"><p><?= e(t('Save a draft, attach the transfer paper, then request approval. A different Finance approver posts the amount and fees. Internal transfers credit the destination with the amount only.')) ?></p>
<p><?= e(t('Search the beneficiary choices by name or account number to fill the bank details.')) ?></p>
<div class="row g-3"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div>
<div class="row g-3" id="beneficiary-preview"><?php foreach(['preview_name'=>'Selected beneficiary name','preview_bank'=>'Selected beneficiary bank','preview_account'=>'Selected account number','preview_iban'=>'Selected IBAN'] as $key=>$label): ?><div class="col-md-6"><?= Form::input($key,t($label),null,['readonly'=>true]) ?></div><?php endforeach; ?></div>
<?php if($changeReason): ?><?= Form::textarea('reason',t('Reason for change'),null,['required'=>true]) ?><?php endif; ?></div><div class="panel-foot"><button class="btn btn-primary"><?= e(t('Save transfer draft')) ?></button></div></form>
<script>
(() => {
 const rows=<?= json_encode($beneficiaries,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const select=document.querySelector('[name=beneficiary_id]');
 function fill(){const b=rows.find(b=>String(b.id)===select.value)||{};for(const [key,value] of Object.entries({preview_name:b.name,preview_bank:b.bank_name,preview_account:b.account_no,preview_iban:b.iban}))document.querySelector(`[name=${key}]`).value=value||'';}
 select.addEventListener('change',fill);fill();
 const kind=document.querySelector('[name=destination]'), company=document.querySelector('[name=to_account_id]');
 function sync(){const internal=kind.value==='internal';select.closest('.col-md-6').hidden=internal;company.closest('.col-md-6').hidden=!internal;document.querySelector('#beneficiary-preview').hidden=internal;const unused=internal?select:company;if(unused.tomselect)unused.tomselect.clear();else unused.value='';fill();}
 kind.addEventListener('change',sync);sync();
})();
</script>
