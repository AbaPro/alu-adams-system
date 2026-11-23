<?php
$financeLinks=[
 ['finance.accounts.index','finance.accounts.view','Finance accounts'],['finance.banks.index','finance.banks.view','Banks'],
 ['finance.adjustments.index','finance.adjustments.view','Balance adjustments'],['cheques.index','finance.cheques.view','Cheques'],
 ['transfers.index','finance.transfers.view','Transfers'],['beneficiaries.index','finance.beneficiaries.view','Beneficiaries'],
 ['payments.bills.index','finance.bills.view','Vendor bills'],['payments.vouchers.index','finance.vouchers.view','Payment vouchers'],
 ['custodies.index','finance.custodies.view','Employee advances'],['receivables.ipcs.index','finance.ipcs.view','Progress billings'],
 ['receivables.invoices.index','finance.invoices.view','Client invoices'],['receivables.receipts.index','finance.receipts.view','Collections'],
 ['client_advances.index','finance.client_advances.view','Customer advances'],['treasury_statements.index','finance.statements.view','Bank statements and cash counts'],
 ['finance.reports.index','finance.reports.view','Finance reports'],['guarantees.index','finance.guarantees.view','Letters of guarantee'],
 ['gl.index','gl.journals.view','Accounting']
]; ?>
<nav class="panel" aria-label="<?= e(t('Finance pages')) ?>"><div class="panel-body d-flex gap-2 flex-wrap">
<?php foreach($financeLinks as [$name,$permission,$label]): if(can($permission)): ?><a class="btn btn-light" href="<?= route($name) ?>"><?= e(t($label)) ?></a><?php endif; endforeach; ?>
</div></nav>
