<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/purchase_orders.php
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
    session_id('purchase-request-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Auth,Permission,Approval,Audit,Importer,ListQuery,Alarms};
use App\Modules\Finance\{AccountRepository as A,BankRepository as B,AdjustmentRepository as R,AccountImport as I};
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM ledger_entries');usleep(200000);try{Approval::decide((int)$argv[3],'approve');DB::pdo()->commit();echo 'posted';}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;}
$stamp=bin2hex(random_bytes(6));$reason='Fictional finance fixture verified against signed papers';$accounts=$banks=$users=$roles=$sessions=[];$admin=0;
try{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['approver'=>['finance.accounts.view'=>'all','finance.view_balances'=>'all','finance.adjustments.view'=>'all','finance.adjustments.approve'=>'all'],'custodian'=>['finance.accounts.view'=>'assigned','finance.accounts.edit'=>'assigned','finance.accounts.export'=>'own','finance.view_balances'=>'assigned','finance.adjustments.view'=>'assigned','finance.adjustments.create'=>'assigned','finance.adjustments.edit'=>'assigned','finance.adjustments.submit'=>'assigned'],'reader'=>['finance.accounts.view'=>'all','finance.accounts.export'=>'all','finance.adjustments.view'=>'all','approvals.view_all'=>'all','system.audit.view'=>'all'],'scoped'=>['finance.accounts.view'=>'all','finance.accounts.export'=>'all','finance.view_balances'=>'assigned','finance.adjustments.view'=>'all','approvals.view_all'=>'all','system.audit.view'=>'all'],'data'=>['finance.accounts.view'=>'all','finance.accounts.create'=>'all','finance.accounts.edit'=>'all','finance.accounts.import'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'Finance fixture '.$kind,'slug'=>'finance-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'Finance fixture '.$kind,'username'=>'finance-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$ss,$tt]=sessionFor($u);$sessions[]=$ss;$actors[$kind]=[$ss,$tt,$u];}
 $paper=function(int $id)use($stamp){DB::insert('attachments',['entity_type'=>'account_adjustment','entity_id'=>$id,'disk'=>'local','path'=>'finance-fixture-'.$stamp.'.pdf','original_name'=>'Fictional signed cash paper.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('b',64),'uploaded_by'=>Auth::id()]);};
 $act($admin);
 $input=['code'=>'FIN-'.$stamp,'kind'=>'safe','name'=>'Fictional finance safe '.$stamp,'bank_id'=>'','account_no'=>'','iban'=>'','location'=>'Training office','custodian_user_id'=>$actors['custodian'][2],'currency'=>'EGP','min_balance'=>'5.00','is_active'=>1,'notes'=>'Fictional training fixture'];
 $id=A::save($input);$accounts[]=$id;check(A::find($id)['balance']==='0.00' && !A::find($id)['initialized_at'],'New account has no assumed opening');check(!array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$id),'Uninitialized accounts do not trigger low-balance alarms');rejects(fn()=>A::save($input+['balance'=>'500']),422,'Account form cannot directly change balance');rejects(fn()=>A::save(array_replace($input,['min_balance'=>'1.001'])),422,'Money rejects more than two decimal places');rejects(fn()=>A::save(array_replace($input,['code'=>'OTHER-'.$stamp,'min_balance'=>'1e3'])),422,'Money rejects exponential notation');
 $opening=['account_id'=>$id,'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>'10.00','reason'=>$reason];$o=R::save($opening);rejects(fn()=>R::submit($o),422,'Opening requires signed evidence');$paper($o);$ap=R::submit($o);check(A::find($id)['balance']==='0.00','Pending opening does not change balance');rejects(fn()=>Approval::decide($ap,'approve'),403,'Requester cannot approve own opening');rejects(fn()=>R::save($opening,$o),409,'Pending opening locked');rejects(fn()=>R::lockDocuments($o),409,'Pending evidence locked');
 $other=R::save($opening);$paper($other);rejects(fn()=>R::submit($other),409,'Only one pending opening per account');
 $act($actors['approver'][2]);Approval::decide($ap,'approve');$act($admin);check(A::find($id)['balance']==='10.00' && (bool)A::find($id)['initialized_at'],'Approved opening posts ledger and initializes account');check(count(A::ledger($id))===1,'Opening creates one immutable ledger entry');rejects(fn()=>R::submit($other),409,'Second opening blocked after initialization');rejects(fn()=>R::save($opening,$o),409,'Posted adjustment immutable');rejects(fn()=>A::delete($id,$reason),409,'Account with history cannot be deleted');rejects(fn()=>A::save(array_replace($input,['currency'=>'USD']),$id,$reason),409,'Currency immutable once linked to money');
 $source=['date'=>$opening['date'],'direction'=>'credit','amount'=>'10.00','source_type'=>'account_opening','source_id'=>$o,'description'=>$reason];DB::transaction(fn()=>A::append(A::find($id),$source));check(count(A::ledger($id))===1 && A::find($id)['balance']==='10.00','Identical source replay is idempotent');rejects(fn()=>DB::transaction(fn()=>A::append(A::find($id),array_replace($source,['amount'=>'9.00']))),409,'Source replay cannot rewrite amount');
 $debit=array_replace($opening,['kind'=>'adjustment','direction'=>'debit','amount'=>'6']);$d1=R::save($debit);$d2=R::save($debit);$paper($d1);$paper($d2);$a1=R::submit($d1);$a2=R::submit($d2);
 $procs=[];foreach([$a1,$a2] as $a){$pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$actors['approver'][2],(string)$a],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$procs[]=[$p,$pipes];}$results=[];foreach($procs as [$p,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($p)===0,'Concurrent posting worker completed '.$err);$results[]=$out;}sort($results);check($results===['409','posted'],'Competing six-unit withdrawals against ten permit exactly one');check(A::find($id)['balance']==='4.00' && count(A::ledger($id))===2,'Concurrent ledger and cache reconcile');$failed=DB::value("SELECT approval_id FROM account_adjustments WHERE account_id=? AND status='pending'",[$id]);check(DB::value('SELECT status FROM approvals WHERE id=?',[$failed])==='pending','Failed posting leaves approval pending without partial decision');Approval::cancel((int)$failed,$reason);check(DB::value('SELECT status FROM account_adjustments WHERE approval_id=?',[$failed])==='draft','Withdrawal returns adjustment to draft');
 $alerts=array_values(array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$id));check(count($alerts)===1 && $alerts[0]['severity']==='critical' && in_array($actors['custodian'][2],$alerts[0]['recipients'],true),'Low balance critical reminder reaches authorized custodian');DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='finance.view_balances'",[$actors['custodian'][2]]);$alerts=array_values(array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$id));check(!in_array($actors['custodian'][2],$alerts[0]['recipients'],true),'Reminder respects explicit balance deny');DB::run('DELETE FROM user_permissions WHERE user_id=?',[$actors['custodian'][2]]);
 A::save(array_replace($input,['min_balance'=>'4.00']),$id,$reason);check(!array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$id),'Exact minimum resolves low balance');
 $mismatch=R::save(array_replace($opening,['kind'=>'adjustment','amount'=>'1']));$paper($mismatch);$ma=R::submit($mismatch);DB::update('finance_accounts',['balance'=>'9'],'id=?',[$id]);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($ma,'approve'),409,'Cached balance mismatch blocks posting and rolls back approval');$act($admin);check(DB::value('SELECT status FROM approvals WHERE id=?',[$ma])==='pending' && count(A::ledger($id))===2,'Failed integrity check leaves no partial ledger or approval');DB::update('finance_accounts',['balance'=>'4'],'id=?',[$id]);Approval::cancel($ma,$reason);
 A::save(array_replace($input,['is_active'=>0]),$id,$reason);rejects(fn()=>R::save(array_replace($opening,['kind'=>'adjustment','amount'=>'1'])),409,'Inactive accounts cannot receive adjustments');check(!array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$id),'Inactive accounts do not trigger minimum reminders');A::save(array_replace($input,['min_balance'=>'4']),$id,$reason);
 rejects(fn()=>R::save(array_replace($opening,['kind'=>'adjustment','amount'=>'0'])),422,'Zero normal adjustment rejected');rejects(fn()=>R::save(array_replace($opening,['date'=>date('Y-m-d',strtotime('+1 day'))])),422,'Future financial document date rejected');
 $bank=B::save(['name'=>'Fictional bank '.$stamp,'branch'=>'Training','swift'=>'DEMOEGXX','is_active'=>1]);$banks[]=$bank;$bankInput=array_replace($input,['code'=>'BANK-'.$stamp,'kind'=>'bank','bank_id'=>$bank,'account_no'=>'FICTIONAL-123','currency'=>'USD','location'=>'','min_balance'=>'0']);$bid=A::save($bankInput);$accounts[]=$bid;rejects(fn()=>A::save(array_replace($bankInput,['code'=>'DUP-'.$stamp])),422,'Duplicate bank account prevented');rejects(fn()=>B::delete($bank,$reason),409,'Referenced bank cannot be deleted');rejects(fn()=>B::save(['name'=>'Fictional bank '.$stamp,'branch'=>'Training','swift'=>'DEMOEGXX','is_active'=>0],$bank,$reason),409,'Active account prevents bank deactivation');
 $usd=R::save(array_replace($opening,['account_id'=>$bid,'amount'=>'0']));$paper($usd);$ua=R::submit($usd);$act($actors['approver'][2]);Approval::decide($ua,'approve');$act($admin);check(A::find($bid)['currency']==='USD' && A::find($bid)['initialized_at'] && A::find($bid)['balance']==='0.00','Zero opening initializes independent currency account');
 // Permissions are evaluated live and export scope remains independent.
 A::save(array_replace($bankInput,['min_balance'=>'5']),$bid,$reason);check(count(array_filter(A::lowBalanceItems(),fn($a)=>$a['entity_id']===$bid))===1,'Approved zero opening triggers reminder below a positive minimum');
 A::save(array_replace($input,['min_balance'=>'5']),$id,$reason);$fixtureAlarms=array_values(array_filter(A::lowBalanceItems(),fn($r)=>in_array((int)$r['entity_id'],[$id,$bid],true)));[$raised]=Alarms::sync('finance-fixture-'.$stamp,$fixtureAlarms);[$again]=Alarms::sync('finance-fixture-'.$stamp,$fixtureAlarms);check($raised===2 && $again===0,'Distinct low-balance account keys deduplicate correctly');[, $resolved]=Alarms::sync('finance-fixture-'.$stamp,[]);check($resolved===2,'Minimum-balance alarms resolve independently');
 $act($actors['custodian'][2]);check(A::find($id)!==null && R::find($o)!==null,'Assigned custodian sees account and financial documents');$act($actors['reader'][2]);rejects(fn()=>A::ledger($id),403,'Account reader cannot access balances or ledger');check(R::find($o)===null,'No-balance user cannot view adjustment evidence');check(Audit::visibleData('finance_account',['balance'=>'10.00'])['balance']==='Restricted','Audit history masks balances');
 $attachment=(int)DB::value("SELECT id FROM attachments WHERE entity_type='account_adjustment' AND entity_id=? LIMIT 1",[$o]);[$status]=$fileResponse=http('/files/'.$attachment,$actors['reader'][0]);check(in_array($status,[403,404],true),'Direct financial paper download respects balance restrictions');
 $act($actors['scoped'][2]);check(!A::balancesAllowed($id) && R::find($o)===null,'Balance scope differs from general account visibility');$def=ListQuery::definition('finance_accounts');$rows=ListQuery::run($def,['f'=>[]],false)['rows'];$row=array_values(array_filter($rows,fn($r)=>(int)$r['__id']===$id))[0];check($row['balance']===null && $row['min_balance']===null,'List/export SQL masks accounts outside balance scope');check(Audit::visibleData('account_adjustment',['amount'=>'10.00'])['amount']==='Restricted','Global audit export masks monetary data for restricted scopes');
 [$status,$body]=http('/approvals/'.$ap,$actors['scoped'][0]);check($status===200 && !str_contains($body,'10.00') && !str_contains($body,'href="/finance/adjustments/'.$o.'"'),'Shared approval hides out-of-scope amounts and record link');
 [$status,$body]=http('/finance/accounts/'.$id,$actors['reader'][0]);check($status===200 && !str_contains($body,'Minimum balance') && !str_contains($body,'Balance after posting'),'Account detail hides financial fields');[$status,$body]=http('/lists/finance_accounts/export?format=csv',$actors['reader'][0]);check($status===200 && !str_contains($body,'Minimum balance') && !str_contains($body,'10.00'),'Account CSV omits restricted balance columns');[$status,$body]=http('/lists/account_ledger/data?draw=1',$actors['reader'][0]);check($status===200 && json_decode($body,true)['recordsTotal']===0,'Direct ledger list never reveals unauthorized balances');[$status,$body]=http('/lists/finance_accounts/export?format=csv',$actors['custodian'][0]);check($status===200 && !str_contains($body,$input['code']),'Own export scope intersects assigned account view');
 $act($admin);A::save(array_replace($input,['custodian_user_id'=>$admin]),$id,$reason);$act($actors['custodian'][2]);check(A::find($id)===null && R::find($o)===null,'Custodian reassignment revokes assigned access');$act($admin);
 $draft=R::save(array_replace($opening,['account_id'=>$id,'kind'=>'adjustment','amount'=>'1']));$paper($draft);$da=R::submit($draft);$act($actors['approver'][2]);Approval::decide($da,'reject',$reason);$act($admin);check(R::find($draft)['status']==='draft' && A::find($id)['balance']==='4.00','Rejected adjustment restores draft without posting');
 $aInput=array_replace($input,['code'=>'IMPORT-'.$stamp,'custodian_user_id'=>'finance-custodian-'.$stamp]);unset($aInput['min_balance']);$ctx=[];check(I::validate($aInput,$ctx)===[],'Account import validates identities without opening postings');check(I::validate($aInput,$ctx)!==[],'Import rejects duplicate codes in file');check(I::validate($aInput+['opening_balance'=>'5'],$ctx)!==[],'Import rejects opening balance injection');$count=DB::value('SELECT COUNT(*) FROM finance_accounts');rejects(fn()=>DB::transaction(function()use($aInput){$ctx=[];I::save($aInput,$ctx);I::save($aInput,$ctx);}),422,'Failed account import rolls back all rows');check(DB::value('SELECT COUNT(*) FROM finance_accounts')===$count,'Atomic import leaves no partial account');
 $act($actors['data'][2]);$identity=array_replace($input,['code'=>'DATA-'.$stamp]);unset($identity['min_balance']);$di=A::save($identity);$accounts[]=$di;check(A::find($di)['balance']==='0.00' && !A::find($di)['initialized_at'],'Data entry can create identity without balance permission');rejects(fn()=>A::save($identity+['min_balance'=>'100']),403,'Data entry cannot inject balance threshold');$act($admin);
 foreach(['/finance/accounts','/finance/accounts/create','/finance/accounts/'.$id,'/finance/accounts/'.$id.'/edit','/finance/banks','/finance/banks/'.$bank,'/finance/banks/'.$bank.'/edit','/finance/adjustments','/finance/adjustments/create','/finance/adjustments/'.$o,'/finance/adjustments/'.$draft.'/edit','/finance/ledger','/import/finance_accounts'] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Fatal error'),'Finance page '.$url);labelledControls($body,$url);}
 foreach(['finance_accounts','banks','account_adjustments','account_ledger'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>70,'Finance export '.$list.' '.$format);}
 [$status,$body]=http('/finance/accounts/'.$id.'/pdf',$sid);check($status===200 && str_starts_with($body,'%PDF'),'Account PDF generated');$menu=json_encode(Menu::build());check(str_contains($menu,'Finance accounts') && !str_contains($menu,'Balance adjustments') && !str_contains($menu,'"label":"Banks"'),'Only primary finance page appears in sidebar');
 echo "All finance account checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);DB::run('DELETE FROM alarms WHERE rule_key=?',['finance-fixture-'.$stamp]);DB::run('DELETE FROM notifications WHERE type=?',['alarm.finance-fixture-'.$stamp]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$stamp.'%']);
 foreach($accounts as $id){$ads=DB::all('SELECT id,number,approval_id FROM account_adjustments WHERE account_id=?',[$id]);DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$id]);foreach($ads as $r){DB::run("DELETE FROM attachments WHERE entity_type='account_adjustment' AND entity_id=?",[$r['id']]);DB::run('DELETE FROM account_adjustments WHERE id=?',[$r['id']]);$aps=DB::all("SELECT id,title FROM approvals WHERE entity_type='account_adjustment' AND entity_id=?",[$r['id']]);foreach($aps as $a){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]);DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]);}DB::run("DELETE FROM audit_log WHERE entity_type='account_adjustment' AND entity_id=?",[$r['id']]);}DB::run("DELETE FROM search_index WHERE entity_type='finance_account' AND entity_id=?",[$id]);DB::run('DELETE FROM finance_accounts WHERE id=?',[$id]);}
 foreach($banks as $id)DB::run('DELETE FROM banks WHERE id=?',[$id]);foreach($users as $u){DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]);DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
