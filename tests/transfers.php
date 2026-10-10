<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/transfers.php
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
    session_id('transfer-test-' . bin2hex(random_bytes(12)));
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

use App\Core\{Auth,Permission,Approval,Audit,Importer,ListQuery};
use App\Modules\Finance\{AccountRepository as A,AdjustmentRepository as Adj};
use App\Modules\Transfers\{TransferRepository as R,BeneficiaryRepository as B};
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM ledger_entries');usleep(200000);try{Approval::decide((int)$argv[3],'approve');DB::pdo()->commit();echo 'posted';}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;}
$stamp=bin2hex(random_bytes(6));$reason='Fictional transfer fixture verified against signed papers';$accounts=$users=$roles=$sessions=$beneficiaries=[];$admin=0;
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['approver'=>['finance.transfers.view'=>'all','finance.transfers.approve'=>'all','finance.beneficiaries.view'=>'all','finance.view_balances'=>'all','finance.adjustments.view'=>'all','finance.adjustments.approve'=>'all'],'scoped'=>['finance.transfers.view'=>'assigned','finance.transfers.export'=>'own','finance.transfers.create'=>'assigned','finance.transfers.edit'=>'assigned','finance.transfers.submit'=>'assigned','finance.transfers.import'=>'own','finance.beneficiaries.view'=>'own','finance.view_balances'=>'assigned'],'reader'=>['finance.transfers.view'=>'all','finance.transfers.export'=>'all','approvals.view_all'=>'all','system.audit.view'=>'all'],'beneficiary'=>['finance.beneficiaries.view'=>'own','finance.beneficiaries.create'=>'all','finance.beneficiaries.edit'=>'own','finance.beneficiaries.export'=>'own']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'Transfer fixture '.$kind,'slug'=>'transfer-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'Transfer fixture '.$kind,'username'=>'transfer-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$ss,$tt]=sessionFor($u);$sessions[]=$ss;$actors[$kind]=[$ss,$tt,$u];}
 $paper=function(string $entity,int $id)use($stamp){return DB::insert('attachments',['entity_type'=>$entity,'entity_id'=>$id,'disk'=>'local','path'=>'transfer-fixture-'.$stamp.'.pdf','original_name'=>'Fictional signed transfer paper.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('c',64),'uploaded_by'=>Auth::id()]);};
 $approve=function(int $ap)use($act,$actors,$admin){$act($actors['approver'][2]);Approval::decide($ap,'approve');$act($admin);};
 $act($admin);
 $base=['kind'=>'safe','name'=>'Fictional transfer account '.$stamp,'bank_id'=>'','account_no'=>'','iban'=>'','location'=>'Training office','custodian_user_id'=>$actors['scoped'][2],'currency'=>'EGP','min_balance'=>'0','is_active'=>1,'notes'=>$reason];
 foreach(['source'=>'10.00','destination'=>'0.00','other'=>'20.00','usd'=>'10.00','unopened'=>null] as $kind=>$balance){$input=$base+['code'=>'TRF-'.$kind.'-'.$stamp];if($kind==='usd')$input['currency']='USD';if($kind==='other')$input['custodian_user_id']=$admin;$id=A::save($input);$accounts[$kind]=$id;if($balance!==null){$o=Adj::save(['account_id'=>$id,'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>$balance,'reason'=>$reason]);$paper('account_adjustment',$o);$approve(Adj::submit($o));}}
 $bi=['name'=>'Fictional beneficiary '.$stamp,'bank_name'=>'Fictional Training Bank','account_no'=>'00123','iban'=>'','phone'=>'','type'=>'other','vendor_id'=>'','user_id'=>'','national_id'=>'','is_active'=>1,'notes'=>$reason];$b=B::save($bi);$beneficiaries[]=$b;rejects(fn()=>B::save(array_replace($bi,['account_no'=>''])),422,'Beneficiary requires a bank account or IBAN');rejects(fn()=>B::save(array_replace($bi,['vendor_id'=>999999])),422,'Invalid beneficiary vendor link rejected');
 $in=['from_account_id'=>$accounts['source'],'destination'=>'internal','to_account_id'=>$accounts['destination'],'beneficiary_id'=>'','amount'=>'6.00','fees'=>'0.00','date'=>date('Y-m-d'),'reference'=>'Fixture '.$stamp,'project_id'=>'','purpose'=>$reason];
 rejects(fn()=>R::save($in+['status'=>'posted']),422,'Direct posting injection rejected');rejects(fn()=>R::save(array_replace($in,['amount'=>'1.001'])),422,'Money requires at most two decimal places');rejects(fn()=>R::save(array_replace($in,['amount'=>'0'])),422,'Zero transfer rejected');rejects(fn()=>R::save(array_replace($in,['amount'=>'9999999999999.99','fees'=>'0.01'])),422,'Amount plus fee overflow rejected');rejects(fn()=>R::save(array_replace($in,['to_account_id'=>$accounts['source']])),422,'Self transfer rejected');rejects(fn()=>R::save(array_replace($in,['to_account_id'=>$accounts['usd']])),422,'Mixed currency transfer rejected');rejects(fn()=>R::save(array_replace($in,['date'=>date('Y-m-d',strtotime('+1 day'))])),422,'Future transfer date rejected');
 $t1=R::save($in);$t2=R::save($in);rejects(fn()=>R::save(array_replace($in,['from_account_id'=>$accounts['other']]),$t1,$reason),409,'Draft source identity cannot change');rejects(fn()=>R::submit($t1),422,'Transfer requires scanned evidence');$file=$paper('transfer',$t1);$paper('transfer',$t2);$ap1=R::submit($t1);$ap2=R::submit($t2);check(A::find($accounts['source'])['balance']==='10.00' && A::find($accounts['destination'])['balance']==='0.00','Pending transfer changes neither account');rejects(fn()=>Approval::decide($ap1,'approve'),403,'Requester cannot self approve');rejects(fn()=>R::save($in,$t1,$reason),409,'Pending terms are frozen');rejects(fn()=>R::lockDocuments($t1),409,'Pending evidence is frozen');
 $procs=[];foreach([$ap1,$ap2] as $ap){$pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$actors['approver'][2],(string)$ap],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$procs[]=[$p,$pipes];}$results=[];foreach($procs as [$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($p)===0,'Concurrent transfer worker completed '.$err);$results[]=$out;}sort($results);check($results===['409','posted'],'Competing six-unit transfers against ten permit exactly one');check(A::find($accounts['source'])['balance']==='4.00' && A::find($accounts['destination'])['balance']==='6.00','Internal transfer posts exact matching debit and credit');$posted=(int)DB::value("SELECT id FROM transfers WHERE from_account_id=? AND status='posted'",[$accounts['source']]);$failed=(int)DB::value("SELECT approval_id FROM transfers WHERE from_account_id=? AND status='pending'",[$accounts['source']]);check(DB::value('SELECT status FROM approvals WHERE id=?',[$failed])==='pending','Failed posting keeps approval pending');Approval::cancel($failed,$reason);rejects(fn()=>R::save($in,$posted,$reason),409,'Posted transfer immutable');rejects(fn()=>R::delete($posted,$reason),409,'Posted transfer cannot be deleted');rejects(fn()=>R::lockDocuments($posted),409,'Posted transfer evidence immutable');
 // Opposing transfers use the same lock order and both can post without deadlock.
 $p1=R::save(array_replace($in,['amount'=>'1']));$p2=R::save(array_replace($in,['from_account_id'=>$accounts['destination'],'to_account_id'=>$accounts['source'],'amount'=>'1']));$aps=[];foreach([$p1,$p2] as $id){$paper('transfer',$id);$aps[]=R::submit($id);}$procs=[];foreach($aps as $ap){$pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$actors['approver'][2],(string)$ap],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$procs[]=[$p,$pipes];}foreach($procs as [$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($p)===0 && $out==='posted','Opposing account pair locks post safely '.$err);}check(A::find($accounts['source'])['balance']==='4.00' && A::find($accounts['destination'])['balance']==='6.00','Opposing transfers reconcile');
 $ext=array_replace($in,['from_account_id'=>$accounts['other'],'destination'=>'beneficiary','to_account_id'=>'','beneficiary_id'=>$b,'amount'=>'2.50','fees'=>'0.25']);$ex=R::save($ext);$paper('transfer',$ex);$ea=R::submit($ex);B::save(array_replace($bi,['account_no'=>'00456']),$b,$reason);check(R::find($ex)['beneficiary_account']==='00123','Beneficiary edits preserve saved instructions');$act($actors['approver'][2]);rejects(fn()=>Approval::decide($ea,'approve'),409,'Changed beneficiary details block stale approval');$act($admin);Approval::cancel($ea,$reason);R::save($ext,$ex,$reason);check(R::find($ex)['beneficiary_account']==='00456','Deliberate draft save refreshes beneficiary bank details');$approve(R::submit($ex));check(A::find($accounts['other'])['balance']==='17.25','External transfer debits amount plus exact fees');B::save(array_replace($bi,['account_no'=>'00999']),$b,$reason);check(R::find($ex)['beneficiary_account']==='00456','Posted bank instructions stay immutable');rejects(fn()=>B::delete($b,$reason),409,'Referenced beneficiary cannot be deleted');
 $inactive=R::save($ext);$paper('transfer',$inactive);B::save(array_replace($bi,['is_active'=>0]),$b,$reason);rejects(fn()=>R::submit($inactive),409,'Inactive beneficiary blocks submission');B::save(array_replace($bi,['account_no'=>'00999']),$b,$reason);
 $over=R::save(array_replace($in,['amount'=>'4.00','fees'=>'0.01']));$paper('transfer',$over);rejects(fn()=>R::submit($over),409,'Funds check includes fees');
 $un=R::save(array_replace($in,['to_account_id'=>$accounts['unopened'],'amount'=>'1']));$paper('transfer',$un);rejects(fn()=>R::submit($un),409,'Both internal accounts need approved openings');rejects(fn()=>A::delete($accounts['unopened'],$reason),409,'Draft transfer protects account identity before opening');rejects(fn()=>A::save(array_replace($base,['code'=>'TRF-unopened-'.$stamp,'currency'=>'USD']),$accounts['unopened'],$reason),409,'Draft transfer prevents currency changes');
 $bad=R::save(array_replace($in,['amount'=>'1']));$paper('transfer',$bad);$ba=R::submit($bad);$before=DB::value('SELECT COUNT(*) FROM ledger_entries WHERE account_id=?',[$accounts['source']]);DB::update('finance_accounts',['balance'=>'7'],'id=?',[$accounts['destination']]);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($ba,'approve'),409,'Destination integrity failure blocks both postings');$act($admin);check(A::find($accounts['source'])['balance']==='4.00' && DB::value('SELECT COUNT(*) FROM ledger_entries WHERE account_id=?',[$accounts['source']])===$before,'Destination failure rolls source debit back');check(DB::value('SELECT status FROM approvals WHERE id=?',[$ba])==='pending','Destination failure rolls approval back');DB::update('finance_accounts',['balance'=>'6'],'id=?',[$accounts['destination']]);Approval::cancel($ba,$reason);
 $reject=R::save(array_replace($in,['amount'=>'1']));$paper('transfer',$reject);$ra=R::submit($reject);$act($actors['approver'][2]);Approval::decide($ra,'reject',$reason);$act($admin);check(R::find($reject)['status']==='draft' && A::find($accounts['source'])['balance']==='4.00','Rejected transfer restores draft without cash');R::save(array_replace($in,['amount'=>'1.50']),$reject,$reason);rejects(fn()=>R::delete($reject,$reason),409,'Reviewed draft retains approval history');
 $def=Importer::definition('transfer_drafts');$rows=[2=>array_replace($in,['amount'=>'0.50'])];$count=DB::value('SELECT COUNT(*) FROM transfers');check(Importer::validate($def,$rows)===[] && DB::value('SELECT COUNT(*) FROM transfers')===$count,'Import preview is read only');$ctx=Importer::commit($def,$rows);check($ctx['created']===1 && A::find($accounts['source'])['balance']==='4.00','Import creates drafts without cash');$count=DB::value('SELECT COUNT(*) FROM transfers');rejects(fn()=>Importer::commit($def,[$rows[2],array_replace($in,['to_account_id'=>$accounts['usd']])]),422,'Import invalid second row rejects atomically');check(DB::value('SELECT COUNT(*) FROM transfers')===$count,'Failed import leaves no first draft');
 $act($actors['scoped'][2]);check(R::find($posted)!==null && R::find($ex)===null,'Assigned scope checks both accounts');check(B::find($b)===null,'Beneficiary ownership scope enforced');rejects(fn()=>R::save(array_replace($in,['to_account_id'=>$accounts['other'],'amount'=>'1'])),404,'Out of scope destination rejected');$scopedDef=Importer::definition('transfer_drafts');check(Importer::validate($scopedDef,$rows)!==[],'Import scope intersects creation scope');check(count(ListQuery::run(ListQuery::definition('transfers'),[],false)['rows'])===0,'Export own scope independently filters viewable transfers');$act($actors['reader'][2]);check(R::find($posted)===null,'Balance deny hides transfers');check(Audit::visibleData('transfer',['amount'=>'6.00','fees'=>'0.25'])===['amount'=>t('Restricted'),'fees'=>t('Restricted')],'Shared audit masks transfer money');[$q,$p]=R::searchVisibility();check((int)DB::value("SELECT COUNT(*) FROM search_index WHERE entity_type='transfer' AND ($q)",$p)===0,'Search excludes transfers without balance access');$approvals=ListQuery::run(ListQuery::definition('approvals'),[],false)['rows'];$shared=array_values(array_filter($approvals,fn($a)=>(int)$a['__id']===$ea));check(count($shared)===1 && $shared[0]['amount']===null,'Shared approval list masks transfer amount');[$as,$ab]=http('/approvals/'.$ea,$actors['reader'][0]);check($as===200 && !str_contains($ab,'href="/finance/transfers/'.$ex.'"'),'Shared approval hides inaccessible transfer link');[$fs]=http('/files/'.$file,$actors['reader'][0]);check(in_array($fs,[403,404],true),'Transfer paper download requires scoped balance access');[$status,$body]=http('/finance/transfers/'.$posted,$actors['reader'][0]);check($status===404,'HTTP detail respects balance deny');[$status,$body]=http('/finance/transfers/'.$posted.'/pdf',$actors['reader'][0]);check($status===404,'PDF respects balance deny');
 $act($actors['beneficiary'][2]);$vendor=DB::value('SELECT id FROM vendors WHERE deleted_at IS NULL LIMIT 1');if($vendor)rejects(fn()=>B::save(array_replace($bi,['type'=>'vendor','vendor_id'=>$vendor])),422,'Beneficiary link cannot bypass vendor permission');$own=B::save(array_replace($bi,['name'=>'Own fixture '.$stamp]));$beneficiaries[]=$own;check(B::find($own)!==null && B::find($b)===null,'Own beneficiary scope enforced');$act($admin);
 foreach(['/finance/transfers','/finance/transfers/create','/finance/transfers/'.$posted,'/finance/transfers/'.$reject.'/edit','/finance/beneficiaries','/finance/beneficiaries/create','/finance/beneficiaries/'.$b,'/finance/beneficiaries/'.$b.'/edit'] as $path){[$status,$body]=http($path,$sid);check($status===200,'Page opens '.$path);labelledControls($body,$path);}
 foreach(['transfers','beneficiaries'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>100,'Export '.$list.' '.$format);}
 [$status,$body]=http('/finance/transfers/'.$ex.'/pdf',$sid);check($status===200 && str_starts_with($body,'%PDF'),'Transfer order PDF generated');[$status]=http('/finance/transfers/'.$reject.'/submit',$sid,[]);check($status===403,'Transfer submission enforces CSRF');$menu=json_encode(Menu::build());check(!str_contains($menu,'"label":"Transfers"') && !str_contains($menu,'"label":"Beneficiaries"'),'Finance child pages do not duplicate sidebar entries');$act($actors['scoped'][2]);$menu=json_encode(Menu::build());check(str_contains($menu,'"label":"Transfers"') && !str_contains($menu,'"label":"Beneficiaries"'),'Transfer-only role receives one fallback entry');
 echo "All transfer checks passed.\n";
} finally {
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);
 foreach($accounts as $id){DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$id]);}
 $entityIds=['transfer'=>[],'account_adjustment'=>[]];foreach($accounts as $id){foreach(DB::all('SELECT id FROM transfers WHERE from_account_id=?',[$id]) as $r)$entityIds['transfer'][]=$r['id'];foreach(DB::all('SELECT id FROM account_adjustments WHERE account_id=?',[$id]) as $r)$entityIds['account_adjustment'][]=$r['id'];}
 foreach($entityIds as $entity=>$ids)foreach($ids as $id){foreach(DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',[$entity,$id]) as $ap){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND html LIKE ?',['%/approvals/'.$ap['id'].'"%']);DB::run('DELETE FROM notifications WHERE url LIKE ?',['%/approvals/'.$ap['id']]);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$ap['id']]);DB::update($entity==='transfer'?'transfers':'account_adjustments',['approval_id'=>null],'id=?',[$id]);DB::run('DELETE FROM approvals WHERE id=?',[$ap['id']]);}DB::run('DELETE FROM notifications WHERE entity_type=? AND entity_id=?',[$entity,$id]);DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',[$entity,$id]);DB::run('DELETE FROM audit_log WHERE entity_type=? AND entity_id=?',[$entity,$id]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',[$entity,$id]);DB::run('DELETE FROM '.($entity==='transfer'?'transfers':'account_adjustments').' WHERE id=?',[$id]);}
 foreach($accounts as $id){DB::run("DELETE FROM audit_log WHERE entity_type='finance_account' AND entity_id=?",[$id]);DB::run("DELETE FROM search_index WHERE entity_type='finance_account' AND entity_id=?",[$id]);DB::run('DELETE FROM finance_accounts WHERE id=?',[$id]);}
 foreach($beneficiaries as $id){DB::run("DELETE FROM audit_log WHERE entity_type='beneficiary' AND entity_id=?",[$id]);DB::run("DELETE FROM search_index WHERE entity_type='beneficiary' AND entity_id=?",[$id]);DB::run('DELETE FROM beneficiaries WHERE id=?',[$id]);}foreach($users as $u){DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]);DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
