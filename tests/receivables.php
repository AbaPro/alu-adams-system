<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/receivables.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Menu, Router, Storage};
use App\Modules\Clients\ClientRepository;
function check(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
    echo "ok   $message\n";
}
function rejects(callable $fn, int $status, string $message): void
{
    try { $fn(); } catch (HttpException $e) { check($e->status === $status, $message); return; }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function http(string $path, string $sid, ?array $data = null, bool $multipart = false): array
{
    $curl = curl_init('http://127.0.0.1' . $path);
    $headers = [];
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_COOKIE => 'aluadams_sid=' . $sid, CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headers) {
            if (str_contains($line, ':')) { [$key, $value] = explode(':', $line, 2); $headers[strtolower(trim($key))] = trim($value); }
            return strlen($line);
        }]);
    if ($data !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data)); }
    $body = curl_exec($curl);
    if ($body === false) { throw new RuntimeException(curl_error($curl)); }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    return [$status, $body, $headers];
}
function sessionFor(int $id): array
{
    session_id('receivables-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $id, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $pair = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $pair;
}

function labelledControls(string $html, string $source): int
{
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($doc);
    $count = 0;
    foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea') as $control) {
        $names = [];
        $id = $control->getAttribute('id');
        if ($id !== '') {
            foreach ($xpath->query('//label[@for="' . $id . '"]') as $label) { $names[] = $label->textContent; }
        }
        foreach ($xpath->query('ancestor::label', $control) as $label) { $names[] = $label->textContent; }
        $names[] = $control->getAttribute('aria-label');
        foreach (preg_split('/\s+/', $control->getAttribute('aria-labelledby')) as $ref) {
            if ($ref !== '') { foreach ($xpath->query('//*[@id="' . $ref . '"]') as $label) { $names[] = $label->textContent; } }
        }
        $meaningful = array_filter($names, fn ($name) => preg_match('/[\p{L}\p{N}]/u', $name));
        if (!$meaningful) { throw new RuntimeException("Unlabelled control in $source: " . ($control->getAttribute('name') ?: $id)); }
        $count++;
    }
    return $count;
}

