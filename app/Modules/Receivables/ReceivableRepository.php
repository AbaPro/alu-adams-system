<?php
declare(strict_types=1);
namespace App\Modules\Receivables;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Permission,Search,Validator,Notify};
use App\Modules\Finance\AccountRepository as A;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Contracts\ContractRepository as C;
use App\Modules\Clients\ClientRepository as Client;
use App\Modules\Cheques\ChequeRepository as Cheque;
final class ReceivableRepository
{
 public const TABLES=['ipcs'=>'progress_billings','invoices'=>'client_invoices','receipts'=>'receipts'];
 public const ENTITIES=['ipcs'=>'progress_billing','invoices'=>'client_invoice','receipts'=>'receipt'];
 public const TITLES=['ipcs'=>'Progress billings','invoices'=>'Client invoices','receipts'=>'Collections'];
 public const STATUSES=['draft'=>'Draft','pending'=>'Pending approval','ready'=>'Ready to submit','submitted'=>'Submitted to client','certified'=>'Client certified','rejected'=>'Client rejected','approved'=>'Approved','partially_paid'=>'Partially collected','paid'=>'Collected','posted'=>'Posted','reversed'=>'Reversed'];
 public static function key(string $kind,string $verb='view'): string {return 'finance.'.$kind.'.'.$verb;}
 public static function from(string $kind): string {return self::TABLES[$kind].' r '.($kind==='receipts'?'JOIN client_invoices i ON i.id=r.client_invoice_id JOIN projects p ON p.id=i.project_id JOIN finance_accounts a ON a.id=r.account_id':'JOIN projects p ON p.id=r.project_id');}
 private static function tx(callable $fn): mixed {try{return DB::transaction($fn);}catch(\PDOException $e){if(in_array($e->errorInfo[1]??0,[1062,1205,1213],true))throw new HttpException(409,'A related document changed or is already linked. Reload and try again.');throw $e;}}
 public static function scope(string $kind,string $verb='view'): array
 {
  [$q,$p]=P::scope(self::key($kind,$verb),'p');[$v,$vp]=P::scope('finance.receivables.view_values','p');
  $q="p.deleted_at IS NULL AND ($q) AND ($v)";$p=[...$p,...$vp];
  if($kind==='receipts'){
   [$a,$ap]=A::scope(self::key($kind,$verb));[$b,$bp]=A::scope('finance.view_balances');[$i,$ip]=P::scope(self::key('invoices'),'p');
   $q.=" AND i.deleted_at IS NULL AND a.deleted_at IS NULL AND ($a) AND ($b) AND ($i)";$p=[...$p,...$ap,...$bp,...$ip];
  }
  return [$q,$p];
 }
 public static function find(string $kind,int $id,string $verb='view',bool $lock=false): ?array
 {
  [$q,$p]=self::scope($kind,$verb);return DB::one('SELECT r.*'.($kind==='receipts'?',i.project_id,i.client_id,a.code AS account_code':'').' FROM '.self::from($kind)." WHERE r.id=? AND r.deleted_at IS NULL AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);
 }
 public static function options(string $kind,array $statuses=[]): array
 {
  [$q,$p]=self::scope($kind);$extra='';if($statuses){$extra=' AND r.status IN('.implode(',',array_fill(0,count($statuses),'?')).')';$p=[...$p,...$statuses];}
  if($kind==='ipcs')$extra.=' AND NOT EXISTS(SELECT 1 FROM client_invoices ci WHERE ci.progress_billing_id=r.id AND ci.deleted_at IS NULL)';
  return array_column(DB::all('SELECT r.id,r.number FROM '.self::from($kind)." WHERE r.deleted_at IS NULL AND ($q)$extra ORDER BY r.id DESC",$p),'number','id');
 }
 private static function chequeOptions(): array
 {
  [$q,$p]=Cheque::scope();return array_column(DB::all("SELECT c.id,CONCAT(c.serial_no,' · ',a.code,' · ',c.amount,' ',a.currency) AS label FROM cheques c JOIN finance_accounts a ON a.id=c.account_id WHERE c.deleted_at IS NULL AND a.deleted_at IS NULL AND c.direction='received' AND c.status='cleared' AND c.pending_action IS NULL AND ($q) AND NOT EXISTS(SELECT 1 FROM receipts s WHERE s.cheque_id=c.id AND s.deleted_at IS NULL AND s.status<>'reversed') ORDER BY c.id DESC",$p),'label','id');
 }
 public static function fields(string $kind,string $verb='create'): array
 {
  $date=['rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')];$money=['rules'=>'required|decimal','type'=>'number','step'=>'0.01','min'=>'0'];
  [$q,$p]=P::scope(self::key($kind,$verb),'p');[$v,$vp]=P::scope('finance.receivables.view_values','p');[$pv,$pp]=P::scope('projects.view','p');
  $projects=array_column(DB::all("SELECT p.id,CONCAT(p.code,' · ',p.name) AS label FROM projects p WHERE p.deleted_at IS NULL AND p.status='active' AND EXISTS(SELECT 1 FROM contracts c WHERE c.project_id=p.id AND c.status='signed' AND c.deleted_at IS NULL) AND ($q) AND ($v) AND ($pv) ORDER BY p.code",[...$p,...$vp,...$pp]),'label','id');
  if($kind==='ipcs')$f=['project_id'=>['label'=>'Project','rules'=>'required|int','options'=>$projects], 'currency'=>['label'=>'Contract currency','rules'=>'required|string|regex:/^[A-Z]{3}$/','default'=>setting('finance.currency','EGP')], 'period_from'=>['label'=>'Period from']+$date,'period_to'=>['label'=>'Period to']+$date,'submission_due_at'=>['label'=>'Submission due date']+$date,'billing_mode'=>['label'=>'Billing basis','rules'=>'nullable|in:aggregate,boq','options'=>['aggregate'=>'Cumulative amount','boq'=>'Priced BOQ milestones'],'default'=>'aggregate'],'gross_amount'=>['label'=>'Cumulative work before VAT (calculated for priced BOQ)','rules'=>'nullable|decimal','step'=>'0.01'],'advance_recovery'=>['label'=>'Advance recovery for this period','default'=>'0.00']+$money];
  elseif($kind==='invoices')$f=['project_id'=>['label'=>'Project','rules'=>'required|int','options'=>$projects],'progress_billing_id'=>['label'=>'Certified IPC (optional)','rules'=>'nullable|int','options'=>self::options('ipcs',['certified'])],'date'=>['label'=>'Invoice date']+$date,'due_date'=>['label'=>'Collection due date']+$date,'currency'=>['label'=>'Currency','rules'=>'required|string|regex:/^[A-Z]{3}$/','default'=>setting('finance.currency','EGP')],'subtotal'=>['label'=>'Subtotal before VAT (copied for an IPC)']+$money,'vat_rate'=>['label'=>'VAT rate (%) (copied for an IPC)','default'=>setting('finance.vat_rate','14')]+$money];
  else $f=['client_invoice_id'=>['label'=>'Client invoice','rules'=>'required|int','options'=>self::options('invoices',['approved','partially_paid'])],'account_id'=>['label'=>'Receiving account','rules'=>'required|int','options'=>A::options(self::key($kind,$verb))],'method'=>['label'=>'Collection method','rules'=>'required|in:cash,bank,cheque','options'=>['cash'=>'Cash to safe','bank'=>'Bank receipt','cheque'=>'Cleared received cheque']],'cheque_id'=>['label'=>'Cleared received cheque (cheque method only)','rules'=>'nullable|int','options'=>self::chequeOptions()],'date'=>['label'=>'Receipt date']+$date,'reference'=>['label'=>'Receipt / bank reference','rules'=>'required|string|max:190'],'amount'=>['label'=>'Collected amount']+$money];
  $f['description']=['label'=>'Description','rules'=>'required|string|max:2000','textarea'=>true];return $f;
 }
 private static function input(string $kind,array $in): array
 {
  foreach(['id','number','status','client_id','contract_id','previous_amount','this_amount','retention_pct','retention','vat','net_amount','extra_deductions','progress_payload','deductions','total','collected_amount','approval_id','submitted_at','client_approved_at','posted_at','reversed_at','pending_action','action_reason','reviewed_attachment_id','created_by','updated_by','deleted_at'] as $k)if(array_key_exists($k,$in))throw new HttpException(422,'Calculated and workflow fields cannot be supplied.');
  if($kind==='receipts' && (isset($in['currency']) || isset($in['project_id'])))throw new HttpException(422,'Invoice determines the project and currency.');
  [$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::fields($kind)));if($e)throw new HttpException(422,implode(' ',$e));
  if($kind==='ipcs'){$d['billing_mode']=$d['billing_mode']?:'aggregate';$payload=$in['progress_lines']??[];if(!is_array($payload) || count($payload)>1000)throw new HttpException(422,'Invalid progress lines.');$d['progress_payload']=$d['billing_mode']==='boq'?json_encode($payload,JSON_THROW_ON_ERROR):null;$d['gross_amount']=$d['gross_amount']??'0';}
  foreach(['gross_amount','advance_recovery','subtotal','vat_rate','amount'] as $k)if(isset($d[$k]))$d[$k]=A::money($d[$k]);
  if(isset($d['vat_rate']) && bccomp($d['vat_rate'],'100',2)>0)throw new HttpException(422,'VAT rate must be between zero and 100.');
  if($kind==='ipcs'){if($d['period_from']>$d['period_to'] || $d['submission_due_at']<$d['period_to'])throw new HttpException(422,'Check the period and submission due dates.');}
  elseif($d['date']>date('Y-m-d') || ($kind==='invoices' && $d['due_date']<$d['date']))throw new HttpException(422,'Check the document and due dates.');
  A::reason($d['description']);return $d;
 }
 private static function percent(string $amount,string $pct): string {return bcdiv(bcadd(bcmul($amount,$pct,4),'0.5',4),'100',2);}
 private static function positive(string $v): void {if(bccomp($v,'0',2)<=0)throw new HttpException(422,'Amount must be greater than zero.');if(bccomp($v,'9999999999999.99',2)>0)throw new HttpException(422,'Amount exceeds the supported limit.');}
 private static function contract(int $project,bool $lock=true): array
 {
  $r=DB::one("SELECT * FROM contracts WHERE project_id=? AND status='signed' AND deleted_at IS NULL".($lock?' FOR UPDATE':''),[$project])??throw new HttpException(409,'A signed contract is required.');
  if(!C::find((int)$r['id']))throw new HttpException(403,'Contract outside your scope.');return $r;
 }
 private static function project(int $id,string $kind,string $verb,bool $active): array
 {
  $p=P::find($id,self::key($kind,$verb))??throw new HttpException(404,'Project outside your scope.');
  if(!P::find($id,'finance.receivables.view_values') || !P::find($id))throw new HttpException(403,'Project or receivable value access required.');
  $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])??throw new HttpException(404,'Project unavailable.');
  if($active && $p['status']!=='active')throw new HttpException(409,'Project must be active.');return $p;
 }
 /** Account → project → contract → IPC → invoice → receipt; aggregate reads are current. */
 private static function locked(string $kind,int $id,string $verb): array
 {
  $before=self::find($kind,$id,$verb)??throw new HttpException(404,'Document outside your scope.');
  if($kind==='receipts')A::find((int)$before['account_id'],self::key($kind,$verb),true)??throw new HttpException(404,'Receiving account unavailable.');
  self::project((int)$before['project_id'],$kind,$verb,false);
  if($kind!=='receipts')DB::all('SELECT id FROM contracts WHERE project_id=? FOR UPDATE',[$before['project_id']]);
  if($kind==='invoices' && $before['progress_billing_id'])DB::one('SELECT id FROM progress_billings WHERE id=? FOR UPDATE',[$before['progress_billing_id']]);
  if($kind==='receipts')DB::one('SELECT id FROM client_invoices WHERE id=? FOR UPDATE',[$before['client_invoice_id']]);
  return self::find($kind,$id,$verb,true)??throw new HttpException(404,'Document unavailable.');
 }
 private static function ipcTerms(array $d,int $id=0): array
 {
  $c=self::contract((int)$d['project_id']);$prev='0.00';$recovered='0.00';$last=null;
  foreach(DB::all("SELECT * FROM progress_billings WHERE project_id=? AND id<>? AND deleted_at IS NULL AND status='certified' ORDER BY id FOR UPDATE",[$d['project_id'],$id]) as $r){if(bccomp($r['gross_amount'],$prev,2)>0){$prev=$r['gross_amount'];$last=$r;}$recovered=bcadd($recovered,$r['advance_recovery'],2);}
  if($last && ($d['billing_mode']??'aggregate')!==$last['billing_mode'])throw new HttpException(409,'Keep one progress billing basis for this contract: cumulative amounts or priced BOQ milestones.');
  if($last && $d['period_from']<=$last['period_to'])throw new HttpException(409,'IPC periods must follow the last certified period.');
  if(($d['billing_mode']??'aggregate')==='boq'){[, $d['gross_amount']]=PricedBillingRepository::calculate($c,json_decode($d['progress_payload']?:'[]',true,512,JSON_THROW_ON_ERROR),$last?(int)$last['id']:null);}
  $periodAmount=bcsub($d['gross_amount'],$prev,2);self::positive($periodAmount);
  $cumTotal=bcadd($d['gross_amount'],self::percent($d['gross_amount'],$c['vat_rate']),2);
  if(bccomp($cumTotal,$c['value'],2)>0)throw new HttpException(409,'Cumulative billing exceeds the effective signed contract value.');
  $rules=PricedBillingRepository::rules((int)$c['id']);$deductions=PricedBillingRepository::calculateDeductions($c,$periodAmount,$id);$ret=self::percent($periodAmount,$c['retention_pct']);$extra='0.00';if(array_filter($rules,fn($r)=>$r['treatment']==='retention'))$ret='0.00';if(array_filter($rules,fn($r)=>$r['treatment']==='advance'))$d['advance_recovery']='0.00';foreach($deductions as $ded){if($ded['treatment']==='retention')$ret=bcadd($ret,$ded['amount'],2);elseif($ded['treatment']==='advance')$d['advance_recovery']=bcadd($d['advance_recovery'],$ded['amount'],2);else $extra=bcadd($extra,$ded['amount'],2);}
  $advanceCap=self::percent(bcdiv(bcmul($c['value'],'100',4),bcadd('100',$c['vat_rate'],2),2),$c['advance_payment_pct']);
  if(bccomp(bcadd($recovered,$d['advance_recovery'],2),$advanceCap,2)>0)throw new HttpException(409,'Advance recovery exceeds the contractual advance allowance.');
  $vat=self::percent($periodAmount,$c['vat_rate']);$net=bcsub(bcsub(bcadd($periodAmount,$vat,2),$ret,2),$d['advance_recovery'],2);$net=bcsub($net,$extra,2);self::positive($net);
  return ['gross_amount'=>$d['gross_amount'],'advance_recovery'=>$d['advance_recovery'],'extra_deductions'=>$extra,'contract_id'=>$c['id'],'previous_amount'=>$prev,'this_amount'=>$periodAmount,'retention_pct'=>$c['retention_pct'],'retention'=>$ret,'vat_rate'=>$c['vat_rate'],'vat'=>$vat,'net_amount'=>$net];
 }
 private static function terms(string $kind,array $d,string $verb,int $id=0,bool $active=true): array
 {
  if($kind==='receipts'){
   $a=A::usable((int)$d['account_id'],self::key($kind,$verb));
   $i=self::find('invoices',(int)$d['client_invoice_id'])??throw new HttpException(404,'Invoice unavailable.');self::project((int)$i['project_id'],$kind,$verb,false);
   $i=self::find('invoices',(int)$i['id'],'view',true);
   if(!in_array($i['status'],['approved','partially_paid'],true))throw new HttpException(409,'Choose an approved unpaid invoice.');
   if($a['currency']!==$i['currency'])throw new HttpException(422,'Receipt and invoice currencies must match.');
   if(($d['method']==='cash' && $a['kind']!=='safe') || ($d['method']!=='cash' && $a['kind']!=='bank'))throw new HttpException(422,'Choose a safe for cash or a bank account for bank and cheque receipts.');
   if($d['date']<$i['date'])throw new HttpException(422,'Receipt cannot precede its invoice.');self::positive($d['amount']);
   if($d['method']==='cheque'){
    $c=Cheque::find((int)$d['cheque_id'])??throw new HttpException(404,'Cheque unavailable.');$c=array_replace($c,DB::one('SELECT * FROM cheques WHERE id=? FOR UPDATE',[$c['id']]));
    $client=Client::find((int)$i['client_id'])??throw new HttpException(403,'Client access required for cheque matching.');
    if($c['direction']!=='received' || $c['status']!=='cleared' || $c['pending_action'] || (int)$c['account_id']!==(int)$a['id'] || (int)$c['project_id']!==(int)$i['project_id'] || $c['currency']!==$i['currency'] || bccomp($c['amount'],$d['amount'],2)!==0 || $c['counterparty']!==$client['name'] || $d['date']<$c['cleared_at'])throw new HttpException(409,'Match the whole cleared received cheque, client, project, account, amount and clearance date.');
   }elseif($d['cheque_id'])throw new HttpException(422,'Cheque reference applies only to cheque collections.');
   if(DB::value('SELECT id FROM receipts WHERE account_id=? AND reference=? AND id<>? LIMIT 1 FOR UPDATE',[$d['account_id'],$d['reference'],$id]))throw new HttpException(409,'Receipt reference is already used for this account.');
   if($d['cheque_id'] && DB::value("SELECT id FROM customer_advances WHERE cheque_id=? AND deleted_at IS NULL AND status<>'reversed' FOR UPDATE",[$d['cheque_id']]))throw new HttpException(409,'Cheque already linked to a customer advance.');
   if($d['cheque_id'] && DB::value("SELECT id FROM receipts WHERE cheque_id=? AND id<>? AND deleted_at IS NULL AND status<>'reversed' LIMIT 1 FOR UPDATE",[$d['cheque_id'],$id]))throw new HttpException(409,'Cheque already has a live collection.');
   return ['currency'=>$i['currency']];
  }
  $p=self::project((int)$d['project_id'],$kind,$verb,$active);$client=(int)($p['sub_client_id']?:$p['client_id']);
  if(!Client::find($client))throw new HttpException(403,'Client outside your scope.');
  $c=self::contract((int)$p['id']);
  $currency=$c['currency'];
  if($d['currency']!==$currency)throw new HttpException(422,'Use the contract currency; currency conversion is not supported.');
  $out=['client_id'=>$client];
  if($kind==='ipcs')return $out+self::ipcTerms($d,$id);
  if($d['progress_billing_id']){
   $ipc=self::find('ipcs',(int)$d['progress_billing_id'])??throw new HttpException(404,'IPC unavailable.');$ipc=self::find('ipcs',(int)$ipc['id'],'view',true);
   if($ipc['status']!=='certified' || (int)$ipc['project_id']!==(int)$p['id'] || $ipc['currency']!==$d['currency'] || $d['date']<$ipc['client_approved_at'])throw new HttpException(409,'Choose a certified IPC from this project and currency, dated before the invoice.');
   if(DB::value('SELECT id FROM client_invoices WHERE progress_billing_id=? AND id<>? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$ipc['id'],$id]))throw new HttpException(409,'Certified IPC already has an invoice.');
   return $out+['subtotal'=>$ipc['this_amount'],'vat_rate'=>$ipc['vat_rate'],'vat'=>$ipc['vat'],'deductions'=>bcadd(bcadd($ipc['retention'],$ipc['advance_recovery'],2),$ipc['extra_deductions'],2),'total'=>$ipc['net_amount']];
  }
  self::positive($d['subtotal']);$vat=self::percent($d['subtotal'],$d['vat_rate']);$total=bcadd($d['subtotal'],$vat,2);self::positive($total);
  return $out+['vat'=>$vat,'deductions'=>'0.00','total'=>$total];
 }
 public static function preview(string $kind,array $in): void {self::tx(function()use($kind,$in){if(!can(self::key($kind,'import')) || !can(self::key($kind,'create')))throw new HttpException(403,'Import and creation access required.');$d=self::input($kind,$in);self::terms($kind,$d,'import');self::terms($kind,$d,'create');});}
 public static function save(string $kind,array $in,?int $id=null,string $reason=''): int
 {
  return self::tx(function()use($kind,$in,$id,$reason){
   if(!$id && !can(self::key($kind,'create')))throw new HttpException(403,'Creation access required.');$d=self::input($kind,$in);$old=$id?self::locked($kind,$id,'edit'):null;
   if($old){if($old['status']!=='draft')throw new HttpException(409,'Reviewed document terms are locked.');A::reason($reason);foreach($kind==='receipts'?['client_invoice_id','account_id','method','cheque_id']:($kind==='ipcs'?['project_id','currency']:['project_id','progress_billing_id','currency']) as $k)if((string)$old[$k]!==(string)$d[$k])throw new HttpException(409,'Source identities cannot change.');}
   $d=array_replace($d,self::terms($kind,$d,$id?'edit':'create',$id??0));
   if(!$id){$d['number']=Numbering::next(self::ENTITIES[$kind],$kind==='ipcs'?['project'=>(string)DB::value('SELECT code FROM projects WHERE id=?',[$d['project_id']])]:[]);$d['created_by']=Auth::id();$id=DB::insert(self::TABLES[$kind],$d);Audit::created(self::ENTITIES[$kind],$id,$d);}
   else self::state($kind,$old,$d,$reason);if($kind==='ipcs'){ $c=self::contract((int)$d['project_id']);$last=DB::value("SELECT id FROM progress_billings WHERE project_id=? AND id<>? AND status='certified' AND deleted_at IS NULL ORDER BY gross_amount DESC,id DESC LIMIT 1",[$d['project_id'],$id]);$lines=$d['billing_mode']==='boq'?PricedBillingRepository::calculate($c,json_decode($d['progress_payload']?:'[]',true),$last?(int)$last:null)[0]:[];PricedBillingRepository::write($id,$lines,PricedBillingRepository::calculateDeductions($c,$d['this_amount'],$id));}self::reindex($kind,$id);return $id;
  });
 }
 private static function state(string $kind,array $old,array $d,string $reason=''): void {DB::update(self::TABLES[$kind],$d+['updated_by'=>Auth::id()],'id=?',[$old['id']]);Audit::updated(self::ENTITIES[$kind],(int)$old['id'],$old,$d,$reason);self::reindex($kind,(int)$old['id']);}
 private static function evidence(string $kind,int $id): int {$max=(int)DB::value('SELECT MAX(id) FROM attachments WHERE entity_type=? AND entity_id=? AND deleted_at IS NULL',[self::ENTITIES[$kind],$id]);if(!$max)throw new HttpException(422,'Attach supporting scanned evidence first.');return $max;}
 private static function unchanged(string $kind,array $r,string $verb): void
 {
  $in=array_intersect_key($r,self::fields($kind));if($kind==='ipcs')$in['progress_payload']=$r['progress_payload'];$new=self::terms($kind,$in,$verb,(int)$r['id'],$kind!=='receipts');
  foreach($new as $k=>$v)if((string)$r[$k]!==(string)$v)throw new HttpException(409,'Source terms changed. Withdraw and save the draft again before approval.');
 }
 private static function invoiceCap(array $r): void
 {
  $contract=self::contract((int)$r['project_id']);$used='0.00';
  foreach(DB::all("SELECT * FROM client_invoices WHERE project_id=? AND id<>? AND deleted_at IS NULL AND status IN('pending','approved','partially_paid','paid') FOR UPDATE",[$r['project_id'],$r['id']]) as $i)$used=bcadd($used,bcadd($i['subtotal'],$i['vat'],2),2);
  if(bccomp(bcadd($used,bcadd($r['subtotal'],$r['vat'],2),2),$contract['value'],2)>0)throw new HttpException(409,'Invoices exceed the effective signed contract value.');
  // Do not mix standalone billing and cumulative IPC billing for the same contract.
  if(DB::value("SELECT id FROM client_invoices WHERE project_id=? AND id<>? AND deleted_at IS NULL AND status IN('pending','approved','partially_paid','paid') AND ".($r['progress_billing_id']?'progress_billing_id IS NULL':'progress_billing_id IS NOT NULL').' LIMIT 1 FOR UPDATE',[$r['project_id'],$r['id']]))throw new HttpException(409,'Keep this project on one billing basis: standalone invoices or certified IPC invoices.');
 }
 private static function receiptCap(array $r): void
 {
  $i=self::find('invoices',(int)$r['client_invoice_id'],'view',true)??throw new HttpException(404,'Invoice unavailable.');$used='0.00';
  foreach(DB::all("SELECT amount FROM receipts WHERE client_invoice_id=? AND id<>? AND deleted_at IS NULL AND status IN('pending','posted') FOR UPDATE",[$i['id'],$r['id']]) as $s)$used=bcadd($used,$s['amount'],2);
  foreach(DB::all("SELECT amount FROM customer_advance_applications WHERE client_invoice_id=? AND kind='payment' AND status IN('pending','posted') FOR UPDATE",[$i['id']]) as $x)$used=bcadd($used,$x['amount'],2);
  if(bccomp(bcadd($used,$r['amount'],2),$i['total'],2)>0)throw new HttpException(409,'Collection exceeds the invoice remainder, including pending receipts.');
 }
 private static function checks(string $kind,array $r,string $verb='submit'): void
 {
  self::unchanged($kind,$r,$verb);
  if($kind==='ipcs'){
   if($r['period_to']>date('Y-m-d'))throw new HttpException(422,'Wait until the IPC period ends before requesting approval.');
   if(DB::value("SELECT id FROM progress_billings WHERE project_id=? AND id<>? AND deleted_at IS NULL AND status IN('pending','ready','submitted') LIMIT 1 FOR UPDATE",[$r['project_id'],$r['id']]))throw new HttpException(409,'Complete or reject the current IPC before submitting another.');
  }elseif($kind==='invoices')self::invoiceCap($r);else self::receiptCap($r);
 }
 public static function submit(string $kind,int $id): int
 {
  return self::tx(function()use($kind,$id){$r=self::locked($kind,$id,'submit');if($r['status']!=='draft')throw new HttpException(409,'Only drafts can request approval.');$evidence=self::evidence($kind,$id);self::checks($kind,$r);
   $ap=Approval::request(self::ENTITIES[$kind],self::ENTITIES[$kind],$id,self::TITLES[$kind].' · '.$r['number'],['amount'=>$r[$kind==='ipcs'?'net_amount':($kind==='invoices'?'total':'amount')],'url'=>route('receivables.'.$kind.'.show',['id'=>$id]),'payload'=>['document'=>$r['number'],'currency'=>$r['currency']]]);
   self::state($kind,$r,['status'=>'pending','approval_id'=>$ap]+($kind==='invoices'?[]:['reviewed_attachment_id'=>$evidence]));return $ap;});
 }
 public static function decide(string $kind,array $ap,bool $approved,bool $reverse=false): void
 {
  self::tx(function()use($kind,$ap,$approved,$reverse){$r=self::locked($kind,(int)$ap['entity_id'],$approved?'approve':'view');if((int)$r['approval_id']!==(int)$ap['id'] || ($reverse?$r['pending_action']!=='reverse':$r['status']!=='pending'))throw new HttpException(409,'Approval no longer matches the current document.');
   if($approved){self::evidence($kind,(int)$r['id']);if(!$reverse)self::checks($kind,$r,'approve');
    if($kind==='receipts' && $r['method']!=='cheque'){$a=A::usable((int)$r['account_id'],self::key($kind,'approve'));A::append($a,['date'=>$reverse?date('Y-m-d'):$r['date'],'direction'=>$reverse?'debit':'credit','amount'=>$r['amount'],'source_type'=>$reverse?'receipt_reversal':'client_receipt','source_id'=>$r['id'],'description'=>$r['number'].' · '.($reverse?$r['action_reason']:$r['description'])]);}
   }
   $status=$reverse?($approved?'reversed':'posted'):($approved?match($kind){'ipcs'=>'ready','invoices'=>'approved','receipts'=>'posted'}:'draft');
   $d=['status'=>$status]+($kind==='receipts'?['pending_action'=>null,'action_reason'=>null]:[]);
   if($approved && $kind!=='ipcs')$d[$reverse?'reversed_at':($kind==='receipts'?'posted_at':'approved_at')]=date('Y-m-d H:i:s');
   if($approved && $kind==='invoices')\App\Modules\ClientAdvances\AdvanceRepository::recoverInvoice($r);
   self::state($kind,$r,$d);if($approved && $kind==='receipts')self::reconcile((int)$r['client_invoice_id']);
  });
 }
 public static function reconcile(int $id): void
 {
  $r=self::find('invoices',$id,'view',true)??throw new HttpException(404,'Invoice unavailable.');$amount='0.00';foreach(DB::all("SELECT amount FROM receipts WHERE client_invoice_id=? AND status='posted' AND deleted_at IS NULL FOR UPDATE",[$id]) as $s)$amount=bcadd($amount,$s['amount'],2);
  foreach(DB::all("SELECT amount FROM customer_advance_applications WHERE client_invoice_id=? AND kind='payment' AND status='posted' FOR UPDATE",[$id]) as $x)$amount=bcadd($amount,$x['amount'],2);
  if(bccomp($amount,$r['total'],2)>0)throw new HttpException(409,'Posted receipts exceed invoice total.');
  self::state('invoices',$r,['collected_amount'=>$amount,'status'=>bccomp($amount,$r['total'],2)===0?'paid':(bccomp($amount,'0',2)>0?'partially_paid':'approved')],'Reconcile posted client collections');
 }
 public static function send(int $id): void
 {
  self::tx(function()use($id){$r=self::locked('ipcs',$id,'send');if($r['status']!=='ready')throw new HttpException(409,'IPC must have internal approval.');$ev=self::evidence('ipcs',$id);if($ev<=(int)$r['reviewed_attachment_id'])throw new HttpException(422,'Attach new submission evidence.');self::state('ipcs',$r,['status'=>'submitted','submitted_at'=>date('Y-m-d H:i:s'),'reviewed_attachment_id'=>$ev],'Record actual client submission');});
 }
 public static function clientDecision(int $id,string $decision,string $date,string $reason): void
 {
  A::reason($reason);if(!in_array($decision,['certified','rejected'],true))throw new HttpException(422,'Choose a client decision.');[$d,$e]=Validator::make(['date'=>$date],['date'=>'required|date']);if($e || $date>date('Y-m-d'))throw new HttpException(422,'Enter a valid past or current decision date.');
  self::tx(function()use($id,$decision,$date,$reason){$r=self::locked('ipcs',$id,'certify');if($r['status']!=='submitted' || $date<substr($r['submitted_at'],0,10))throw new HttpException(409,'Decision must follow actual submission.');$ev=self::evidence('ipcs',$id);if($ev<=(int)$r['reviewed_attachment_id'])throw new HttpException(422,'Attach new client decision evidence.');
   self::state('ipcs',$r,['status'=>$decision,'decision_at'=>$date,'client_approved_at'=>$decision==='certified'?$date:null,'decision_reason'=>$reason,'reviewed_attachment_id'=>$ev],$reason);});
 }
 public static function reverse(int $id,string $reason): int
 {
  A::reason($reason);return self::tx(function()use($id,$reason){$r=self::locked('receipts',$id,'reverse');if($r['status']!=='posted' || $r['pending_action'])throw new HttpException(409,'Only posted collections can reverse.');$ev=self::evidence('receipts',$id);if($ev<=(int)$r['reviewed_attachment_id'])throw new HttpException(422,'Attach new refund or correction evidence.');
   $ap=Approval::request('receipt_reversal','receipt',$id,'Collection reversal · '.$r['number'],['amount'=>$r['amount'],'url'=>route('receivables.receipts.show',['id'=>$id]),'reason'=>$reason]);self::state('receipts',$r,['pending_action'=>'reverse','action_reason'=>$reason,'approval_id'=>$ap,'reviewed_attachment_id'=>$ev],$reason);return $ap;});
 }
 public static function editable(string $kind,int $id): bool {$r=self::find($kind,$id,'edit');return $r && $r['status']==='draft';}
 public static function canDocuments(string $kind,int $id): bool {$r=self::find($kind,$id,'edit');return $r && !($r['pending_action']??null) && in_array($r['status'],$kind==='ipcs'?['draft','ready','submitted']:($kind==='receipts'?['draft','posted']:['draft']),true);}
 public static function lockDocuments(string $kind,int $id): void {$r=self::locked($kind,$id,'edit');if(($r['pending_action']??null) || !in_array($r['status'],$kind==='ipcs'?['draft','ready','submitted']:($kind==='receipts'?['draft','posted']:['draft']),true))throw new HttpException(409,'Document papers are locked.');}
 public static function delete(string $kind,int $id,string $reason): void {A::reason($reason);self::tx(function()use($kind,$id,$reason){$r=self::locked($kind,$id,'delete');if($r['status']!=='draft' || $r['approval_id'])throw new HttpException(409,'Reviewed records remain in history.');self::state($kind,$r,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted(self::ENTITIES[$kind],$id,$r,$reason);Search::remove(self::ENTITIES[$kind],$id);});}
 public static function accountLinked(int $id): bool {return (bool)DB::value('SELECT id FROM receipts WHERE account_id=? LIMIT 1',[$id]);}
 public static function chequeGuard(int $id): void {if(DB::value("SELECT id FROM customer_advances WHERE cheque_id=? AND deleted_at IS NULL AND status IN('pending','posted') FOR UPDATE",[$id]))throw new HttpException(409,'Reverse customer advance accounting before bouncing this cheque.');if(DB::value("SELECT id FROM receipts WHERE cheque_id=? AND status IN('pending','posted') AND deleted_at IS NULL LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Reverse linked collection accounting before bouncing this cheque.');}
 public static function hasInvoice(int $ipc): bool {return (bool)DB::value('SELECT id FROM client_invoices WHERE progress_billing_id=? AND deleted_at IS NULL LIMIT 1',[$ipc]);}
 public static function related(string $kind,array $r): array
 {
  if($kind==='ipcs'){[$q,$p]=self::scope('invoices');return DB::all('SELECT r.id,r.number,r.status,r.total AS amount FROM '.self::from('invoices')." WHERE r.progress_billing_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.id",[$r['id'],...$p]);}
  if($kind==='invoices'){[$q,$p]=self::scope('receipts');return DB::all('SELECT r.id,r.number,r.status,r.amount FROM '.self::from('receipts')." WHERE r.client_invoice_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.id",[$r['id'],...$p]);}return [];
 }
 public static function references(string $kind,array $r): array
 {
  $out=[];$p=P::find((int)$r['project_id']);$out['project_id']=$p?['label'=>$p['code'].' · '.$p['name'],'url'=>route('projects.show',['id'=>$p['id']])]:['label'=>t('Restricted project'),'url'=>null];
  $c=Client::find((int)$r['client_id']);$out['client_id']=$c?['label'=>$c['code'].' · '.$c['name'],'url'=>route('clients.show',['id'=>$c['id']])]:['label'=>t('Restricted client'),'url'=>null];
  foreach(['progress_billing_id'=>'ipcs','client_invoice_id'=>'invoices'] as $key=>$target)if(!empty($r[$key])){$v=self::find($target,(int)$r[$key]);$out[$key]=$v?['label'=>$v['number'],'url'=>route('receivables.'.$target.'.show',['id'=>$v['id']])]:['label'=>t('Restricted document'),'url'=>null];}
  if(!empty($r['cheque_id'])){$v=Cheque::find((int)$r['cheque_id']);$out['cheque_id']=$v?['label'=>$v['serial_no'],'url'=>route('cheques.show',['id'=>$v['id']])]:['label'=>t('Restricted cheque'),'url'=>null];}return $out;
 }
 private static function searchRow(string $kind,array $r): array {return [(int)$r['id'],$r['number'],$r['description'],t(self::STATUSES[$r['status']]),route('receivables.'.$kind.'.show',['id'=>$r['id']]),self::key($kind)];}
 public static function reindex(string $kind,int $id): void {$r=DB::one('SELECT * FROM '.self::TABLES[$kind].' WHERE id=?',[$id]);if($r && !$r['deleted_at'])Search::index(self::ENTITIES[$kind],...self::searchRow($kind,$r));}
 public static function searchRows(string $kind): array {return array_map(fn($r)=>self::searchRow($kind,$r),DB::all('SELECT * FROM '.self::TABLES[$kind].' WHERE deleted_at IS NULL'));}
 public static function searchVisibility(string $kind): array {[$q,$p]=self::scope($kind);return ['entity_id IN(SELECT r.id FROM '.self::from($kind)." WHERE r.deleted_at IS NULL AND ($q))",$p];}
 public static function approvalSql(string $kind): string {[$q,$p]=self::searchVisibility($kind);foreach($p as $v)$q=preg_replace('/\?/',(string)(int)$v,$q,1);return 'a.'.$q;}
 public static function deadlineRows(string $kind): array
 {
  [$q,$p]=self::scope($kind);$date=$kind==='ipcs'?'submission_due_at':'due_date';$states=$kind==='ipcs'?"'draft','pending','ready'":"'approved','partially_paid'";
  return array_map(fn($r)=>['key'=>self::ENTITIES[$kind].':'.$r['id'],'title'=>t($kind==='ipcs'?'IPC submission due':'Client collection due').': '.$r['number'],'date'=>$r[$date],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('receivables.'.$kind.'.show',['id'=>$r['id']])],DB::all('SELECT r.* FROM '.self::from($kind)." WHERE r.deleted_at IS NULL AND r.status IN($states) AND r.$date<=? AND ($q)",[date('Y-m-d',strtotime('+14 days')),...$p]));
 }
 public static function alarmItems(string $kind): array
 {
  $out=[];$date=$kind==='ipcs'?'submission_due_at':'due_date';$states=$kind==='ipcs'?"'draft','pending','ready'":"'approved','partially_paid'";
  $days=array_values(array_filter((array)setting('alarms.reminder_days.'.($kind==='ipcs'?'ipc_submission':'client_invoice_due'),[7,3,1,0]),fn($d)=>ctype_digit((string)$d) && (int)$d<=365));
  if(!$days)return [];
  foreach(DB::all('SELECT r.*,p.project_manager_id,p.operation_manager_id,p.created_by AS project_creator FROM '.self::from($kind)." WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND r.status IN($states)") as $r){
   $left=(int)(new \DateTimeImmutable(date('Y-m-d')))->diff(new \DateTimeImmutable($r[$date]))->format('%r%a');$eligible=array_filter($days,fn($d)=>(int)$d>=$left);if($left>=0 && !$eligible)continue;$window=$left<0?'overdue':min($eligible);$to=[];
   foreach(Notify::usersWithPermission(self::key($kind)) as $uid)if(self::recipient($kind,$r,$uid))$to[]=$uid;
   if($to)$out[]=['key'=>$r['id'].':'.$r[$date].':'.$window.':'.implode(',',$to),'title'=>t($kind==='ipcs'?'IPC submission due':'Client invoice due').': '.$r['number'],'body'=>t('Due date').': '.$r[$date],'severity'=>$left<=0?'critical':'warning','entity_type'=>self::ENTITIES[$kind],'entity_id'=>(int)$r['id'],'url'=>route('receivables.'.$kind.'.show',['id'=>$r['id']]),'recipients'=>$to];
  }return $out;
 }
 private static function recipient(string $kind,array $r,int $uid): bool
 {
  foreach([self::key($kind),'finance.receivables.view_values'] as $key){$p=DB::one("SELECT ro.is_super,ro.slug,rp.scope AS role_scope,up.effect,up.scope AS override_scope FROM users u JOIN roles ro ON ro.id=u.role_id LEFT JOIN permissions p ON p.`key`=? AND p.is_active=1 LEFT JOIN role_permissions rp ON rp.role_id=u.role_id AND rp.permission_id=p.id LEFT JOIN user_permissions up ON up.permission_id=p.id AND up.user_id=u.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL",[$key,$uid]);
   if(!$p)return false;if($p['is_super'])continue;if(!in_array($p['slug'],['ceo','finance_manager','accountant','commercial_director'],true) && $uid!==(int)$r['project_manager_id'])return false;if($p['effect']==='deny')return false;$scope=$p['effect']==='grant'?($p['override_scope']?:($p['role_scope']??'all')):$p['role_scope'];if(!$scope)return false;
   if($scope==='assigned' && !in_array($uid,[(int)$r['project_creator'],(int)$r['project_manager_id'],(int)$r['operation_manager_id']],true) && !DB::value('SELECT id FROM project_members WHERE project_id=? AND user_id=? AND deleted_at IS NULL',[$r['project_id'],$uid]))return false;
   if(in_array($scope,['own','department'],true) && $uid!==(int)$r['project_creator'])return false;
  }return true;
 }
}
