<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/site_work.php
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
    session_id('site-work-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Approval,Attachments,Auth,Permission,Search};
use App\Modules\SiteWorks\{SiteWorkRepository as R,SiteWorkImport as I};
use App\Modules\Delivery\DeliveryRepository as D;
use App\Modules\Outputs\OutputRepository as O;
use App\Modules\Production\ProductionRepository as PR;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");[$sid,$token]=sessionFor($admin);$act($admin);$reason='Fictional site inspection verification';$files=[];$race=[];
$proof=function(string $entity,int $id)use(&$files){$path=tempnam('/tmp','site-proof-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<h1>Fictional signed inspection</h1>');file_put_contents($path,$pdf->Output('','S'));[$file]=Attachments::store(['name'=>'fictional-inspection.pdf','tmp_name'=>$path,'size'=>filesize($path),'error'=>UPLOAD_ERR_OK],$entity,$id,'scan');$files[]=DB::one('SELECT disk,path FROM attachments WHERE id=?',[$file]);unlink($path);};
$header=fn(int $project,string $kind='installation',string $coverage='partial')=>['project_id'=>$project,'kind'=>$kind,'handover_type'=>$coverage,'due_at'=>date('Y-m-d',strtotime('+7 days')),'team'=>'Fictional site team','client_rep'=>'Fictional client inspector','notes'=>'Fictional site verification'];
if(($argv[1]??'')==='--hold-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM site_work_items');echo "READY\n";ob_flush();flush();fgets(STDIN);try{R::add((int)$argv[3],[(int)$argv[4]],$reason);DB::pdo()->commit();echo "DONE\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
try {
 DB::pdo()->beginTransaction();$base=DB::one("SELECT p.* FROM projects p WHERE p.code='46' AND p.deleted_at IS NULL");$clone=$base;foreach(['id','created_at','updated_at','deleted_at','active_code'] as $k)unset($clone[$k]);$clone['code']='SITE-FIX-'.bin2hex(random_bytes(5));$clone['name']='Fictional isolated site fixture';$project=DB::insert('projects',$clone);
 $baseOutput=DB::one('SELECT * FROM project_items WHERE project_id=? AND deleted_at IS NULL ORDER BY id LIMIT 1',[$base['id']]);$in=array_intersect_key($baseOutput,O::fields());$in['project_id']=$project;$in['zone_id']=null;$in['item_code']='SITE-FIXTURE';$in['qty']=2;$output=O::save($in);$units=O::units($output);$uids=array_column($units,'id');
 $wb=DB::one("SELECT * FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL");foreach(['id','created_at','updated_at','deleted_at','approval_id','previous_id'] as $k)unset($wb[$k]);$wb['project_id']=$project;$wb['zone_id']=null;$wb['number']='SITE-WO-'.bin2hex(random_bytes(5));$wb['expected_delivery']=date('Y-m-d',strtotime('+7 days'));$wb['expected_installation']=date('Y-m-d',strtotime('+2 days'));$wo=DB::insert('work_orders',$wb);
 $line=DB::insert('work_order_items',['work_order_id'=>$wo,'project_item_id'=>$output,'item_code'=>'SITE-FIXTURE','item_type'=>'Fictional unit','description'=>$baseOutput['description'],'width_mm'=>$baseOutput['width_mm'],'height_mm'=>$baseOutput['height_mm'],'qty_per_location'=>2,'qty'=>'2.000','area_m2'=>'1.000','created_by'=>$admin]);
 WorkflowFixtures::handover($wo);$assigned=PR::assign($wo,$line,$uids,$reason);foreach($assigned as $pu)foreach(array_keys(PR::STAGES) as $stage){$log=PR::start($pu,$stage,'Fictional site dispatch bench','',$reason);PR::complete($pu,$log,$reason);}
 $dn=D::create(['work_order_id'=>$wo,'date'=>date('Y-m-d'),'expected_at'=>date('Y-m-d H:i:s',strtotime('+1 day')),'destination'=>'Fictional isolated site','vehicle'=>'DEMO-SITE','driver_name'=>'Fictional driver'],$reason);D::add($dn,$uids,$reason);$proof('delivery_note',$dn);$a=D::submit($dn,$reason);$act($ops);Approval::decide($a,'approve');$act($admin);
 $install=R::save($header($project),$reason);rejects(fn()=>R::add($install,[$uids[0]],$reason),409,'Shipped but unaccepted units cannot be installed');$lines=D::items($dn);$accepted=D::createReceipt($dn,array_column($lines,'id'),'accepted','Fictional receiver','Received intact',$reason);$proof('delivery_receipt',$accepted);$a=D::submitReceipt($accepted,$reason);$act($ops);Approval::decide($a,'approve');$act($admin);
 check(count(array_filter(R::deadlineRows(),fn($d)=>$d['key']==='site_unplanned:'.$uids[0]))===1,'Accepted unit without installation plan appears under WO deadline');
 $counts=DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget');
 $other=R::save($header($project),$reason);rejects(fn()=>R::add($install,[$uids[0],$uids[0]],$reason),422,'Duplicate selected units rejected');rejects(fn()=>R::add($install,[$uids[0],99999999],$reason),422,'Later invalid unit aborts entire site selection');check(R::items($install)===[],'Earlier site hold rolled back');R::add($install,[$uids[0]],$reason);rejects(fn()=>R::add($other,[$uids[0]],$reason),409,'Competing site record cannot claim same unit');R::remove($install,(int)R::items($install)[0]['id'],$reason);R::add($other,[$uids[0]],$reason);R::delete($other,$reason);$row=['record_number'=>R::find($install)['number'],'unit_code'=>$units[0]['unit_code'],'reason'=>$reason];$ctx=[];check(I::validate($row,$ctx)===[],'Import preview resolves accepted permanent identity');check(I::validate($row,$ctx)!==[],'Import preview rejects duplicate unit');rejects(fn()=>DB::transaction(function()use($row){$ctx=[];I::save($row,$ctx);I::save(array_replace($row,['unit_code'=>'MISSING']),$ctx);}),422,'Later import row rolls back earlier site claim');check(R::items($install)===[],'Import rollback leaves no unit holds');R::add($install,$uids,$reason);
 check(R::items($install)[0]['due_at']===date('Y-m-d',strtotime('+2 days')),'Earlier WO installation deadline cannot be bypassed');check(count(array_filter(R::deadlineRows(),fn($d)=>$d['key']==='site_unplanned:'.$uids[0]))===0,'Existing plan suppresses duplicate unplanned deadline');$deadline=array_values(array_filter(R::deadlineRows(),fn($d)=>$d['key']==='site_work:'.$install));check($deadline[0]['date']===date('Y-m-d',strtotime('+2 days')),'Dashboard uses earliest effective installation deadline');rejects(fn()=>R::save(array_replace($header($project),['team'=>'Changed team']),$reason,$install),409,'Remove draft unit snapshots before header edits');rejects(fn()=>R::submit($install,'Fictional inspector',$reason),409,'Cannot inspect an unstarted installation');
 $handover=R::save($header($project,'handover'),$reason);rejects(fn()=>R::add($handover,[$uids[0]],$reason),409,'Handover requires approved installation');R::start($install,$reason);rejects(fn()=>R::delete($install,$reason),409,'Started installations retain history');rejects(fn()=>R::remove($install,(int)R::items($install)[0]['id'],$reason),409,'Started selections are fixed');rejects(fn()=>R::submit($install,'Fictional inspector',$reason),422,'Signed inspection required');$proof('site_work_record',$install);$a=R::submit($install,'Fictional inspector',$reason);$requested=R::find($install)['completion_requested_at'];rejects(fn()=>Approval::decide($a,'approve'),403,'Requester cannot approve inspection');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[0]])==='received_on_site','Pending inspection does not install units');
 $act($ops);DB::update('project_item_units',['status'=>'shipped'],'id=?',[$uids[1]]);rejects(fn()=>Approval::decide($a,'approve'),409,'Final inspection rechecks every accepted source unit');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending'&&R::find($install)['status']==='pending','Stale finalization rolls back real approval/report');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[0]])==='received_on_site','Earlier unit unchanged on later failure');DB::update('project_item_units',['status'=>'received_on_site'],'id=?',[$uids[1]]);Approval::decide($a,'reject',$reason);$act($admin);check(R::find($install)['status']==='in_progress','Rejected inspection returns to physical work');$a=R::submit($install,'Fictional inspector',$reason);Approval::cancel($a,$reason);check(R::find($install)['status']==='in_progress','Withdrawn inspection returns to progress');
 DB::update('site_work_records',['due_at'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$install]);$a=R::submit($install,'Fictional inspector',$reason);$requested=R::find($install)['completion_requested_at'];check(DB::value('SELECT type FROM approvals WHERE id=?',[$a])==='site_work_late','Late installation requests additional Operations review');$act($ops);Approval::decide($a,'approve');check(R::find($install)['status']==='pending','First review does not bypass late Operations step');DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='site_work.approve_late'",[$ops]);$act($ops);rejects(fn()=>Approval::decide($a,'approve'),403,'Late Operations permission is independently required');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);$act($ops);Approval::decide($a,'approve');$act($admin);check(R::find($install)['completed_at']===$requested,'Approved completion preserves original server request time');foreach($uids as $uid)check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uid])==='installed','Inspection installs original physical identity');rejects(fn()=>R::submit($install,'Fictional inspector',$reason),409,'Completed inspection cannot replay');check(!R::documentsEditable($install),'Approved inspection files locked');
 R::add($handover,[$uids[0]],$reason);rejects(fn()=>R::submit($handover,'Fictional reviewer',$reason),422,'Handover requires its own signed client acceptance');$proof('site_work_record',$handover);$a=R::submit($handover,'Fictional reviewer',$reason);$act($ops);Approval::decide($a,'approve');$act($admin);check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[0]])==='handed_over'&&DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[1]])==='installed','Partial handover changes selected unit only');
 $final=R::save($header($project,'handover','final'),$reason);rejects(fn()=>R::save($header($project,'handover','final'),$reason),409,'Only one active final project certificate');R::add($final,[$uids[0]],$reason);$proof('site_work_record',$final);rejects(fn()=>R::submit($final,'Fictional final reviewer',$reason),409,'Final handover checks all active project units');R::add($final,[$uids[1]],$reason);$a=R::submit($final,'Fictional final reviewer',$reason);rejects(fn()=>O::save(array_replace($in,['item_code'=>'EXTRA'])),409,'Pending final handover freezes output expansion');
 $act($ops);$extra=DB::insert('project_item_units',['project_item_id'=>$output,'unit_code'=>'SITE-EXTRA-'.bin2hex(random_bytes(5)),'serial'=>3,'status'=>'planned','created_by'=>$admin]);rejects(fn()=>Approval::decide($a,'approve'),409,'Final approval rechecks whole project coverage');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Coverage failure rolls back final decision');DB::run('DELETE FROM project_item_units WHERE id=?',[$extra]);Approval::decide($a,'approve');$act($admin);check(R::find($final)['status']==='posted','Final certificate includes earlier partial handovers');rejects(fn()=>O::save(array_replace($in,['item_code'=>'EXTRA'])),409,'Approved final handover freezes output expansion');check(DB::value('SELECT status FROM projects WHERE id=?',[$project])==='active','Physical final handover does not close finances/project');
 check($counts===DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget'),'Site work posts no raw stock or budget');
 DB::update('delivery_notes',['created_by'=>$ops],'id=?',[$dn]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect,scope) SELECT ?,id,'grant','own' FROM permissions WHERE `key`='delivery.view'",[$ops]);$act($ops);check(D::find($dn)!==null&&D::receipt($accepted)===null&&R::find($install)===null,'Site visibility intersects receipt ownership as well as delivery ownership');$act($admin);DB::update('delivery_notes',['created_by'=>$admin],'id=?',[$dn]);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);DB::update('site_work_records',['created_by'=>$ops],'id=?',[$final]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect,scope) SELECT ?,id,'grant','own' FROM permissions WHERE `key`='site_work.view'",[$ops]);$act($ops);check(R::find($final)===null,'Handover visibility intersects the whole source installation scope');$act($admin);DB::update('site_work_records',['created_by'=>$admin],'id=?',[$final]);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);
 
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='delivery.view'",[$ops]);$act($ops);check(R::find($install)===null&&R::find($final)===null,'Delivery deny hides installation and final certificate');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect,scope) SELECT ?,id,'grant','own' FROM permissions WHERE `key`='site_work.export'",[$ops]);$act($ops);check(R::find($install)!==null&&R::find($install,'export')===null,'Export independently intersects creator scope');$act($admin);
 DB::pdo()->rollBack();
 // Real competing stale-snapshot claims on the existing accepted fictional delivery unit.
 $uid=(int)DB::value("SELECT l.project_item_unit_id FROM delivery_note_items l JOIN delivery_notes d ON d.id=l.delivery_note_id WHERE d.notes='Fictional delivery dispatch — training' AND l.status='received' AND l.deleted_at IS NULL LIMIT 1");$project=(int)DB::value('SELECT o.project_id FROM project_item_units u JOIN project_items o ON o.id=u.project_item_id WHERE u.id=?',[$uid]);$race=[R::save($header($project),$reason),R::save($header($project),$reason)];$workers=[];foreach($race as $id){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--hold-worker',(string)$admin,(string)$id,(string)$uid],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent site operator establishes prior snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Concurrent site worker exits cleanly');}check(count(array_filter($results,fn($v)=>$v==='DONE'))===1&&in_array('BLOCKED:409',$results,true),'Exactly one competing site record holds the physical unit');
 $demo=(int)DB::value("SELECT id FROM site_work_records WHERE notes='Fictional approved installation — training' AND deleted_at IS NULL");$draft=(int)DB::value("SELECT id FROM site_work_records WHERE notes='Fictional installation draft — training' AND deleted_at IS NULL");$active=(int)DB::value("SELECT id FROM site_work_records WHERE notes='Fictional installation in progress — training' AND deleted_at IS NULL");$ho=(int)DB::value("SELECT id FROM site_work_records WHERE notes='Fictional partial handover — training' AND deleted_at IS NULL");
 foreach(['/site-work','/site-work/create','/site-work/'.$race[0],'/site-work/'.$race[1].'/edit','/import/site_work_units',...($demo?['/site-work/'.$demo,'/site-work/'.$draft,'/site-work/'.$active,'/site-work/'.$ho]:[])] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Warning:')&&!str_contains($body,'Fatal error'),'Site page renders '.$url);labelledControls($body,$url);}
 foreach(['site_work_records','site_work_units'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'Site export '.$list.' '.$format);}foreach([$demo=>'/tmp/site-installation.pdf',$ho=>'/tmp/site-handover.pdf'] as $id=>$path)if($id){[$status,$body]=http('/site-work/'.$id.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Site PDF '.$id);file_put_contents($path,$body);}
 check(http('/site-work/'.$race[0].'/start',$sid,[])[0]===403,'Site writes require CSRF');check(!str_contains(json_encode(Menu::build()),'Installation and handover'),'No duplicate site sidebar destination');check(str_contains(http('/projects',$sid)[1],'Installation and handover'),'Projects exposes site navigation');echo "All site work checks passed.\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);foreach($race as $id){DB::run('DELETE FROM site_work_items WHERE record_id=?',[$id]);DB::run('DELETE FROM site_work_records WHERE id=?',[$id]);Search::remove('site_work_record',$id);}foreach($files as $f)Storage::disk($f['disk'])->delete($f['path']);session_id($sid);App::startSession();session_destroy();ob_end_flush();}