use App\Core\{Auth,Permission,Approval,Attachments,Importer,ListQuery,Audit,Alarms,Search,Settings};
use App\Modules\Receivables\ReceivableRepository as R;
use App\Modules\Finance\{AccountRepository as A,AdjustmentRepository as Adj};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Cheques\ChequeRepository as Cheque;
Router::load();
$act=function(int $uid){$_SESSION=['user_id'=>$uid];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--submit'){
 $act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM receipts');usleep(150000);
 try{R::submit($argv[3],(int)$argv[4]);DB::pdo()->commit();echo 'pending';}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;
}
$stamp=bin2hex(random_bytes(5));$reason='Fictional client billing fixture supported by verified signed papers';$users=$roles=$sessions=$accounts=$projects=$contracts=[];$admin=0;$oldCurrency=setting('finance.currency','EGP');
try{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 $full=array_fill_keys(array_column(DB::all("SELECT `key` FROM permissions WHERE `key` LIKE 'finance.%' OR `key` IN('projects.view','contracts.view','clients.view','approvals.view_all')"),'key'),'all');
 foreach(['approver'=>$full,'reader'=>['finance.ipcs.view'=>'all','finance.invoices.view'=>'all','finance.receipts.view'=>'all','approvals.view_all'=>'all','system.audit.view'=>'all'],'scoped'=>['finance.invoices.view'=>'assigned','finance.ipcs.view'=>'assigned','finance.receivables.view_values'=>'assigned','finance.invoices.export'=>'own','projects.view'=>'assigned'],'importer'=>['finance.invoices.view'=>'all','finance.invoices.create'=>'all','finance.invoices.import'=>'own','finance.receivables.view_values'=>'all','contracts.view'=>'all','projects.view'=>'all','clients.view'=>'all']] as $kind=>$grants){
  $role=DB::insert('roles',['name'=>'Receivable fixture '.$kind,'slug'=>'receivable-'.$kind.'-'.$stamp]);$roles[]=$role;
  foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);
  $uid=DB::insert('users',['name'=>'Fictional receivable '.$kind,'username'=>'receivable-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$uid;[$ss,$tt]=sessionFor($uid);$sessions[]=$ss;$actors[$kind]=[$ss,$tt,$uid];
 }
 $act($admin);$paper=function(string $kind,int $id){return DB::insert('attachments',['entity_type'=>R::ENTITIES[$kind]??$kind,'entity_id'=>$id,'disk'=>'local','path'=>'receivable-fixture.pdf','original_name'=>'Fictional signed billing evidence.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('c',64),'uploaded_by'=>Auth::id()]);};
 $approve=function(int $id)use($act,$actors,$admin){$act($actors['approver'][2]);Approval::decide($id,'approve');$act($admin);};
 $demo=DB::one('SELECT * FROM projects WHERE deleted_at IS NULL LIMIT 1');
 foreach(['ipc','standalone','race','other'] as $k){$pd=array_intersect_key($demo,P::fields());$pd['code']='REC-'.$k.'-'.$stamp;$pd['name']='Fictional receivable project '.$stamp;$pd['status']='active';$pd['project_manager_id']=$actors['scoped'][2];$projects[$k]=P::save($pd);$contracts[$k]=DB::insert('contracts',['number'=>'REC-'.$k.'-'.$stamp,'project_id'=>$projects[$k],'client_id'=>$pd['client_id'],'sub_client_id'=>$pd['sub_client_id'],'value'=>'114.00','vat_rate'=>'14','advance_payment_pct'=>'20','retention_pct'=>'5','start_date'=>date('Y-m-d',strtotime('-90 days')),'end_date'=>date('Y-m-d',strtotime('+90 days')),'scope'=>$reason,'status'=>'signed','signed_date'=>date('Y-m-d',strtotime('-60 days')),'created_by'=>$admin]);}
 $base=['kind'=>'safe','name'=>'Fictional collection safe '.$stamp,'bank_id'=>'','account_no'=>'','iban'=>'','location'=>'Training','custodian_user_id'=>$actors['scoped'][2],'currency'=>'EGP','min_balance'=>'0','is_active'=>1,'notes'=>$reason];
 foreach(['main','other'] as $k){$accounts[$k]=A::save($base+['code'=>'REC-'.$k.'-'.$stamp]);$o=Adj::save(['account_id'=>$accounts[$k],'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>'100','reason'=>$reason]);$paper('account_adjustment',$o);$approve(Adj::submit($o));}
 $ipc=['project_id'=>$projects['ipc'],'currency'=>'EGP','period_from'=>date('Y-m-d',strtotime('-30 days')),'period_to'=>date('Y-m-d',strtotime('-20 days')),'submission_due_at'=>date('Y-m-d',strtotime('-10 days')),'gross_amount'=>'40','advance_recovery'=>'4','description'=>$reason];
 rejects(fn()=>R::save('ipcs',$ipc+['status'=>'certified']),422,'IPC rejects workflow injection');rejects(fn()=>R::save('ipcs',array_replace($ipc,['gross_amount'=>'0'])),422,'IPC rejects zero work');rejects(fn()=>R::save('ipcs',array_replace($ipc,['gross_amount'=>'1.001'])),422,'IPC rejects excess precision');rejects(fn()=>R::save('ipcs',array_replace($ipc,['gross_amount'=>'101'])),409,'IPC cannot exceed gross contract value');rejects(fn()=>R::save('ipcs',array_replace($ipc,['advance_recovery'=>'21'])),409,'Recovery cannot exceed contractual advance allowance');
 $future=R::save('ipcs',array_replace($ipc,['project_id'=>$projects['other'],'period_from'=>date('Y-m-d',strtotime('+1 day')),'period_to'=>date('Y-m-d',strtotime('+3 days')),'submission_due_at'=>date('Y-m-d',strtotime('+4 days'))]));$paper('ipcs',$future);rejects(fn()=>R::submit('ipcs',$future),422,'Future IPC schedule remains draft until work period ends');
 $id=R::save('ipcs',$ipc);$r=R::find('ipcs',$id);check($r['this_amount']==='40.00' && $r['retention']==='2.00' && $r['vat']==='5.60' && $r['net_amount']==='39.60','IPC computes exact period VAT, retention and recovery');rejects(fn()=>R::submit('ipcs',$id),422,'IPC requires scanned evidence');$scan=$paper('ipcs',$id);$ap=R::submit('ipcs',$id);rejects(fn()=>Approval::decide($ap,'approve'),403,'IPC requester cannot self approve');rejects(fn()=>R::save('ipcs',$ipc,$id,$reason),409,'Pending IPC terms lock');rejects(fn()=>R::lockDocuments('ipcs',$id),409,'Pending IPC papers lock');$approve($ap);rejects(fn()=>R::send($id),422,'Submission requires new delivery evidence');$paper('ipcs',$id);R::send($id);check(R::find('ipcs',$id)['submitted_at']!==null,'IPC records actual submission time');rejects(fn()=>R::clientDecision($id,'certified',date('Y-m-d'),$reason),422,'Client decision requires fresh evidence');$paper('ipcs',$id);R::clientDecision($id,'certified',date('Y-m-d'),$reason);check(R::find('ipcs',$id)['status']==='certified' && !Attachments::canManage('progress_billing',$id),'Certified IPC and original papers are immutable');
 $second=R::save('ipcs',array_replace($ipc,['period_from'=>date('Y-m-d',strtotime('-19 days')),'period_to'=>date('Y-m-d',strtotime('-15 days')),'gross_amount'=>'60','advance_recovery'=>'2']));check(R::find('ipcs',$second)['previous_amount']==='40.00' && R::find('ipcs',$second)['this_amount']==='20.00','Next IPC deducts previously certified cumulative work');rejects(fn()=>R::save('ipcs',$ipc),409,'Certified periods cannot overlap');
 $inv=['project_id'=>$projects['ipc'],'progress_billing_id'=>$id,'date'=>date('Y-m-d'),'due_date'=>date('Y-m-d'),'currency'=>'EGP','subtotal'=>'1','vat_rate'=>'0','description'=>$reason];$invoice=R::save('invoices',$inv);$i=R::find('invoices',$invoice);check($i['subtotal']==='40.00' && $i['deductions']==='6.00' && $i['total']==='39.60','Certified IPC invoice copies fixed amount and deductions');rejects(fn()=>R::save('invoices',$inv),409,'One live invoice per certified IPC');$paper('invoices',$invoice);$approve(R::submit('invoices',$invoice));check(A::find($accounts['main'])['balance']==='100.00','IPC and invoice approval move no cash');
 Settings::set('finance.currency','USD',$reason);rejects(fn()=>R::save('invoices',array_replace($inv,['progress_billing_id'=>'','currency'=>'USD'])),422,'Later default currency does not change signed contract billing currency');check(DB::value('SELECT currency FROM contracts WHERE id=?',[$contracts['ipc']])==='EGP','Contract currency snapshot stays fixed');Settings::set('finance.currency',$oldCurrency,$reason);
 $stand=array_replace($inv,['project_id'=>$projects['standalone'],'progress_billing_id'=>'','subtotal'=>'10','vat_rate'=>'0']);$si=R::save('invoices',$stand);$paper('invoices',$si);$approve(R::submit('invoices',$si));
 $mix=R::save('invoices',array_replace($stand,['project_id'=>$projects['ipc']]));$paper('invoices',$mix);rejects(fn()=>R::submit('invoices',$mix),409,'Standalone invoices cannot duplicate IPC billing basis');
 $receipt=['client_invoice_id'=>$si,'account_id'=>$accounts['main'],'method'=>'cash','cheque_id'=>'','date'=>date('Y-m-d'),'reference'=>'Fictional receipt '.$stamp,'amount'=>'4','description'=>$reason];
 rejects(fn()=>R::save('receipts',$receipt+['currency'=>'USD']),422,'Invoice determines receipt currency');$rec=R::save('receipts',$receipt);rejects(fn()=>R::submit('receipts',$rec),422,'Collection requires evidence');$paper('receipts',$rec);$ra=R::submit('receipts',$rec);check(A::find($accounts['main'])['balance']==='100.00','Pending receipt moves no cash');rejects(fn()=>Approval::decide($ra,'approve'),403,'Collection requester cannot approve');$approve($ra);check(A::find($accounts['main'])['balance']==='104.00' && R::find('invoices',$si)['collected_amount']==='4.00' && R::find('invoices',$si)['status']==='partially_paid','Cash collection credits once and tracks partial invoice');rejects(fn()=>Approval::decide($ra,'approve'),400,'Collection approval cannot replay');check(!Attachments::canDelete('receipt',$rec),'Posted collection retains original evidence');
 rejects(fn()=>R::save('receipts',$receipt),409,'Receipt reference prevents duplicate account credits');$rest=R::save('receipts',array_replace($receipt,['reference'=>'Remainder '.$stamp,'amount'=>'6']));$paper('receipts',$rest);$restAp=R::submit('receipts',$rest);$over=R::save('receipts',array_replace($receipt,['reference'=>'Over '.$stamp,'amount'=>'1']));$paper('receipts',$over);rejects(fn()=>R::submit('receipts',$over),409,'Pending receipt reserves invoice remainder');Approval::cancel($restAp,$reason);$one=R::submit('receipts',$over);Approval::cancel($one,$reason);$approve(R::submit('receipts',$rest));check(R::find('invoices',$si)['status']==='paid' && A::find($accounts['main'])['balance']==='110.00','Final cash receipt closes invoice exactly');rejects(fn()=>R::reverse($rec,$reason),422,'Collection reversal needs fresh evidence');$paper('receipts',$rec);$approve(R::reverse($rec,$reason));check(A::find($accounts['main'])['balance']==='106.00' && R::find('invoices',$si)['collected_amount']==='6.00','Approved refund debits once and reopens invoice');rejects(fn()=>R::reverse($rec,$reason),409,'Collection reversal cannot replay');
 // Approvals repeat current contract caps and roll back the approval as well.
 $cap=R::save('invoices',array_replace($stand,['subtotal'=>'100']));$paper('invoices',$cap);$capAp=R::submit('invoices',$cap);DB::update('contracts',['value'=>'50'],'id=?',[$contracts['standalone']]);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($capAp,'approve'),409,'Final invoice approval repeats current contract cap');$act($admin);check(R::find('invoices',$cap)['status']==='pending' && DB::value('SELECT status FROM approvals WHERE id=?',[$capAp])==='pending','Failed cap leaves invoice and approval pending');DB::update('contracts',['value'=>'114'],'id=?',[$contracts['standalone']]);Approval::cancel($capAp,$reason);
 // Competing invoice and collection submissions establish old repeatable-read snapshots.
 $race=function(array $commands){$ps=[];foreach($commands as $cmd){$pipes=[];$proc=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$ps[]=[$proc,$pipes];}$out=[];foreach($ps as [$proc,$pipes]){$out[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($proc)===0,'Concurrency worker clean '.$err);}sort($out);return $out;};
 $both=[];foreach([1,2] as $n){$ii=R::save('invoices',array_replace($stand,['project_id'=>$projects['race'],'subtotal'=>'60']));$paper('invoices',$ii);$both[]=$ii;}$results=$race(array_map(fn($ii)=>[PHP_BINARY,__FILE__,'--submit',(string)$admin,'invoices',(string)$ii],$both));check($results===['409','pending'],'Competing invoices cannot exceed current contract cap');
 $ri=R::save('invoices',array_replace($stand,['project_id'=>$projects['other']]));$paper('invoices',$ri);$approve(R::submit('invoices',$ri));$both=[];foreach(['main','other'] as $k){$rr=R::save('receipts',array_replace($receipt,['client_invoice_id'=>$ri,'account_id'=>$accounts[$k],'reference'=>'Race '.$k.' '.$stamp,'amount'=>'6']));$paper('receipts',$rr);$both[]=$rr;}$results=$race(array_map(fn($rr)=>[PHP_BINARY,__FILE__,'--submit',(string)$admin,'receipts',(string)$rr],$both));check($results===['409','pending'],'Cross-account collections cannot reserve the same remainder');
 // Current balance corruption must roll back collection and approval, not partially credit.
 $bad=R::save('receipts',array_replace($receipt,['client_invoice_id'=>$invoice,'reference'=>'Integrity '.$stamp,'amount'=>'1']));$paper('receipts',$bad);$badAp=R::submit('receipts',$bad);$balance=A::find($accounts['main'])['balance'];DB::update('finance_accounts',['balance'=>bcadd($balance,'1',2)],'id=?',[$accounts['main']]);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($badAp,'approve'),409,'Collection checks current ledger integrity');$act($admin);check(R::find('receipts',$bad)['status']==='pending' && R::find('invoices',$invoice)['collected_amount']==='0.00','Integrity failure rolls back cash and invoice changes');DB::update('finance_accounts',['balance'=>$balance],'id=?',[$accounts['main']]);Approval::cancel($badAp,$reason);

 // Bank collections and cleared received cheques use different posting boundaries.
 $bankId=(int)DB::value('SELECT id FROM banks WHERE is_active=1 AND deleted_at IS NULL LIMIT 1');
 $accounts['bank']=A::save(array_replace($base,['code'=>'REC-bank-'.$stamp,'kind'=>'bank','bank_id'=>$bankId,'account_no'=>'REC-'.$stamp,'location'=>'']));
 $o=Adj::save(['account_id'=>$accounts['bank'],'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>'100','reason'=>$reason]);$paper('account_adjustment',$o);$approve(Adj::submit($o));
 $bankReceipt=R::save('receipts',array_replace($receipt,['client_invoice_id'=>$invoice,'account_id'=>$accounts['bank'],'method'=>'bank','reference'=>'Bank receipt '.$stamp,'amount'=>'5']));$paper('receipts',$bankReceipt);$approve(R::submit('receipts',$bankReceipt));check(A::find($accounts['bank'])['balance']==='105.00','Approved bank receipt credits one bank movement');
 rejects(fn()=>R::save('receipts',array_replace($receipt,['account_id'=>$accounts['bank'],'reference'=>'Wrong method '.$stamp])),422,'Cash receipt cannot use a bank account');
 $i=R::find('invoices',$invoice);$client=ClientRepository::find((int)$i['client_id']);
 $cheque=Cheque::save(['direction'=>'received','leaf_id'=>'','account_id'=>$accounts['bank'],'serial_no'=>'123456','payer_bank'=>'Fictional client bank '.$stamp,'counterparty'=>$client['name'],'amount'=>'10','issue_date'=>date('Y-m-d'),'due_date'=>date('Y-m-d'),'project_id'=>$projects['ipc'],'purpose'=>$reason]);
 $paper('cheque',$cheque);$approve(Cheque::request($cheque,'activate',date('Y-m-d'),$reason));Cheque::handover($cheque,date('Y-m-d'),$reason);$paper('cheque',$cheque);$approve(Cheque::request($cheque,'clear',date('Y-m-d'),$reason));
 $linked=R::save('receipts',array_replace($receipt,['client_invoice_id'=>$invoice,'account_id'=>$accounts['bank'],'method'=>'cheque','cheque_id'=>$cheque,'reference'=>'Cheque receipt '.$stamp,'amount'=>'10']));$paper('receipts',$linked);$approve(R::submit('receipts',$linked));check(A::find($accounts['bank'])['balance']==='115.00' && R::find('invoices',$invoice)['collected_amount']==='15.00','Cheque collection reuses clearance credit without double cash');
 rejects(fn()=>R::save('receipts',array_replace($receipt,['client_invoice_id'=>$invoice,'account_id'=>$accounts['bank'],'method'=>'cheque','cheque_id'=>$cheque,'reference'=>'Duplicate cheque '.$stamp,'amount'=>'10'])),409,'Whole cheque cannot be linked twice');
 $paper('cheque',$cheque);$bounce=Cheque::request($cheque,'bounce',date('Y-m-d'),$reason);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($bounce,'approve'),409,'Linked collection guards cleared cheque bounce');$act($admin);Approval::cancel($bounce,$reason);
 $paper('receipts',$linked);$approve(R::reverse($linked,$reason));check(A::find($accounts['bank'])['balance']==='115.00' && R::find('invoices',$invoice)['collected_amount']==='5.00','Cheque collection reversal releases accounting without inventing bank refund');$approve(Cheque::request($cheque,'bounce',date('Y-m-d'),$reason));check(A::find($accounts['bank'])['balance']==='105.00','Cheque bounce reverses its original bank credit once');
 $paper('receipts',$bankReceipt);$approve(R::reverse($bankReceipt,$reason));check(A::find($accounts['bank'])['balance']==='100.00' && R::find('invoices',$invoice)['collected_amount']==='0.00','Bank receipt reversal debits real refund and reopens invoice');

 $ipcRace=[];foreach([1,2] as $n){$rr=R::save('ipcs',array_replace($ipc,['project_id'=>$projects['other']]));$paper('ipcs',$rr);$ipcRace[]=$rr;}$results=$race(array_map(fn($ii)=>[PHP_BINARY,__FILE__,'--submit',(string)$admin,'ipcs',(string)$ii],$ipcRace));check($results===['409','pending'],'Only one IPC per project can await certification');
 $balance=A::find($accounts['main'])['balance'];$drain=Adj::save(['account_id'=>$accounts['main'],'kind'=>'adjustment','date'=>date('Y-m-d'),'direction'=>'debit','amount'=>$balance,'reason'=>$reason]);$paper('account_adjustment',$drain);$approve(Adj::submit($drain));$paper('receipts',$rest);$refund=R::reverse($rest,$reason);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($refund,'approve'),409,'Refund cannot overdraw original receiving account');$act($admin);check(R::find('receipts',$rest)['status']==='posted' && R::find('invoices',$si)['collected_amount']==='6.00' && DB::value('SELECT status FROM approvals WHERE id=?',[$refund])==='pending','Insufficient refund funds roll back invoice, receipt and approval');Approval::cancel($refund,$reason);
 $restore=Adj::save(['account_id'=>$accounts['main'],'kind'=>'adjustment','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>$balance,'reason'=>$reason]);$paper('account_adjustment',$restore);$approve(Adj::submit($restore));
 $readerInvoice=R::find('invoices',$si)['number'];$act($actors['reader'][2]);check(!array_filter(Search::query($readerInvoice),fn($r)=>$r['entity_type']==='client_invoice'),'Restricted billing cannot leak through global search');$act($admin);
 foreach(R::TABLES as $kind=>$table){$record=$kind==='ipcs'?$id:($kind==='invoices'?$si:$rec);foreach(['/finance/'.$kind,'/finance/'.$kind.'/create','/finance/'.$kind.'/'.$record,'/import/'.$kind.'_drafts'] as $path){[$status,$body]=http($path,$sid);check($status===200,'Receivable page '.$path);labelledControls($body,$path);}foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$table.'/export?format='.$format,$sid);check($status===200 && strlen($body)>100,'Receivable export '.$table.' '.$format);}[$status,$body]=http('/finance/'.$kind.'/'.$record.'/pdf',$sid);check($status===200 && str_starts_with($body,'%PDF'),'Receivable document PDF '.$kind);}
 [$status]=http('/finance/invoices/'.$si.'/submit',$sid,[]);check($status===403,'Billing writes require CSRF');
 $act($actors['reader'][2]);check(R::find('ipcs',$id)===null && R::find('invoices',$si)===null && R::find('receipts',$rec)===null,'Independent value grant protects client billing');[$status]=http('/files/'.$scan,$actors['reader'][0]);check(in_array($status,[403,404],true),'Direct billing papers respect value scope');check(Audit::visibleData('receipt',['amount'=>'4'])['amount']==='Restricted','Billing audit masks restricted amounts');$act($actors['scoped'][2]);check(R::find('invoices',$si)!==null && ListQuery::run(ListQuery::definition('client_invoices'),[],false)['rows']===[],'Assigned view intersects independent own export scope');$act($actors['importer'][2]);check(Importer::validate(Importer::definition('invoices_drafts'),[2=>$stand])!==[],'Import own scope cannot create for another project owner');$act($admin);
 foreach(['ipcs'=>$ipc,'invoices'=>$stand,'receipts'=>array_replace($receipt,['reference'=>'Import '.$stamp])] as $kind=>$row){if($kind==='ipcs')$row=array_replace($row,['project_id'=>$projects['other']]);$def=Importer::definition($kind.'_drafts');$count=(int)DB::value('SELECT COUNT(*) FROM '.R::TABLES[$kind]);check(Importer::validate($def,[2=>$row])===[] && (int)DB::value('SELECT COUNT(*) FROM '.R::TABLES[$kind])===$count,'Read only import preview '.$kind);$invalid=array_replace($row,[$kind==='ipcs'?'gross_amount':($kind==='invoices'?'subtotal':'amount')=>'-1']);rejects(fn()=>Importer::commit($def,[$row,$invalid]),422,'Invalid batch rolls back '.$kind);check((int)DB::value('SELECT COUNT(*) FROM '.R::TABLES[$kind])===$count,'No partial imported '.$kind);}
 check(!str_contains(json_encode(Menu::build()),'"label":"Client invoices"') && !str_contains(json_encode(Menu::build()),'"label":"Progress billings"') && !str_contains(json_encode(Menu::build()),'"label":"Collections"'),'Accessible parents suppress duplicate billing sidebar entries');check((bool)array_filter(Search::query(R::find('invoices',$si)['number']),fn($r)=>$r['entity_type']==='client_invoice'),'Client invoices globally searchable');
 $due=R::alarmItems('invoices');check((bool)array_filter($due,fn($r)=>(int)$r['entity_id']===$si),'Unpaid invoice due raises A9');$ipcDue=R::alarmItems('ipcs');check((bool)array_filter($ipcDue,fn($r)=>(int)$r['entity_id']===$second),'Unsubmitted IPC raises A10');check((bool)array_filter(R::deadlineRows('invoices'),fn($r)=>$r['key']==='client_invoice:'.$si),'Unpaid invoice appears in dashboard deadlines');

 $due=array_values(array_filter(R::alarmItems('invoices'),fn($r)=>(int)$r['entity_id']===$si));check(count($due)===1 && !in_array($actors['reader'][2],$due[0]['recipients'],true) && in_array($actors['scoped'][2],$due[0]['recipients'],true),'A9 recipients honor live values and project assignment');[$raised]=Alarms::sync('receivable-fixture-'.$stamp,$due);[$again]=Alarms::sync('receivable-fixture-'.$stamp,$due);check($raised===1 && $again===0,'Billing reminders deduplicate');[, $resolved]=Alarms::sync('receivable-fixture-'.$stamp,[]);check($resolved===1,'Cleared billing reminder resolves');
 echo "All receivable checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);Settings::set('finance.currency',$oldCurrency,'Restore receivable fixture default currency');
 DB::run('DELETE FROM alarms WHERE rule_key=?',['receivable-fixture-'.$stamp]);DB::run('DELETE FROM notifications WHERE type=?',['alarm.receivable-fixture-'.$stamp]);$entities=[];foreach($accounts as $a)foreach(DB::all('SELECT id FROM cheques WHERE account_id=?',[$a]) as $c)$entities['cheque'][]=$c['id'];foreach($projects as $p){foreach(R::TABLES as $k=>$table){$query=$k==='receipts'?'SELECT r.id FROM receipts r JOIN client_invoices i ON i.id=r.client_invoice_id WHERE i.project_id=?':'SELECT id FROM '.$table.' WHERE project_id=?';foreach(DB::all($query,[$p]) as $r)$entities[R::ENTITIES[$k]][]=$r['id'];}}
 foreach($accounts as $a){DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$a]);foreach(DB::all('SELECT id FROM account_adjustments WHERE account_id=?',[$a]) as $r)$entities['account_adjustment'][]=$r['id'];}
 $tables=['cheque'=>'cheques','progress_billing'=>'progress_billings','client_invoice'=>'client_invoices','receipt'=>'receipts','account_adjustment'=>'account_adjustments'];
 foreach($entities as $entity=>$ids)foreach($ids as $id){foreach(DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',[$entity,$id]) as $ap){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND html LIKE ?',['%/approvals/'.$ap['id'].'"%']);DB::run('DELETE FROM notifications WHERE url LIKE ?',['%/approvals/'.$ap['id']]);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$ap['id']]);DB::update($tables[$entity],['approval_id'=>null],'id=?',[$id]);DB::run('DELETE FROM approvals WHERE id=?',[$ap['id']]);}foreach(['attachments','notifications','audit_log','search_index'] as $table)DB::run('DELETE FROM '.$table.' WHERE entity_type=? AND entity_id=?',[$entity,$id]);}
 foreach($projects as $p){DB::run('DELETE FROM receipts WHERE client_invoice_id IN(SELECT id FROM client_invoices WHERE project_id=?)',[$p]);DB::run('DELETE FROM client_invoices WHERE project_id=?',[$p]);DB::run('DELETE FROM progress_billings WHERE project_id=?',[$p]);DB::run('DELETE FROM cheque_serials WHERE cheque_id IN(SELECT id FROM cheques WHERE project_id=?)',[$p]);DB::run('DELETE FROM cheques WHERE project_id=?',[$p]);DB::run('DELETE FROM contracts WHERE project_id=?',[$p]);DB::run('DELETE FROM project_members WHERE project_id=?',[$p]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]);DB::run('DELETE FROM projects WHERE id=?',[$p]);DB::run("DELETE FROM search_index WHERE entity_type='project' AND entity_id=?",[$p]);}
 foreach($accounts as $a){DB::run('DELETE FROM account_adjustments WHERE account_id=?',[$a]);DB::run('DELETE FROM finance_accounts WHERE id=?',[$a]);DB::run("DELETE FROM search_index WHERE entity_type='finance_account' AND entity_id=?",[$a]);}
 DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND html LIKE ?',['%'.$stamp.'%']);foreach($users as $u){DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]);DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
