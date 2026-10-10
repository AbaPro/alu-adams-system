<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/outputs.php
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
    session_id('work-orders-test-' . bin2hex(random_bytes(12)));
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
use App\Core\{Approval,Auth,Permission,View};
use App\Modules\WorkOrders\WorkOrderRepository as R;
use App\Modules\Outputs\OutputRepository as O;
use App\Modules\Projects\ProjectRepository as P;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--claim-worker'){
 $act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM work_order_items');echo "READY\n";ob_flush();flush();fgets(STDIN);
 try{R::saveLine((int)$argv[3],['project_item_id'=>(int)$argv[4],'qty_per_location'=>6]);DB::pdo()->commit();echo "DONE\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;
}
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');[$sid,$token]=sessionFor($admin);$act($admin);
$project=DB::one("SELECT * FROM projects WHERE code='46' AND deleted_at IS NULL");$source=DB::one('SELECT * FROM project_items WHERE project_id=? AND deleted_at IS NULL LIMIT 1',[$project['id']]);
$source=$source?array_intersect_key($source,O::fields()):null;
if(!$source)throw new RuntimeException('Run the fictional demo seed first.');
$stamp=bin2hex(random_bytes(5));$reason='Fictional work order validation and review';$persistent=[];$output=0;$fixtureMto=$fixtureSeries=$persistedApproval=0;
$input=['project_id'=>$project['id'],'zone_id'=>$source['zone_id'],'discipline'=>'BR','date'=>date('Y-m-d'),'location_ref'=>'Fictional work order fixture '.$stamp,'repeat_count'=>2,'order_type'=>'new','routes'=>['assembly','site'],'deliver_to'=>'site','expected_delivery'=>date('Y-m-d',time()+86400*10)];
try{
 DB::pdo()->beginTransaction();
 $m=(int)DB::value("SELECT id FROM mtos WHERE project_id=? AND status='approved' AND is_current=1 AND deleted_at IS NULL LIMIT 1",[$project['id']]);$input['mto_ids']=[$m];
 $role=DB::insert('roles',['name'=>'Fictional work order approver','slug'=>'wo-fixture-'.$stamp]);
 foreach(['view','check','approve','export'] as $v)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,'all',R::PREFIX.$v]);
 $reviewer=DB::insert('users',['name'=>'Fictional WO reviewer','username'=>'wo-fixture-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);
 $o=O::save(array_replace($source,['item_code'=>'WO-'.$stamp,'qty'=>10]));
 $w=R::save($input);$line=R::saveLine($w,['project_item_id'=>$o,'qty_per_location'=>3,'notes'=>'Fixture output note']);$r=R::find($w);
 check($r['total_qty']==='6.000'&&$r['total_area_m2']===bcdiv(bcmul(bcmul($source['width_mm'],$source['height_mm'],6),'6',6),'1000000',3),'Per-location multiplier and exact area totals calculated');
 rejects(fn()=>R::saveLine($w,['project_item_id'=>$o,'qty_per_location'=>1]),422,'Duplicate output rejected');
 $w2=R::save($input);rejects(fn()=>R::saveLine($w2,['project_item_id'=>$o,'qty_per_location'=>3]),409,'Draft claims share discipline capacity');
 $gl=R::save(array_replace($input,['discipline'=>'GL']));R::saveLine($gl,['project_item_id'=>$o,'qty_per_location'=>5]);check(R::find($gl)['total_qty']==='10.000','Separate discipline may process the same physical output');
 rejects(fn()=>R::save(array_replace($input,['repeat_count'=>3]),$w,$reason),409,'Location multiplier locks while outputs exist');
 rejects(fn()=>R::save(array_replace($input,['deliver_to'=>'other'])) ,422,'Other delivery destination needs a description');
 rejects(fn()=>R::save(array_replace($input,['routes'=>['invented']])) ,422,'Unknown route rejected');
 rejects(fn()=>R::save(array_replace($input,['expected_start'=>'2099-01-01'])) ,422,'Inconsistent dates rejected');
 rejects(fn()=>O::save(array_replace($source,['item_code'=>'WO-'.$stamp,'qty'=>10,'width_mm'=>'1300']),$o,$reason),409,'Business-linked output specifications lock');
 rejects(fn()=>R::submit($w2),422,'Empty output list cannot be submitted');
 $nomto=R::save(array_replace($input,['discipline'=>'ST','mto_ids'=>[]]));R::saveLine($nomto,['project_item_id'=>$o,'qty_per_location'=>1]);rejects(fn()=>R::submit($nomto),422,'MTO link required at submission');
 $a=R::submit($w);rejects(fn()=>Approval::decide($a,'approve'),403,'Requester cannot approve own work order');
 rejects(fn()=>R::removeLine($w,$line,$reason),409,'Pending output quantities lock');rejects(fn()=>R::save($input,$w,$reason),409,'Pending headers lock');
 $act($reviewer);Approval::decide($a,'approve',$reason);check(R::find($w)['status']==='pending','Technical review precedes final approval');Approval::decide($a,'approve',$reason);check(R::find($w)['status']==='approved','Independent two-step review approves order');
 $act($admin);rejects(fn()=>R::delete($w,$reason),409,'Approved records cannot be deleted');$new=R::revise($w,$reason);check(R::find($w)['is_current']===0&&R::find($new)['revision']===1,'Revision preserves previous approved cover');
 rejects(fn()=>R::revise($w,$reason),409,'Superseded revision cannot create a second successor');check(R::find($new)['total_qty']==='6.000'&&count(R::lines($new))===1,'Revision copies immutable output snapshot without double allocation');
 $snapshot=R::lines($w)[0];$nextLine=R::lines($new)[0];R::removeLine($new,(int)$nextLine['id'],$reason);R::saveLine($new,['project_item_id'=>$o,'qty_per_location'=>2]);check(R::lines($w)[0]===$snapshot,'Changing replacement leaves approved history intact');
 rejects(fn()=>R::delete($new,$reason),409,'Replacement draft retained to preserve revision chain');
 $a2=R::submit($new);Approval::cancel($a2,$reason);check(R::find($new)['status']==='draft','Withdrawal unlocks current draft');
 $a3=R::submit($new);$act($reviewer);Approval::decide($a3,'reject',$reason);check(R::find($new)['status']==='draft','Rejected revision returns to draft');$act($admin);
 $a4=R::submit($new);DB::update('mtos',['is_current'=>0],'id=?',[$m]);$act($reviewer);Approval::decide($a4,'approve',$reason);DB::run('SAVEPOINT final_review');rejects(fn()=>Approval::decide($a4,'approve',$reason),409,'Final approval rechecks current MTO revision');DB::run('ROLLBACK TO SAVEPOINT final_review');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a4])==='pending'&&(int)Approval::currentStep($a4)['step_no']===2,'Failed finalization rolls back approval and keeps review pending');DB::update('mtos',['is_current'=>1],'id=?',[$m]);Approval::decide($a4,'approve',$reason);$act($admin);
 $assignedRole=DB::insert('roles',['name'=>'Fictional WO assigned','slug'=>'wo-assigned-'.$stamp]);foreach(['view','export','check','approve'] as $v)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$assignedRole,'assigned',R::PREFIX.$v]);
 $outsider=DB::insert('users',['name'=>'Fictional WO outsider','username'=>'wo-outsider-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$assignedRole,'is_active'=>1]);$act($outsider);check(R::find($new)===null&&R::find($new,'export')===null,'Unassigned reader/exporter cannot see project work orders');check(!str_contains(json_encode(Menu::build()),'technical.index')&&substr_count(json_encode(Menu::build()),'work_orders.index')===1,'Work-order-only reader has a direct Work orders entry');$act($admin);
 $mismatch=R::save(array_replace($input,['discipline'=>'FL']));$foreign=DB::one('SELECT * FROM project_items WHERE project_id<>? AND deleted_at IS NULL LIMIT 1',[$project['id']]);if($foreign)rejects(fn()=>R::saveLine($mismatch,['project_item_id'=>$foreign['id'],'qty_per_location'=>1]),422,'Other project output rejected');
 $markup=View::partial('work_orders::form',['title'=>'Fixture form','record'=>R::find($w2),'fields'=>R::fields((int)$project['id']),'mtos'=>R::mtoOptions((int)$project['id'])]);check(labelledControls($markup,'work order form')>=18,'Every work order field has a visible label');
 $delete=R::save(array_replace($input,['discipline'=>'SP']));R::saveLine($delete,['project_item_id'=>$o,'qty_per_location'=>5]);R::delete($delete,$reason);$replacement=R::save(array_replace($input,['discipline'=>'SP']));R::saveLine($replacement,['project_item_id'=>$o,'qty_per_location'=>5]);check(R::find($replacement)['total_qty']==='10.000','Deleted draft releases discipline capacity');
 DB::pdo()->rollBack();$act($admin);
 // Persist only isolated race fixtures so two independent connections can see them.
 $output=O::save(array_replace($source,['item_code'=>'WO-RACE-'.$stamp,'qty'=>10]));
 $raceInput=array_replace($input,['discipline'=>'BR','repeat_count'=>1,'mto_ids'=>[]]);foreach([1,2] as $unused)$persistent[]=R::save($raceInput);
 $jobs=[];foreach($persistent as $id){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--claim-worker',(string)$admin,(string)$id,(string)$output],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$jobs[]=[$proc,$pipes];}
 foreach($jobs as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent claim worker holds stale snapshot');foreach($jobs as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}
 $results=[];foreach($jobs as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&!$errors,'Concurrent worker completes cleanly');}
 sort($results);check($results===['BLOCKED:409','DONE'],'Exactly one competing six-piece claim against ten succeeds');
 // Atomic import must undo an earlier valid row when a later claim exceeds capacity.
 foreach($persistent as $id)foreach(R::lines($id) as $l)R::removeLine($id,(int)$l['id'],$reason);
 $def=\App\Core\Importer::definition('work_order_outputs');$rows=[];foreach($persistent as $index=>$id)$rows[$index+2]=['work_order_number'=>R::find($id)['number'],'zone_id'=>$source['zone_id'],'item_code'=>'WO-RACE-'.$stamp,'qty_per_location'=>6];
 check(\App\Core\Importer::validate($def,$rows)===[],'Existing output references resolve in import preview');
 rejects(fn()=>\App\Core\Importer::commit($def,$rows),409,'Later over-capacity import row rejected');
 check(count(R::lines($persistent[0]))===0&&count(R::lines($persistent[1]))===0,'Failed import rolls back earlier output rows and totals');
 foreach($rows as &$row)$row['qty_per_location']=4;unset($row);
 check(\App\Core\Importer::commit($def,$rows)['created']===2,'Valid multi-order output import commits together');
 // A committed fixture exercises the real outer transaction around a failed final approval.
 $fixtureSeries=DB::insert('mto_series',['project_id'=>$project['id'],'number'=>'WO-MTO-'.$stamp,'created_by'=>$admin]);
 $fixtureMto=DB::insert('mtos',['series_id'=>$fixtureSeries,'project_id'=>$project['id'],'zone_id'=>$source['zone_id'],'date'=>date('Y-m-d'),'status'=>'approved','prepared_by'=>$admin,'created_by'=>$admin]);
 $id=$persistent[0];$header=array_intersect_key(R::find($id),R::fields());$header['routes']=['assembly'];$header['mto_ids']=[$fixtureMto];R::save($header,$id,$reason);$persistedApproval=R::submit($id);
 $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND deleted_at IS NULL");$act($ops);Approval::decide($persistedApproval,'approve',$reason);DB::update('mtos',['is_current'=>0],'id=?',[$fixtureMto]);
 rejects(fn()=>Approval::decide($persistedApproval,'approve',$reason),409,'Stale committed MTO prevents final approval');
 check(DB::value('SELECT status FROM approvals WHERE id=?',[$persistedApproval])==='pending'&&R::find($id)['status']==='pending'&&(int)Approval::currentStep($persistedApproval)['step_no']===2,'Real finalization transaction rolls back approval status and decision step');
 DB::update('mtos',['is_current'=>1],'id=?',[$fixtureMto]);Approval::decide($persistedApproval,'approve',$reason);$act($admin);
 // Browser/route checks use fictional persisted demo records only.
 $demo=(int)DB::value("SELECT id FROM work_orders WHERE notes='Fictional approved work order — training' AND deleted_at IS NULL");$draft=(int)DB::value("SELECT id FROM work_orders WHERE notes='Fictional work order draft — training' AND deleted_at IS NULL");
 foreach(['/work-orders','/work-orders/create?project_id='.$project['id'],'/work-orders/'.$demo,'/work-orders/'.$draft.'/edit','/work-orders/'.$draft.'/outputs/create','/import/work_order_outputs'] as $path){[$status,$body]=http($path,$sid);check($status===200&&!str_contains($body,'Warning:')&&!str_contains($body,'Fatal error'),'Work order page renders '.$path);labelledControls($body,$path);}
 foreach(['/work-orders/'.$demo.'/pdf','/work-orders/'.$demo.'/output.pdf'] as $path){[$status,$body]=http($path,$sid);check($status===200&&str_starts_with($body,'%PDF'),'House-frame PDF generated '.$path);}
 foreach(['work_orders','work_order_items'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'Work order list export '.$list.' '.$format);}
 check(http('/work-orders/'.$draft.'/submit',$sid,[])[0]===403,'Work order writes require CSRF');check(str_contains(json_encode(Menu::build()),'work_orders.index')&&!str_contains(json_encode(Menu::build()),'technical.index'),'Work orders has direct sidebar navigation');
 echo "All work order checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);
 foreach($persistent as $id){DB::update('work_orders',['approval_id'=>null],'id=?',[$id]);DB::run('DELETE FROM work_order_items WHERE work_order_id=?',[$id]);DB::run('DELETE FROM work_order_mtos WHERE work_order_id=?',[$id]);DB::run('DELETE FROM work_orders WHERE id=?',[$id]);DB::run("DELETE FROM search_index WHERE entity_type='work_order' AND entity_id=?",[$id]);}
 if($persistedApproval){$title=DB::value('SELECT title FROM approvals WHERE id=?',[$persistedApproval]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$title.'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$title.'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$persistedApproval]);DB::run('DELETE FROM approvals WHERE id=?',[$persistedApproval]);}
 if($fixtureMto)DB::run('DELETE FROM mtos WHERE id=?',[$fixtureMto]);if($fixtureSeries)DB::run('DELETE FROM mto_series WHERE id=?',[$fixtureSeries]);
 if($output){DB::run("DELETE FROM search_index WHERE entity_type='project_item_unit' AND entity_id IN(SELECT id FROM project_item_units WHERE project_item_id=?)",[$output]);DB::run('DELETE FROM project_item_units WHERE project_item_id=?',[$output]);DB::run('DELETE FROM project_items WHERE id=?',[$output]);DB::run("DELETE FROM search_index WHERE entity_type='project_item' AND entity_id=?",[$output]);}
 session_id($sid);App::startSession();session_destroy();ob_end_flush();
}
