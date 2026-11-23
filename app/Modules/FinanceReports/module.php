<?php
use App\Modules\FinanceReports\ReportRepository as R;
use App\Modules\Payments\PaymentRepository as P;
use App\Modules\Custody\CustodyRepository as C;
use App\Modules\Receivables\ReceivableRepository as V;

$money=fn($label,$sql,$key)=>['label'=>$label,'sql'=>$sql,'type'=>'money','render'=>fn($r)=>e(R::formatMoney((string)$r[$key])),'export_value'=>fn($r)=>(string)$r[$key]];
$lists=[];
foreach(R::REPORTS as $kind=>[$title,$permission,$help]){
    $account=in_array($kind,['accounts','cash'],true);
    $cols=$account?['account'=>['label'=>'Account','sql'=>'a.code','searchable'=>true],'name'=>['label'=>'Account name','sql'=>'a.name','searchable'=>true,'visible'=>false],'currency'=>['label'=>'Currency','sql'=>'a.currency']]:['number'=>['label'=>'Document','sql'=>'r.number','searchable'=>true],'currency'=>['label'=>'Currency','sql'=>'r.currency']];
    $filters=['currency'=>['label'=>'Currency','type'=>'text','sql'=>$account?'a.currency':'r.currency']];
    if($kind==='accounts'){
        $from=R::reconciliationFrom();$id='a.id';$extra='a.deleted_at IS NULL';
        $health="CASE WHEN a.initialized_at IS NULL AND COALESCE(l.postings,0)=0 AND a.balance=0 THEN 'uninitialized' WHEN a.initialized_at IS NULL OR COALESCE(l.openings,0)<>1 OR COALESCE(l.first_opening,0)<>1 OR COALESCE(l.broken,0)>0 THEN 'ledger_error' WHEN a.balance<>COALESCE(l.ledger_balance,0) THEN 'cache_mismatch' ELSE 'balanced' END";
        $cols+=['balance'=>$money('Account balance','a.balance','balance'),'ledger_balance'=>$money('Ledger balance','COALESCE(l.ledger_balance,0)','ledger_balance'),'difference'=>$money('Difference','a.balance-COALESCE(l.ledger_balance,0)','difference'),'postings'=>['label'=>'Postings','sql'=>'COALESCE(l.postings,0)','visible'=>false],'health'=>['label'=>'Reconciliation','sql'=>$health,'map'=>array_map('t',['balanced'=>'Balanced','uninitialized'=>'Opening not approved','cache_mismatch'=>'Cache mismatch','ledger_error'=>'Ledger error'])]];
        $filters['health']=['label'=>'Reconciliation','type'=>'select','sql'=>$health,'options'=>['balanced'=>'Balanced','uninitialized'=>'Opening not approved','cache_mismatch'=>'Cache mismatch','ledger_error'=>'Ledger error']];
        $row=fn($r)=>route('finance.accounts.show',['id'=>$r['__id']]);
    } elseif($kind==='cash'){
        $from='ledger_entries l JOIN finance_accounts a ON a.id=l.account_id';$id='l.id';$extra='a.deleted_at IS NULL';
        $cols+=['date'=>['label'=>'Document date','sql'=>'l.date','type'=>'date'],'direction'=>['label'=>'Direction','sql'=>'l.direction','map'=>array_map('t',['credit'=>'Increase','debit'=>'Decrease'])],'amount'=>$money('Amount','l.amount','amount'),'balance_after'=>$money('Balance after posting','l.balance_after','balance_after'),'source'=>['label'=>'Source','sql'=>'l.source_type','searchable'=>true,'map'=>array_map('t',['account_opening'=>'Opening balance','account_adjustment'=>'Balance adjustment','transfer_out'=>'Transfer debit (including fees)','transfer_in'=>'Internal transfer credit','cheque_clearance'=>'Cheque clearance','cheque_bounce'=>'Cheque bounce reversal','lg_margin'=>'Guarantee cash margin','lg_margin_release'=>'Guarantee margin returned','lg_commission'=>'Guarantee bank commission','cash_voucher'=>'Cash voucher','voucher_reversal'=>'Cash voucher reversal','custody_advance'=>'Employee advance','custody_return'=>'Cash return','custody_return_reversal'=>'Cash return reversal','client_receipt'=>'Client collection','receipt_reversal'=>'Client collection reversal'])],'description'=>['label'=>'Description','sql'=>'l.description','visible'=>false],'posting'=>['label'=>'Posting no.','sql'=>'l.id','visible'=>false],'posted_at'=>['label'=>'Posted at','sql'=>'l.created_at','visible'=>false]];
        $filters+=['account'=>['label'=>'Account code','type'=>'text','sql'=>'a.code'],'date'=>['label'=>'Document date','type'=>'date_range','sql'=>'l.date','where'=>fn($v)=>R::dateFilter($v)],'direction'=>['label'=>'Direction','type'=>'select','sql'=>'l.direction','options'=>['credit'=>'Increase','debit'=>'Decrease']],'source'=>['label'=>'Source type','type'=>'select','sql'=>'l.source_type','options'=>$cols['source']['map']]];
        $row=null;
    } else {
        $from=match($kind){'payables'=>P::from('bills'),'receivables'=>V::from('invoices'),'advances'=>C::FROM};$id='r.id';
        $amount=match($kind){'payables'=>'r.total-r.paid_amount','receivables'=>'r.total-r.collected_amount','advances'=>'r.amount-r.settled_amount-r.returned_amount'};
        $due=$kind==='advances'?'r.settle_by':'r.due_date';
        $extra="r.deleted_at IS NULL AND r.status IN(".($kind==='advances'?"'open','partially_settled'":"'approved','partially_paid'").") AND ($amount)>0";
        if($kind==='receivables')$extra="r.deleted_at IS NULL AND r.status IN('approved','partially_paid') AND ($amount)>0";
        $party=match($kind){'payables'=>'v.name','receivables'=>'p.name','advances'=>'COALESCE(u.name,fp.name)'};
        $cols+=['party'=>['label'=>$kind==='payables'?'Vendor':($kind==='advances'?'Employee':'Project'),'sql'=>$party,'searchable'=>true],'due'=>['label'=>'Due date','sql'=>$due,'type'=>'date'],'outstanding'=>$money('Outstanding',$amount,'outstanding'),'days'=>['label'=>'Days overdue','sql'=>"GREATEST(DATEDIFF(CURRENT_DATE,$due),0)"]];
        $age="CASE WHEN $due>=CURRENT_DATE THEN 'current' WHEN DATEDIFF(CURRENT_DATE,$due)<=30 THEN '1_30' WHEN DATEDIFF(CURRENT_DATE,$due)<=60 THEN '31_60' WHEN DATEDIFF(CURRENT_DATE,$due)<=90 THEN '61_90' ELSE 'over_90' END";
        $ages=['current'=>'Not overdue','1_30'=>'1–30 days','31_60'=>'31–60 days','61_90'=>'61–90 days','over_90'=>'Over 90 days'];
        $cols['aging']=['label'=>'Age','sql'=>$age,'map'=>array_map('t',$ages)];
        foreach($ages as $key=>$label)$cols[$key]=$money($label,"CASE WHEN ($age)='$key' THEN ($amount) ELSE 0 END",$key)+['visible'=>false];
        $filters['aging']=['label'=>'Age','type'=>'select','sql'=>$age,'options'=>$ages];
        $row=match($kind){'payables'=>fn($r)=>route('payments.bills.show',['id'=>$r['__id']]),'receivables'=>fn($r)=>route('receivables.invoices.show',['id'=>$r['__id']]),'advances'=>fn($r)=>route('custodies.show',['id'=>$r['__id']])};
    }
    $lists['finance_report_'.$kind]=['title'=>$title,'permission'=>'finance.reports.view','export_permission'=>'finance.reports.export','id'=>$id,'from'=>$from,'where'=>function()use($kind,$extra){[$q,$p]=R::scope($kind);return ["($extra) AND ($q)",$p];},'export_scope'=>fn()=>R::scope($kind,'export'),'columns'=>$cols,'filters'=>$filters,'default_sort'=>[$kind==='cash'?'posting':($account?'account':'due'),'asc'],'row_url'=>$row];
}
$parents=['finance.accounts.index','finance.banks.index','finance.adjustments.index','cheques.index','cheque_books.index','transfers.index','beneficiaries.index','payments.bills.index','payments.vouchers.index','custodies.index','receivables.invoices.index','receivables.ipcs.index','receivables.receipts.index'];
return ['key'=>'finance_reports','name'=>'Finance reports','order'=>360,
    'permissions'=>['finance.reports.view'=>['View finance reports','roles'=>['ceo','finance_manager','accountant']],'finance.reports.export'=>['Export finance reports','roles'=>['ceo','finance_manager','accountant']],'finance.accounts.reconcile'=>['Restore account balance cache from intact ledger','roles'=>['ceo','finance_manager'],'sensitive'=>true]],
    'routes'=>[['GET','/finance/reports','ReportController@index','finance.reports.view','finance.reports.index'],['GET','/finance/reports/{kind}','ReportController@show','finance.reports.view','finance.reports.show'],['POST','/finance/reports/accounts/{id}/repair','ReportController@repair','finance.accounts.reconcile','finance.reports.repair']],
    'menu'=>[['group'=>'finance','label'=>'Finance reports','icon'=>'chart-bar','route'=>'finance.reports.index','permission'=>'finance.reports.view','parent_routes'=>$parents]],'lists'=>$lists];
