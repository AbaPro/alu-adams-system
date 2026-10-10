<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/resignations.php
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
    $save=DB::pdo()->inTransaction();if($save)DB::run('SAVEPOINT expected_failure');
    try { $fn(); } catch (HttpException $e) { if($save)DB::run('ROLLBACK TO SAVEPOINT expected_failure');check($e->status === $status, $message.' ('.$e->getMessage().')'); return; }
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
    session_id('exit-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Approval,Attachments,Auth,Permission};
use App\Modules\Employees\{EmployeeRepository as E,ClearanceRepository as C};
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$act($admin);$reason='Fictional employee clearance verification';$paths=[];
$proof=function(string $entity,int $id)use(&$paths){$p=tempnam('/tmp','exit-test-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<p>Fictional signed clearance proof</p>');file_put_contents($p,$pdf->Output('','S'));[$fid]=Attachments::store(['name'=>'fictional-clearance.pdf','tmp_name'=>$p,'size'=>filesize($p),'error'=>UPLOAD_ERR_OK],$entity,$id,'scan');$paths[]=DB::one('SELECT disk,path FROM attachments WHERE id=?',[$fid]);unlink($p);};
$attest=['custody_reviewed'=>1,'assets_reviewed'=>1,'cheques_reviewed'=>1,'transfers_reviewed'=>1,'settlement_reviewed'=>1,'finance_note'=>'Fictional cheques and final settlement independently reviewed.'];
$makeUser=function(string $label,bool $super=false)use($admin){$u=DB::one('SELECT * FROM users WHERE id=?',[$admin]);unset($u['id']);$u['username']='exit-test-'.bin2hex(random_bytes(7));$u['name']=$label;$u['email']=null;if(!$super)$u['role_id']=DB::value("SELECT id FROM roles WHERE is_super=0 LIMIT 1");return DB::insert('users',$u);};
if(($argv[1]??'')==='--file-lock-worker'){
 $act((int)$argv[2]);DB::pdo()->beginTransaction();C::find((int)$argv[3]);echo "READY\n";ob_flush();flush();fgets(STDIN);try{C::lockFiles('resignation',(int)$argv[3]);DB::pdo()->commit();echo "UNEXPECTED\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;
}
if(($argv[1]??'')==='--asset-worker'){
 $act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM resignations');echo "READY\n";ob_flush();flush();fgets(STDIN);
 try{\App\Modules\Assets\AssetRepository::save(['asset_code'=>'EXIT-RACE-'.bin2hex(random_bytes(6)),'name'=>'Fictional competing clearance tool','category_id'=>(int)$argv[4],'location'=>'Training office','status'=>'active','custodian_user_id'=>(int)$argv[3]]);DB::pdo()->commit();echo "UNEXPECTED\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;
}
$input=['code'=>'EXIT-TEST-'.bin2hex(random_bytes(6)),'name'=>'Fictional departing technician','hire_date'=>date('Y-m-d',strtotime('-100 days'))];
$exitInput=['submitted_date'=>date('Y-m-d',strtotime('-2 days')),'last_working_day'=>date('Y-m-d'),'resignation_reason'=>'Fictional personal resignation for verification.'];
try{
 DB::pdo()->beginTransaction();$uid=$makeUser('Fictional departing login');$finance=$makeUser('Fictional Finance reviewer',true);$hr=$makeUser('Fictional HR final reviewer',true);
 $eid=E::save($input+['user_id'=>$uid],$reason);$id=C::save($eid,$exitInput,$reason);$c=C::find($id);
 check(in_array($id,array_column(C::alarmItems(),'entity_id'),true),'A27 includes incomplete clearance nearing last working day');check(in_array('resignation:'.$id,array_column(C::deadlineRows(),'key'),true),'Incomplete clearance feeds scoped dashboard');
 check(array_sum(C::checks($c,true))===0,'Initially clear linked sources');
 rejects(fn()=>C::save($eid,$exitInput,$reason),409,'One live resignation per employee');
 rejects(fn()=>E::save($input+['user_id'=>$uid],$reason,$eid),409,'Resignation freezes employee edits');
 rejects(fn()=>E::saveContract($eid,['type'=>'indefinite','start_date'=>date('Y-m-d'),'currency'=>'EGP'],$reason),409,'Resignation freezes new contract terms');
 rejects(fn()=>E::delete($eid,$reason),409,'Employee resignation history is retained');
 rejects(fn()=>C::attest($id,$attest,$reason),409,'Requester cannot confirm Finance clearance');
 $act($finance);rejects(fn()=>C::attest($id,$attest,$reason),422,'Distinct signed resignation and Finance scans required');
 $act($admin);$proof('resignation',$id);$act($finance);$proof('resignation_clearance',$id);
 $asset=DB::one('SELECT * FROM assets WHERE deleted_at IS NULL LIMIT 1');$assetInput=['asset_code'=>'EXIT-ASSET-'.bin2hex(random_bytes(6)),'name'=>'Fictional assigned clearance tool','category_id'=>$asset['category_id'],'location'=>'Fictional office','status'=>'retired','custodian_user_id'=>$uid];
 $aid=\App\Modules\Assets\AssetRepository::save($assetInput,null,$reason);
 check(C::checks($c,true)['assets']===1,'Retired assigned asset still blocks global clearance');
 rejects(fn()=>C::attest($id,$attest,$reason),409,'Finance cannot clear an assigned asset');
 \App\Modules\Assets\AssetRepository::save(array_replace($assetInput,['custodian_user_id'=>null]),$aid,$reason);
 $safe=DB::value("SELECT id FROM finance_accounts WHERE kind='safe' AND deleted_at IS NULL LIMIT 1");
 $cid=DB::insert('custodies',['number'=>'EXIT-CUSTODY-'.bin2hex(random_bytes(6)),'user_id'=>$uid,'account_id'=>$safe,'currency'=>'EGP','amount'=>'100.00','given_at'=>date('Y-m-d'),'settle_by'=>date('Y-m-d'),'purpose'=>$reason,'status'=>'settled','settled_amount'=>'100.00','created_by'=>$admin,'updated_by'=>$admin]);
 check(C::checks($c,true)['advances']===1,'Clearance computes posted children instead of trusting settled caches');
 $child=DB::insert('custody_settlements',['number'=>'EXIT-SETTLEMENT-'.bin2hex(random_bytes(6)),'custody_id'=>$cid,'kind'=>'expense','date'=>date('Y-m-d'),'amount'=>'100.00','description'=>$reason,'status'=>'posted','created_by'=>$admin,'updated_by'=>$admin]);
 check(C::checks($c,true)['advances']===0,'Exact full posted settlements clear the advance');
 DB::update('custody_settlements',['pending_action'=>'reverse'],'id=?',[$child]);check(C::checks($c,true)['advances']===1,'Pending reversal blocks clearance even when current remainder is zero');DB::update('custody_settlements',['pending_action'=>null],'id=?',[$child]);
 rejects(fn()=>C::attest($id,array_replace($attest,['cheques_reviewed'=>0]),$reason),422,'Manual cheque declaration cannot be skipped');
 C::attest($id,$attest,$reason);rejects(fn()=>C::attest($id,$attest,$reason),409,'Confirmed Finance declaration cannot be silently replaced');check(C::find($id)['finance_by']==$finance,'Independent Finance declaration records actor and time');
 rejects(fn()=>$proof('resignation_clearance',$id),409,'Finance evidence freezes after confirmation');
 // A real draft transfer linked to the login blocks clearance; beneficiary identity cannot be detached.
 $act($admin);$benef=\App\Modules\Transfers\BeneficiaryRepository::save(['name'=>'Fictional departing employee beneficiary','bank_name'=>'Fictional bank','account_no'=>'DEMO-EXIT-001','type'=>'employee','user_id'=>$uid,'is_active'=>1]);
 $transferInput=['from_account_id'=>$safe,'destination'=>'beneficiary','beneficiary_id'=>$benef,'amount'=>'1.00','fees'=>'0.00','date'=>date('Y-m-d'),'reference'=>'Fictional clearance transfer','purpose'=>$reason];
 $transfer=\App\Modules\Transfers\TransferRepository::save($transferInput);
 check(C::checks($c,true)['transfers']===1,'Linked draft transfer blocks clearance');
 rejects(fn()=>C::submit($id,$reason),409,'Submission repeats current obligations after Finance confirmation');
 rejects(fn()=>\App\Modules\Transfers\BeneficiaryRepository::save(['name'=>'Fictional departing employee beneficiary','bank_name'=>'Fictional bank','account_no'=>'DEMO-EXIT-001','type'=>'other','is_active'=>1],$benef,$reason),409,'Beneficiary employee identity cannot be detached to bypass clearance');
 \App\Modules\Transfers\TransferRepository::delete($transfer,$reason);
 $act($admin);$ap=C::submit($id,$reason);check(C::find($id)['status']==='pending','Clearance uses shared approval engine');
 rejects(fn()=>Approval::decide($ap,'approve'),403,'Requester cannot approve own clearance');
 $act($finance);rejects(fn()=>Approval::decide($ap,'approve'),403,'Finance confirmer cannot also approve final HR clearance');
 $act($hr);rejects(fn()=>\App\Modules\Assets\AssetRepository::save(array_replace($assetInput,['asset_code'=>$assetInput['asset_code'].'2']),null,$reason),409,'Pending clearance blocks real new asset assignment');
 rejects(fn()=>C::lockUser($uid,true),409,'Pending clearance blocks new linked obligations');
 rejects(fn()=>\App\Modules\Transfers\TransferRepository::save($transferInput),409,'Pending clearance blocks real new linked transfer');
 rejects(fn()=>\App\Modules\Custody\CustodyRepository::save(['user_id'=>$uid,'account_id'=>$safe,'amount'=>'1.00','given_at'=>date('Y-m-d'),'settle_by'=>date('Y-m-d'),'purpose'=>$reason]),409,'Pending clearance blocks real new advance');
 DB::update('resignations',['last_working_day'=>date('Y-m-d',strtotime('+1 day'))],'id=?',[$id]);
 rejects(fn()=>Approval::decide($ap,'approve'),409,'No account disablement before last working day');check(DB::value('SELECT status FROM approvals WHERE id=?',[$ap])==='pending','Failed finalization rolls back real approval status');
 DB::update('resignations',['last_working_day'=>date('Y-m-d')],'id=?',[$id]);DB::update('assets',['custodian_user_id'=>$uid],'id=?',[$aid]);
 rejects(fn()=>Approval::decide($ap,'approve'),409,'Final approval repeats live source checks');check(DB::value('SELECT is_active FROM users WHERE id=?',[$uid])==1,'Failed finalization leaves login active');
 DB::update('assets',['custodian_user_id'=>null],'id=?',[$aid]);$version=(int)DB::value('SELECT session_version FROM users WHERE id=?',[$uid]);Approval::decide($ap,'approve');
 check(!in_array($id,array_column(C::alarmItems(),'entity_id'),true),'Cleared record resolves A27 condition');check(!in_array('resignation:'.$id,array_column(C::deadlineRows(),'key'),true),'Cleared record leaves deadline list');
 check(C::find($id)['status']==='cleared'&&E::find($eid)['status']==='resigned','Final approval atomically clears resignation and employment');
 check(DB::value('SELECT is_active FROM users WHERE id=?',[$uid])==0&&(int)DB::value('SELECT session_version FROM users WHERE id=?',[$uid])===$version+1,'Final approval disables linked login and revokes sessions');
 rejects(fn()=>\App\Modules\Users\UserRepository::updateAccount($uid,['is_active'=>1]),409,'Users cannot silently reactivate a cleared login');
 rejects(fn()=>C::lockUser($uid,true),409,'Cleared employees cannot receive new obligations or reversal liabilities');
 rejects(fn()=>Approval::decide($ap,'approve'),400,'Repeated final approval cannot double-apply disablement');
 rejects(fn()=>C::save($eid,$exitInput,$reason,$id),409,'Cleared resignation is immutable');
 $act($admin);$noLogin=E::save(array_replace($input,['code'=>$input['code'].'N']),$reason);$n=C::save($noLogin,$exitInput,$reason);$proof('resignation',$n);$act($finance);$proof('resignation_clearance',$n);C::attest($n,$attest,$reason);$act($admin);$nap=C::submit($n,$reason);$act($hr);Approval::decide($nap,'approve');check(C::find($n)['status']==='cleared','No-login employee requires signed manual Finance review and can clear');
 $act($admin);$another=E::save(array_replace($input,['code'=>$input['code'].'R']),$reason);$r=C::save($another,$exitInput,$reason);$proof('resignation',$r);$act($finance);$proof('resignation_clearance',$r);C::attest($r,$attest,$reason);$act($admin);$rap=C::submit($r,$reason);C::cancel($r,$reason);check(C::find($r)['status']==='draft'&&!C::find($r)['finance_by'],'Withdrawal resets Finance declaration for fresh review');rejects(fn()=>C::delete($r,$reason),409,'Reviewed resignation is retained after withdrawal');
 $act($admin);$superEmployee=E::save(array_replace($input,['code'=>$input['code'].'S','user_id'=>$hr]),$reason);$s=C::save($superEmployee,$exitInput,$reason);$proof('resignation',$s);$act($finance);$proof('resignation_clearance',$s);C::attest($s,$attest,$reason);$act($admin);$sap=C::submit($s,$reason);$third=$makeUser('Fictional third HR reviewer',true);$act($third);rejects(fn()=>Approval::decide($sap,'approve'),409,'HR cannot disable a full-access account');
 // Independent scopes and sensitive papers, including explicit deny and search/audit boundaries.
 $reader=$makeUser('Fictional scoped clearance reader');$readerRole=DB::insert('roles',['name'=>'Fictional clearance reader','slug'=>'exit-reader-'.bin2hex(random_bytes(6)),'is_super'=>0]);DB::update('users',['role_id'=>$readerRole],'id=?',[$reader]);
 $grant=function(string $key,string $scope='all')use($readerRole){$pid=DB::value('SELECT id FROM permissions WHERE `key`=?',[$key]);DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) VALUES(?,?,?) ON DUPLICATE KEY UPDATE scope=VALUES(scope)',[$readerRole,$pid,$scope]);};
 $grant('hr.resignations.view','own');$act($reader);check(C::find($id)===null,'Own clearance scope follows employee login, not resignation creator');
 $act($admin);$grant('hr.resignations.view');$grant('hr.resignations.export','own');$act($reader);check(C::find($id)!==null,'Clearance reader can see permitted metadata without employee private access');
 check(!C::fileExists('resignation',$id),'Sensitive source papers need separate all-scope document access');check(C::redact(['finance_note'=>'SECRET'])['finance_note']==='Restricted','Audit masks Finance notes without document access');
 [$q,$p]=C::scope('export');check(!DB::value('SELECT c.id FROM '.C::FROM.' WHERE c.id=? AND ('.$q.')',[$id,...$p]),'Independent own export scope intersects broader view scope');
 $act($admin);$grant('hr.resignations.documents','own');$act($reader);check(!C::documents(),'Narrow sensitive grant does not expose signed papers');
 $menu=json_encode(Menu::build());check(str_contains($menu,'"label":"Resignations and clearance"')&&!str_contains($menu,'"label":"Employees"'),'Clearance-only reader receives one fallback navigation entry');
 $act($admin);$menu=json_encode(Menu::build());check(!str_contains($menu,'"label":"Resignations and clearance"'),'Employees parent suppresses duplicate clearance sidebar entry');
 DB::pdo()->rollBack();
 // Real stale-snapshot writer waits until submission commits, then must observe current pending state.
 $act($admin);$raceUser=$makeUser('Fictional clearance race login');$raceFinance=$makeUser('Fictional clearance race Finance',true);$raceEmployee=E::save(array_replace($input,['code'=>$input['code'].'C','user_id'=>$raceUser]),$reason);$raceExit=C::save($raceEmployee,$exitInput,$reason);
 try{
  $proof('resignation',$raceExit);$act($raceFinance);$proof('resignation_clearance',$raceExit);
  $proc=proc_open([PHP_BINARY,__FILE__,'--file-lock-worker',(string)$admin,(string)$raceExit],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('Cannot start evidence race worker');
  check(trim((string)fgets($pipes[1]))==='READY','Competing evidence writer establishes an earlier draft snapshot');C::attest($raceExit,$attest,$reason);fwrite($pipes[0],"GO\n");fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0,'Competing evidence writer exits cleanly '.$error);check(str_contains($output,'BLOCKED:409'),'Current record lock freezes evidence despite stale draft snapshot');$act($admin);
  $proc=proc_open([PHP_BINARY,__FILE__,'--asset-worker',(string)$admin,(string)$raceUser,(string)$assetInput['category_id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($proc))throw new RuntimeException('Cannot start clearance race worker');
  check(trim((string)fgets($pipes[1]))==='READY','Competing asset writer establishes an earlier transaction snapshot');$raceApproval=C::submit($raceExit,$reason);fwrite($pipes[0],"GO\n");fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0,'Competing writer exits cleanly '.$error);check(str_contains($output,'BLOCKED:409'),'Current user anchor blocks stale-snapshot asset assignment after clearance submission');
 }finally{
  $aps=array_column(DB::all("SELECT id FROM approvals WHERE entity_type='resignation' AND entity_id=?",[$raceExit]),'id');DB::run("DELETE FROM attachments WHERE entity_type IN ('resignation','resignation_clearance') AND entity_id=?",[$raceExit]);DB::run("DELETE FROM search_index WHERE entity_type='resignation' AND entity_id=?",[$raceExit]);DB::run('DELETE FROM resignations WHERE id=?',[$raceExit]);
  foreach($aps as $a){DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a]);DB::run('DELETE FROM approvals WHERE id=?',[$a]);}DB::run("DELETE FROM notifications WHERE entity_type='resignation' AND entity_id=?",[$raceExit]);DB::run('DELETE FROM employees WHERE id=?',[$raceEmployee]);DB::run("DELETE FROM search_index WHERE entity_type='employee' AND entity_id=?",[$raceEmployee]);DB::run('DELETE FROM users WHERE id IN (?,?)',[$raceUser,$raceFinance]);
 }
 $act($admin);[$sid,$token]=sessionFor($admin);$draft=(int)DB::value("SELECT id FROM resignations WHERE status='draft' AND deleted_at IS NULL LIMIT 1");$cleared=(int)DB::value("SELECT id FROM resignations WHERE status='cleared' AND deleted_at IS NULL LIMIT 1");$demoEmployee=(int)DB::value("SELECT id FROM employees WHERE code='DEMO-EMP-001'");
 foreach(['/resignations','/resignations/'.$draft,'/resignations/'.$draft.'/edit','/resignations/'.$cleared,'/employees/'.$demoEmployee.'/resignation/create'] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Fatal error'),'Clearance page renders '.$url);labelledControls($body,$url);}
 foreach(['csv','xlsx','pdf'] as $fmt){[$status,$body]=http('/lists/resignations/export?format='.$fmt,$sid);check($status===200&&strlen($body)>100,'Clearance metadata export '.$fmt);}
 [$status,$body]=http('/resignations/'.$cleared.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Protected clearance PDF renders');
 $financeDemo=(int)DB::value("SELECT id FROM users WHERE username='demo.exit.finance'");[$fsid]=sessionFor($financeDemo);[$status,$body]=http('/resignations/'.$draft,$fsid);check($status===200&&str_contains($body,'Confirm Finance clearance'),'Independent Finance role sees its actual checklist');labelledControls($body,'Finance clearance confirmation');
 [$status]=http('/resignations/'.$draft.'/finance',$sid,[]);check($status===403,'Finance confirmation requires CSRF');
 echo "Resignation workflow checks passed.\n";
}catch(Throwable $e){if(DB::pdo()->inTransaction())DB::pdo()->rollBack();throw $e;}finally{foreach($paths as $f)Storage::disk($f['disk'])->delete($f['path']);}
ob_end_flush();
