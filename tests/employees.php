<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/employees.php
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
    session_id('employee-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Attachments,Audit,Auth,Permission,Search};
use App\Modules\Employees\{EmployeeRepository as R,EmployeeImport as I};
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$act($admin);$reason='Fictional HR verification reason';$files=[];$race=[];$raceEmployee=null;
$proof=function(int $id)use(&$files){$p=tempnam('/tmp','hr-test-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<p>Fictional signed employment proof</p>');file_put_contents($p,$pdf->Output('','S'));[$f]=Attachments::store(['name'=>'fictional-signed-employment.pdf','tmp_name'=>$p,'size'=>filesize($p),'error'=>UPLOAD_ERR_OK],'employee_contract',$id,'scan');$files[]=DB::one('SELECT disk,path FROM attachments WHERE id=?',[$f]);unlink($p);};
$input=['code'=>'HR-TEST-'.bin2hex(random_bytes(6)),'name'=>'Fictional HR verification','national_id'=>'DEMO-PRIVATE-123','hire_date'=>date('Y-m-d',strtotime('-100 days')),'position'=>'Fictional technician'];
$terms=['type'=>'fixed_term','start_date'=>date('Y-m-d',strtotime('-30 days')),'end_date'=>date('Y-m-d',strtotime('+10 days')),'salary'=>'9999999999999.99','currency'=>'EGP','notes'=>'Fictional employment terms'];
if(($argv[1]??'')==='--sign-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM employee_contracts');echo "READY\n";ob_flush();flush();fgets(STDIN);try{R::sign((int)$argv[3],date('Y-m-d'),$reason);DB::pdo()->commit();echo "DONE\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
try{
 DB::pdo()->beginTransaction();$e=R::save($input,$reason);check(R::find($e)['user_id']===null,'Employees can exist without a login');
 rejects(fn()=>R::save($input,$reason),422,'Employee code cannot be duplicated');
 $user=DB::one('SELECT * FROM users WHERE id=?',[$admin]);unset($user['id']);$user['username']='hr-test-'.bin2hex(random_bytes(6));$user['email']=null;$user['name']='Fictional scoped HR test';$uid=DB::insert('users',$user);
 $linked=R::save(array_replace($input,['code'=>$input['code'].'L','user_id'=>$uid]),$reason);
 rejects(fn()=>R::save(array_replace($input,['code'=>$input['code'].'D','user_id'=>$uid]),$reason),422,'One active employee per login');
 rejects(fn()=>R::save(array_replace($input,['code'=>$input['code'].'L','user_id'=>null]),$reason,$linked),409,'Linked identity cannot be reassigned');
 $c=R::saveContract($e,$terms,$reason);check(R::contract($c)['salary']==='9999999999999.99','Maximum salary retains exact cents');
 rejects(fn()=>R::saveContract($e,array_replace($terms,['salary'=>'10000000000000.00']),$reason),422,'Overflow salary rejected');
 rejects(fn()=>R::saveContract($e,array_replace($terms,['salary'=>'1.001']),$reason),422,'Fractional cents rejected');
 rejects(fn()=>R::saveContract($e,array_replace($terms,['type'=>'indefinite']),$reason),422,'Indefinite terms cannot retain an end date');
 rejects(fn()=>R::sign($c,date('Y-m-d'),$reason),422,'Own signed scan required');$proof($c);R::sign($c,date('Y-m-d'),$reason);
 check(R::contract($c)['status']==='signed'&&!R::filesEditable('employee_contract',$c),'Signing fixes terms and evidence');
 rejects(fn()=>R::saveContract($e,$terms,$reason,$c),409,'Signed salary terms cannot be edited');
 rejects(fn()=>R::deleteContract($c,$reason),409,'Signed contract retained');
 rejects(fn()=>R::delete($e,$reason),409,'Employee with contract history retained');
 rejects(fn()=>R::save(array_replace($input,['hire_date'=>date('Y-m-d')]),$reason,$e),409,'Contract history fixes employment baseline');
 $overlap=R::saveContract($e,$terms,$reason);$proof($overlap);rejects(fn()=>R::sign($overlap,date('Y-m-d'),$reason),409,'Signed contract periods cannot overlap');
 $renew=R::saveContract($e,array_replace($terms,['start_date'=>date('Y-m-d',strtotime('+11 days')),'end_date'=>null,'type'=>'indefinite']),$reason);$proof($renew);R::sign($renew,date('Y-m-d'),$reason);check(R::contract($renew)['status']==='signed','Non-overlapping indefinite renewal signs');
 check(in_array('employment:'.$c,array_column(R::deadlineRows(),'key'),true),'Signed contract feeds expiry dashboard');check(count(R::alarmItems())>0,'Contract expiry creates scoped alarm candidates');
 $ctx=[];$row=['code'=>'HR-IMPORT-'.bin2hex(random_bytes(4)),'name'=>'Fictional imported employee','hire_date'=>$input['hire_date'],'reason'=>$reason];check(I::validate($row,$ctx)===[],'Import preview accepts valid employee');check(I::validate($row,$ctx)!==[],'Import rejects duplicate file code');
 // Scoped reader with private/value denies, independent of module access.
 $role=DB::insert('roles',['name'=>'Fictional HR scope','slug'=>'hr-test-'.bin2hex(random_bytes(4)),'is_super'=>0]);DB::update('users',['role_id'=>$role],'id=?',[$uid]);
 $grant=function($key,$scope='all')use($role){$pid=(int)DB::value('SELECT id FROM permissions WHERE `key`=?',[$key]);DB::insert('role_permissions',['role_id'=>$role,'permission_id'=>$pid,'scope'=>$scope]);};
 foreach(['hr.employees.view','hr.contracts.view','hr.employees.export','hr.contracts.export'] as $key)$grant($key);
 $act($uid);check(R::find($e)['national_id']===null&&R::contract($c)['salary']===null,'Private and salary fields masked independently');
 check(!R::fileExists('employee_contract',$c)&&!R::fileExists('employee',$e),'Sensitive file access requires value/private permission');check(!str_contains(json_encode(R::searchRow(R::find($e))),'DEMO-PRIVATE'),'Search contains no national identity');
 check(Audit::visibleData('employee_contract',['salary'=>'9999999999999.99'])['salary']==='Restricted','Audit masks salary');
 rejects(fn()=>R::saveContract($e,$terms,$reason),403,'Reader cannot write protected contract terms');
 $act($admin);$pid=(int)DB::value("SELECT id FROM permissions WHERE `key`='hr.employees.view'");DB::update('role_permissions',['scope'=>'own'],'role_id=? AND permission_id=?',[$role,$pid]);$act($uid);check(R::find($e)===null&&R::find($linked)!==null,'Own scope follows employee login identity');check(R::contract($c)===null,'Contract visibility intersects employee scope');
 $act($admin);
 DB::pdo()->rollBack();$def=\App\Core\Importer::definition('employees');
 rejects(fn()=>\App\Core\Importer::commit($def,[2=>$row,3=>array_replace($row,['code'=>$row['code'].'BAD','department_id'=>'Fictional missing department'])]),422,'Later import failure aborts batch');
 check(!DB::value('SELECT id FROM employees WHERE code=?',[$row['code']]),'Import leaves no earlier employee');
 $raceEmployee=R::save(array_replace($input,['code'=>$input['code'].'R']),$reason);
 foreach([0,1] as $n){$race[]=R::saveContract($raceEmployee,$terms,$reason);$proof(end($race));}
 $workers=[];foreach($race as $id){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--sign-worker',(string)$admin,(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}
 foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent signer establishes prior snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}
 $results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Concurrent signer exits cleanly');}check(count(array_filter($results,fn($r)=>$r==='DONE'))===1&&in_array('BLOCKED:409',$results,true),'Only one overlapping contract signs concurrently');
 $demo=(int)DB::value("SELECT id FROM employees WHERE code='DEMO-EMP-001'");$signed=(int)DB::value("SELECT id FROM employee_contracts WHERE employee_id=? AND status='signed'",[$demo]);$draft=(int)DB::value("SELECT id FROM employee_contracts WHERE employee_id=? AND status='draft'",[$demo]);
 foreach(['/employees','/employees/create','/employees/'.$demo,'/employees/'.$demo.'/edit','/employees/'.$demo.'/contracts/create','/employment-contracts/'.$signed,'/employment-contracts/'.$draft,'/employment-contracts/'.$draft.'/edit','/import/employees'] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Fatal error'),'HR page renders '.$url);labelledControls($body,$url);}
 foreach(['employees','employee_contracts'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'HR export '.$list.' '.$format);}
 [$status,$pdf]=http('/employment-contracts/'.$signed.'/pdf',$sid);check($status===200&&str_starts_with($pdf,'%PDF'),'Protected contract PDF renders');file_put_contents('/tmp/employment-contract.pdf',$pdf);
 check(http('/employment-contracts/'.$draft.'/sign',$sid,[])[0]===403,'Signing requires CSRF');
 check(substr_count(json_encode(Menu::build()),'"label":"Employees"')===1,'Only one Employees navigation entry');
 echo "All employee checks passed.\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);foreach($race as $rid){DB::run("DELETE FROM attachments WHERE entity_type='employee_contract' AND entity_id=?",[$rid]);DB::run('DELETE FROM employee_contracts WHERE id=?',[$rid]);}if($raceEmployee){DB::run('DELETE FROM employees WHERE id=?',[$raceEmployee]);Search::remove('employee',$raceEmployee);}foreach($files as $f)Storage::disk($f['disk'])->delete($f['path']);session_id($sid);App::startSession();session_destroy();ob_end_flush();}
