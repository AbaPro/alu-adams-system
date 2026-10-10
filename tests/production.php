<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/production.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
require __DIR__.'/workflow_fixtures.php';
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
    session_id('production-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Approval,Auth,Permission,Search};
use App\Modules\Production\{ProductionRepository as R,ProductionImport as I};
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\Fabrication\FabricationRepository as F;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");[$sid,$token]=sessionFor($admin);$act($admin);$reason='Fictional production verification reason';$persistent=0;
if(($argv[1]??'')==='--assignment-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM production_units');echo "READY\n";ob_flush();flush();fgets(STDIN);try{$ids=R::assign((int)$argv[3],(int)$argv[4],[(int)$argv[5]],'Fictional concurrent unit assignment');DB::pdo()->commit();echo 'DONE:'.$ids[0]."\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
$base=DB::one("SELECT * FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL");if(!$base)throw new RuntimeException('Run the fictional demo seed first.');$bl=W::lines((int)$base['id'])[0];$planned=DB::all("SELECT * FROM project_item_units WHERE project_item_id=? AND status='planned' AND deleted_at IS NULL ORDER BY serial",[$bl['project_item_id']]);
$make=function(int $qty)use($base,$bl,$ops,$admin,$act){$id=W::save(['project_id'=>$base['project_id'],'zone_id'=>$base['zone_id'],'discipline'=>'BR','date'=>date('Y-m-d'),'location_ref'=>'Fictional production fixture','repeat_count'=>1,'order_type'=>'sample','routes'=>['assembly'],'deliver_to'=>'factory','expected_delivery'=>date('Y-m-d',strtotime('+7 days')),'mto_ids'=>array_column(W::mtos((int)$base['id']),'mto_id')]);$line=W::saveLine($id,['project_item_id'=>$bl['project_item_id'],'qty_per_location'=>$qty],'Fictional production fixture allocation');$a=W::submit($id);$act($ops);Approval::decide($a,'approve');Approval::decide($a,'approve');$act($admin);WorkflowFixtures::handover($id);return [$id,$line];};
try{
 DB::pdo()->beginTransaction();[$wo,$line]=$make(3);[$other,$otherLine]=$make(1);$uids=array_column(array_slice($planned,0,3),'id');
 $counts=DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget');
 $al=DB::one("SELECT * FROM work_orders WHERE notes='Fictional approved work order — training'");$alLine=W::lines((int)$al['id'])[0];$alAssignment=R::assign((int)$al['id'],(int)$alLine['id'],[$planned[3]['id']],$reason)[0];rejects(fn()=>R::start($alAssignment,'cutting','Fixture bench','',$reason),409,'Unapproved current fabrication draft blocks physical start');R::release($alAssignment,$reason);
 $cutId=(int)DB::value('SELECT id FROM fabrication_plans WHERE work_order_id=? AND is_current=1',[$base['id']]);rejects(fn()=>F::revise($cutId,$reason),409,'Started production protects approved fabrication revision');

 rejects(fn()=>R::assign($wo,$line,[$uids[0],$uids[0]],$reason),422,'Duplicate submitted units rejected');
 $before=DB::value('SELECT COUNT(*) FROM production_units');rejects(fn()=>R::assign($wo,$line,[$uids[0],9999999],$reason),422,'Bad later unit rolls back entire assignment batch');check(DB::value('SELECT COUNT(*) FROM production_units')===$before,'Earlier assignment rolled back');
 $ids=R::assign($wo,$line,$uids,$reason);check(count($ids)===3,'Assignments use total WO quantity without repeating location multiplier');rejects(fn()=>R::assign($wo,$line,[$planned[3]['id']],$reason),409,'Complete WO quantity caps assignments');rejects(fn()=>R::assign($other,$otherLine,[$uids[0]],$reason),409,'Same physical unit cannot serve two WOs in one discipline');
 R::release($ids[2],$reason);check(R::find($ids[2])===null,'Unstarted assignment soft-deleted');$ids[2]=R::assign($wo,$line,[$uids[2]],$reason)[0];check(R::find($ids[2])!==null,'Released slot can be assigned again');
 $batch=R::labelBatch($wo,[$ids[2]],2,$reason);$snap=R::labelItems($batch);check(count($snap)===1&&$snap[0]['unit_code']===$planned[2]['unit_code'],'Labels retain the permanent physical identity');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[2]])==='planned','Generating labels never starts production');$stamp=DB::value('SELECT label_printed_at FROM project_item_units WHERE id=?',[$uids[2]]);R::labelBatch($wo,[$ids[2]],1,$reason);check(DB::value('SELECT label_printed_at FROM project_item_units WHERE id=?',[$uids[2]])===$stamp,'Reprinting retains first generation timestamp');rejects(fn()=>R::release($ids[2],$reason),409,'Generated label protects assignment');rejects(fn()=>R::labelBatch($wo,[$ids[2]],11,$reason),422,'Label copies bounded');rejects(fn()=>R::labelBatch($other,[$ids[2]],1,$reason),422,'Labels cannot cross work orders');
 rejects(fn()=>R::start($ids[0],'quality','Fixture bench','',$reason),409,'Cannot skip physical stages');$log=R::start($ids[0],'cutting','Fixture bench','Started for test',$reason);rejects(fn()=>R::start($ids[0],'fabrication','Fixture bench','',$reason),409,'Cannot start next stage before previous completion');rejects(fn()=>R::release($ids[0],$reason),409,'Started assignments cannot be released');R::complete($ids[0],$log,$reason);rejects(fn()=>R::complete($ids[0],$log,$reason),409,'Repeated completion rejected');
 foreach(['fabrication','assembly','quality'] as $stage){$log=R::start($ids[0],$stage,'Fixture bench','',$reason);R::complete($ids[0],$log,$reason);}check(R::find($ids[0])['status']==='ready','Every ordered stage reaches ready');
 check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[0]])==='planned','Unfinished second discipline prevents global ready');check(count(R::logs($ids[0]))===4,'Completed history retained');$parallel=(int)DB::value('SELECT id FROM production_units WHERE project_item_unit_id=? AND discipline=\'ST\' AND deleted_at IS NULL',[$uids[0]]);rejects(fn()=>R::release($parallel,$reason),409,'Cannot drop an unfinished discipline after another discipline starts');rejects(fn()=>R::assign($other,$otherLine,[$uids[0]],$reason),409,'New assignments prohibited after any discipline starts');
 rejects(fn()=>W::revise($wo,$reason),409,'Physical assignments protect WO revision');rejects(fn()=>F::save('cutting',['work_order_id'=>$wo,'work_order_item_id'=>$line,'date'=>date('Y-m-d'),'finish'=>'Fixture','actual_width_mm'=>'1200','actual_height_mm'=>'1500','kerf_mm'=>'3','trim_mm'=>'10']),409,'Cannot introduce changed fabrication instructions after physical work starts');
 $log=R::start($ids[1],'cutting','Late fixture bench','',$reason);DB::update('work_orders',['expected_delivery'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$wo]);$approval=R::complete($ids[1],$log,$reason);$request=R::logRecord($log)['completion_requested_at'];check($approval!==null&&R::logRecord($log)['status']==='pending','Late completion waits for Operations approval');rejects(fn()=>Approval::decide($approval,'approve'),403,'Requester cannot approve own late completion');rejects(fn()=>R::complete($ids[1],$log,$reason),409,'Pending late completion cannot be resubmitted');
 $act($ops);DB::update('projects',['status'=>'on_hold'],'id=?',[$base['project_id']]);rejects(fn()=>Approval::decide($approval,'approve'),409,'Final completion approval repeats active source checks');check(DB::value('SELECT status FROM approvals WHERE id=?',[$approval])==='pending','Failed finalization rolls back approval decision');DB::update('projects',['status'=>'active'],'id=?',[$base['project_id']]);Approval::decide($approval,'reject',$reason);$act($admin);check(R::logRecord($log)['status']==='active','Rejected completion returns to active physical work');$approval=R::complete($ids[1],$log,$reason);$request=R::logRecord($log)['completion_requested_at'];$act($ops);Approval::decide($approval,'approve');$act($admin);check(R::logRecord($log)['completed_at']===$request,'Late approval preserves original completion request time');
 $row=['work_order_number'=>W::find($other)['number'],'unit_code'=>$planned[3]['unit_code'],'reason'=>$reason];$ctx=[];check(I::validate($row,$ctx)===[],'Assignment import preview resolves permanent unit code');check(I::validate($row,$ctx)!==[],'Import duplicate unit rejected');$before=DB::value('SELECT COUNT(*) FROM production_units');rejects(fn()=>DB::transaction(function()use($row){$ctx=[];I::save($row,$ctx);I::save(array_replace($row,['unit_code'=>'MISSING-UNIT']),$ctx);}),422,'Later import row rolls back earlier assignment');check(DB::value('SELECT COUNT(*) FROM production_units')===$before,'Import rollback preserves assignments');
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='technical.work_orders.view'",[$ops]);$act($ops);check(R::find($ids[0])===null&&R::batch($batch)===null,'Parent deny hides production and label batches');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect,scope) SELECT ?,id,'grant','own' FROM permissions WHERE `key`='production.view'",[$ops]);$act($ops);check(R::find($ids[0])===null,'Own view cannot see another operator assignments');$act($admin);
 check($counts===DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget'),'Production and labels post no stock or budget');DB::pdo()->rollBack();
 // Real stale-snapshot races use one isolated approved WO and a raw line clone, without editing demo history.
 $clone=$base;foreach(['id','created_at','updated_at','deleted_at','previous_id','approval_id'] as $k)unset($clone[$k]);$clone['number']='PROD-RACE-'.bin2hex(random_bytes(6));$clone['discipline']='BR';$persistent=DB::insert('work_orders',$clone);$lc=$bl;foreach(['id','created_at','updated_at','deleted_at'] as $k)unset($lc[$k]);$lc['work_order_id']=$persistent;$lc['qty']='1';$lc['qty_per_location']=1;$raceLine=DB::insert('work_order_items',$lc);
 $workers=[];foreach([1,2] as $n){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--assignment-worker',(string)$admin,(string)$persistent,(string)$raceLine,(string)$planned[3]['id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent operator establishes stale snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Concurrent assignment worker exits cleanly');}check(count(array_filter($results,fn($v)=>str_starts_with($v,'DONE:')))===1&&in_array('BLOCKED:409',$results,true),'Exactly one concurrent physical-unit assignment succeeds');
 $demo=R::forWorkOrder((int)$base['id']);$batchId=(int)DB::value('SELECT id FROM production_label_batches WHERE work_order_id=? ORDER BY id LIMIT 1',[$base['id']]);
 foreach(['/production','/production/assign?work_order_id='.$base['id'].'&line_id='.$bl['id'],'/production/labels?work_order_id='.$base['id'],'/production/'.$demo[0]['id'],'/production/'.$demo[1]['id'],'/production/'.$demo[2]['id'],'/production/label-batches/'.$batchId,'/import/production_assignments'] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Warning:')&&!str_contains($body,'Fatal error'),'Production page renders '.$url);labelledControls($body,$url);}
 foreach(['production_units','production_logs','production_label_batches'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'Production export '.$list.' '.$format);}
 [$status,$body]=http('/production/label-batches/'.$batchId.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Physical-unit label PDF renders');file_put_contents('/tmp/production-labels.pdf',$body);check(http('/production/'.$demo[1]['id'].'/start',$sid,[])[0]===403,'Production writes require CSRF');check(!str_contains(json_encode(Menu::build()),'Production progress'),'Production stays inside work-order navigation');check(str_contains(http('/work-orders',$sid)[1],'Production progress'),'Work-order entry exposes suppressed production destination');echo "All production checks passed.\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);if($persistent){foreach(DB::all('SELECT id FROM production_units WHERE work_order_id=?',[$persistent]) as $r)Search::remove('production_unit',(int)$r['id']);DB::run('DELETE FROM production_units WHERE work_order_id=?',[$persistent]);DB::run('DELETE FROM work_order_items WHERE work_order_id=?',[$persistent]);DB::run('DELETE FROM work_orders WHERE id=?',[$persistent]);}session_id($sid);App::startSession();session_destroy();ob_end_flush();}
