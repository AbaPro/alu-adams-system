<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/finance_reports.php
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
    session_id('finance-report-test-' . bin2hex(random_bytes(12)));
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



use App\Core\{Auth,Permission,ListQuery};
use App\Modules\FinanceReports\ReportRepository as R;
use App\Modules\Finance\AccountRepository as A;
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--repair-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT SUM(amount) FROM ledger_entries');usleep(250000);R::repair((int)$argv[3],'Concurrent fictional reconciliation against complete ledger');DB::pdo()->commit();echo 'repaired';exit;}
$stamp=bin2hex(random_bytes(5));$roles=$users=$accounts=$sessions=$bills=$advances=$invoices=[];
$reason='Fictional reconciliation checked against the immutable ledger';
$rows=function(string $kind,array $filters=[],bool $export=false) {
 $d=ListQuery::definition('finance_report_'.$kind);ListQuery::authorize($d,$export);
 return ListQuery::run($d,['f'=>$filters,'length'=>250],!$export)['rows'];
};
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$act($admin);
 $grants=['finance.reports.view'=>'all','finance.reports.export'=>'all','finance.accounts.view'=>'assigned','finance.accounts.export'=>'own','finance.accounts.reconcile'=>'assigned','finance.view_balances'=>'assigned'];
 foreach(['scoped'=>$grants,'reports_only'=>['finance.reports.view'=>'all','finance.reports.export'=>'all'],'commercial'=>['finance.reports.view'=>'all','finance.reports.export'=>'all','finance.invoices.view'=>'all','finance.invoices.export'=>'all','finance.receivables.view_values'=>'all']] as $key=>$keys){
  $role=DB::insert('roles',['name'=>'Report fixture '.$key,'slug'=>'report-'.$key.'-'.$stamp]);$roles[]=$role;
  foreach($keys as $perm=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$perm]);
  $u=DB::insert('users',['name'=>'Report fixture '.$key,'username'=>'report-'.$key.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;$actors[$key]=$u;
  [$sid,$token]=sessionFor($u);$sessions[]=$sid;$cookies[$key]=[$sid,$token];
 }
 $act($admin);[$sid,$token]=sessionFor($admin);$sessions[]=$sid;
 foreach(['EGP','USD'] as $currency){$id=DB::insert('finance_accounts',['code'=>'REPORT-'.$currency.'-'.$stamp,'name'=>'Fictional report safe','kind'=>'safe','custodian_user_id'=>$actors['scoped'],'currency'=>$currency,'created_by'=>$admin]);$accounts[]=$id;}
 $a=$accounts[0];$b=$accounts[1];
 $insert=function(int $account,string $type,string $direction,string $amount,string $after,string $date)use($admin){return DB::insert('ledger_entries',['account_id'=>$account,'date'=>$date,'direction'=>$direction,'amount'=>$amount,'balance_after'=>$after,'source_type'=>$type,'source_id'=>1,'description'=>'Fictional reconciliation fixture','posted_by'=>$admin]);};
 $first=$insert($a,'account_opening','credit','9999999999999.99','9999999999999.99','2026-10-08');
 $second=$insert($a,'account_adjustment','debit','0.01','9999999999999.98','2026-10-01');
 DB::update('finance_accounts',['initialized_at'=>date('Y-m-d H:i:s'),'balance'=>'9999999999999.98'],'id=?',[$a]);
 $filters=['currency'=>'EGP','account'=>'REPORT-EGP-'.$stamp];
 $cash=$rows('cash',$filters);check(count($cash)===2 && $cash[0]['__id']==$first && $cash[1]['__id']==$second,'Backdated entries retain posting order');
 $cash=$rows('cash',$filters+['date'=>['from'=>'2026-10-01','to'=>'2026-10-01']]);check(count($cash)===1 && $cash[0]['__id']==$second,'Both date endpoints include same-day entries');
 rejects(fn()=>$rows('cash',['date'=>['from'=>'2026-02-30']]),422,'Invalid calendar date rejected');rejects(fn()=>$rows('cash',['date'=>['from'=>'2026-10-08','to'=>'2026-10-01']]),422,'Reversed date range rejected');
 $findAccount=function($id)use($rows){foreach($rows('accounts') as $r)if($r['__id']==$id)return $r;throw new RuntimeException('Missing fixture account');};
 check($findAccount($a)['health']==='balanced' && $findAccount($b)['health']==='uninitialized','Balanced and uninitialized accounts distinguished');
 check($findAccount($a)['ledger_balance']==='9999999999999.98','Maximum amount and one-cent subtraction stay exact');
 $def=ListQuery::definition('finance_report_accounts');check(ListQuery::plain($def['columns']['balance'],$findAccount($a),'balance')==='9999999999999.98','Export preserves exact maximum decimal cents');check(R::formatMoney('9999999999999.98')==='9,999,999,999,999.98','Screen formatting preserves exact maximum cents');
 DB::update('finance_accounts',['balance'=>'12.34'],'id=?',[$a]);check($findAccount($a)['health']==='cache_mismatch','Cache corruption is reported');
 $workers=[];foreach([1,2] as $n){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--repair-worker',(string)$admin,(string)$a],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}foreach($workers as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($proc)===0 && $out==='repaired','Concurrent stale-snapshot repair completes '.$err);}check(A::find($a)['balance']==='9999999999999.98','Concurrent repair uses current locked ledger');DB::update('finance_accounts',['balance'=>'12.34'],'id=?',[$a]);
 rejects(fn()=>R::repair($a,'short'),422,'Repair needs detailed reason');
 R::repair($a,$reason);check(A::find($a)['balance']==='9999999999999.98','Repair restores exact current ledger total');
 check((int)DB::value('SELECT COUNT(*) FROM ledger_entries WHERE account_id=?',[$a])===2,'Repair leaves immutable cash history untouched');
 check((bool)DB::value("SELECT id FROM audit_log WHERE entity_type='finance_account' AND entity_id=? AND action='reconcile' AND reason=?",[$a,$reason]),'Cache repair records before/after and reason');
 $count=(int)DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type='finance_account' AND entity_id=? AND action='reconcile'",[$a]);R::repair($a,$reason);check((int)DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type='finance_account' AND entity_id=? AND action='reconcile'",[$a])===$count,'Repeated repair is a no-op');
 DB::update('ledger_entries',['balance_after'=>'1.00'],'id=?',[$first]);check($findAccount($a)['health']==='ledger_error','Intermediate chain damage detected even when final total agrees');rejects(fn()=>R::repair($a,$reason),409,'Broken ledger blocks repair');DB::update('ledger_entries',['balance_after'=>'9999999999999.99'],'id=?',[$first]);
 rejects(fn()=>R::repair($b,$reason),409,'Uninitialized account cannot be repaired into an opening');$insert($b,'account_opening','credit','0.00','0.00',date('Y-m-d'));DB::update('finance_accounts',['initialized_at'=>date('Y-m-d H:i:s')],'id=?',[$b]);check($findAccount($b)['health']==='balanced','Explicit zero opening is balanced');R::repair($b,$reason);
 $act($actors['reports_only']);check($rows('cash')===[] && $rows('accounts')===[],'Report permission alone cannot reveal accounts');rejects(fn()=>R::repair($a,$reason),404,'Repair without underlying grants rejected');
 check(http('/finance/reports/cash',$cookies['reports_only'][0])[0]===403,'Source permission enforced on report page');
 $menu=array_merge(...array_column(Menu::build(),'items'));check(count(array_filter($menu,fn($m)=>$m['route']==='finance.reports.index'))===1,'Reports-only role has one fallback sidebar entry');
 $act($actors['scoped']);check(count($rows('cash',$filters))===2,'Assigned custodian can see own ledger');check($rows('cash',$filters,true)===[],'Independent source export scope removes unowned records');DB::run('UPDATE role_permissions rp JOIN permissions p ON p.id=rp.permission_id SET rp.scope=? WHERE rp.role_id=? AND p.`key`=?',['own',$roles[0],'finance.reports.view']);$act($actors['scoped']);check($rows('cash',$filters)===[],'Report own scope independently narrows source assignment');DB::run('UPDATE role_permissions rp JOIN permissions p ON p.id=rp.permission_id SET rp.scope=? WHERE rp.role_id=? AND p.`key`=?',['all',$roles[0],'finance.reports.view']);$act($actors['scoped']);
 $menu=array_merge(...array_column(Menu::build(),'items'));check(!array_filter($menu,fn($m)=>$m['route']==='finance.reports.index'),'Reports sidebar hidden when Finance supplies its link');
 DB::update('finance_accounts',['custodian_user_id'=>$admin],'id=?',[$b]);rejects(fn()=>R::repair($b,$reason),404,'Repair cannot reach another custodian account');
 // Aging fixtures never post cash or affect the existing project/account aggregates.
 $act($admin);$vendor=(int)DB::value('SELECT id FROM vendors WHERE deleted_at IS NULL LIMIT 1');$project=DB::one('SELECT id,client_id FROM projects WHERE deleted_at IS NULL LIMIT 1');check($vendor>0 && (bool)$project,'Local master-data fixtures available');
 foreach([0,1,30,31,60,61,90,91] as $days){
  $due=date('Y-m-d',strtotime('-'.$days.' days'));$number='REPORT-'.$stamp.'-'.$days;
  $bill=DB::insert('vendor_bills',['number'=>$number,'vendor_id'=>$vendor,'bill_no'=>$number,'date'=>$due,'due_date'=>$due,'currency'=>'EGP','subtotal'=>'100.01','vat_rate'=>0,'vat'=>0,'total'=>'100.01','paid_amount'=>'20.00','purpose'=>'Fictional aging fixture','status'=>'partially_paid','created_by'=>$admin]);$bills[]=$bill;
  $invoice=DB::insert('client_invoices',['number'=>$number,'project_id'=>$project['id'],'client_id'=>$project['client_id'],'date'=>$due,'due_date'=>$due,'currency'=>'USD','subtotal'=>'100.01','vat_rate'=>0,'vat'=>0,'total'=>'100.01','collected_amount'=>'20.00','description'=>'Fictional aging fixture','status'=>'partially_paid','created_by'=>$admin]);$invoices[]=$invoice;
  $advance=DB::insert('custodies',['number'=>$number,'user_id'=>$admin,'account_id'=>$a,'currency'=>'EGP','amount'=>'100.01','given_at'=>$due,'settle_by'=>$due,'purpose'=>'Fictional aging fixture','settled_amount'=>'10.00','returned_amount'=>'10.00','status'=>'partially_settled','created_by'=>$admin]);$advances[]=$advance;
 }
 foreach(['payables','receivables','advances'] as $kind){$data=$rows($kind);$data=array_values(array_filter($data,fn($r)=>str_starts_with($r['number'],'REPORT-'.$stamp)));check(count($data)===8,$kind.' includes only outstanding fixture rows');$ages=[0=>'current',1=>'1_30',30=>'1_30',31=>'31_60',60=>'31_60',61=>'61_90',90=>'61_90',91=>'over_90'];foreach($data as $i=>$r)check($r['aging']===$ages[(int)substr($r['number'],strrpos($r['number'],'-')+1)] && $r['outstanding']==='80.01',$kind.' exact remainder and aging boundary '.$i);}
 DB::update('vendor_bills',['status'=>'draft'],'id=?',[$bills[0]]);check(!array_filter($rows('payables'),fn($r)=>$r['__id']==$bills[0]),'Draft bills excluded from liabilities');
 DB::update('client_invoices',['deleted_at'=>date('Y-m-d H:i:s')],'id=?',[$invoices[0]]);check(!array_filter($rows('receivables'),fn($r)=>$r['__id']==$invoices[0]),'Archived invoice excluded');
 $act($actors['commercial']);check((bool)array_filter($rows('receivables'),fn($r)=>$r['__id']==$invoices[1]),'Commercial invoice reports work without bank-balance permission');check($rows('accounts')===[],'Commercial values never grant bank balances');
 $act($admin);
 foreach(R::REPORTS as $kind=>$r){[$status,$html]=http('/finance/reports/'.$kind,$sid);check($status===200 && labelledControls($html,$kind)>0,$kind.' HTTP page and labelled filters');foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/finance_report_'.$kind.'/export?format='.$format,$sid);check($status===200 && strlen($body)>100,$kind.' '.$format.' export succeeds');}}
 check(http('/finance/reports/accounts/'.$a.'/repair',$sid,['reason'=>$reason])[0]===403,'HTTP repair requires CSRF');
 check(http('/finance/reports/accounts/'.$a.'/repair',$sid,['_token'=>$token,'reason'=>$reason])[0]===302,'Authorized HTTP repair succeeds with CSRF');
 echo "Finance report and reconciliation checks passed.\n";
} finally {
 foreach($bills as $id)DB::run('DELETE FROM vendor_bills WHERE id=?',[$id]);foreach($invoices as $id)DB::run('DELETE FROM client_invoices WHERE id=?',[$id]);foreach($advances as $id)DB::run('DELETE FROM custodies WHERE id=?',[$id]);
 foreach($accounts as $id){DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$id]);DB::run("DELETE FROM audit_log WHERE entity_type='finance_account' AND entity_id=?",[$id]);DB::run('DELETE FROM finance_accounts WHERE id=?',[$id]);}
 foreach($users as $id){DB::run('DELETE FROM audit_log WHERE user_id=?',[$id]);DB::run('DELETE FROM users WHERE id=?',[$id]);}
 foreach($roles as $id){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$id]);DB::run('DELETE FROM roles WHERE id=?',[$id]);}
 foreach($sessions as $id){$path=session_save_path().'/sess_'.$id;if(is_file($path))unlink($path);}
 ob_end_flush();
}
