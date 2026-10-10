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
    session_id('delivery-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Delivery\{DeliveryRepository as R,DeliveryImport as I};
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\Production\ProductionRepository as P;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");[$sid,$token]=sessionFor($admin);$act($admin);$reason='Fictional delivery verification reason';$paths=[];$race=[];
$proof=function(string $entity,int $id)use(&$paths){$path=tempnam('/tmp','delivery-proof-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<h1>Fictional signed delivery evidence</h1>');file_put_contents($path,$pdf->Output('','S'));$file=Attachments::store(['name'=>'fictional-signed.pdf','tmp_name'=>$path,'size'=>filesize($path),'error'=>UPLOAD_ERR_OK],$entity,$id,'scan');$paths[]=DB::value('SELECT path FROM attachments WHERE id=?',[$file[0]]);unlink($path);};
$make=function(int $wo)use($reason){return R::create(['work_order_id'=>$wo,'date'=>date('Y-m-d'),'expected_at'=>date('Y-m-d H:i:s',strtotime('+1 day')),'destination'=>'Fictional tower site','vehicle'=>'DEMO-123','driver_name'=>'Fictional driver','driver_phone'=>'0000000000','notes'=>'Fictional delivery verification'],$reason);};
if(($argv[1]??'')==='--hold-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM delivery_note_items');echo "READY\n";ob_flush();flush();fgets(STDIN);try{R::add((int)$argv[3],[(int)$argv[4]],$reason);DB::pdo()->commit();echo "DONE\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
try {
 DB::pdo()->beginTransaction();
 $base=DB::one("SELECT * FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL");$bl=W::lines((int)$base['id'])[0];
 $wo=W::save(['project_id'=>$base['project_id'],'zone_id'=>$base['zone_id'],'discipline'=>'BR','location_ref'=>'Fictional delivery fixture','date'=>date('Y-m-d'),'repeat_count'=>1,'order_type'=>'sample','routes'=>['assembly'],'deliver_to'=>'site','expected_delivery'=>date('Y-m-d',strtotime('+7 days')),'mto_ids'=>array_column(W::mtos((int)$base['id']),'mto_id')]);$line=W::saveLine($wo,['project_item_id'=>$bl['project_item_id'],'qty_per_location'=>3],$reason);$a=W::submit($wo);$act($ops);Approval::decide($a,'approve');Approval::decide($a,'approve');$act($admin);
 WorkflowFixtures::handover($wo);$units=array_slice(P::eligible($wo,$line),0,3);$uids=array_column($units,'id');$assign=P::assign($wo,$line,$uids,$reason);$dn=$make($wo);$other=$make($wo);
 rejects(fn()=>R::add($dn,[$uids[0]],$reason),409,'Unfinished physical unit cannot ship');
 foreach($assign as $id)foreach(array_keys(P::STAGES) as $stage){$log=P::start($id,$stage,'Fictional delivery bench','',$reason);P::complete($id,$log,$reason);}
 // A stale global cache cannot bypass an unfinished parallel discipline.
 $parallel=DB::one('SELECT pu.*,u.status AS unit_status FROM production_units pu JOIN project_item_units u ON u.id=pu.project_item_unit_id WHERE pu.project_item_unit_id IN ('.implode(',',array_fill(0,count($uids),'?')).") AND pu.deleted_at IS NULL AND pu.status<>'ready' LIMIT 1",$uids);
 check($parallel!==null,'Fixture includes an unfinished parallel discipline');DB::update('project_item_units',['status'=>'ready'],'id=?',[$parallel['project_item_unit_id']]);rejects(fn()=>R::add($dn,[$parallel['project_item_unit_id']],$reason),409,'Ready cache cannot hide unfinished parallel discipline');DB::update('project_item_units',['status'=>$parallel['unit_status']],'id=?',[$parallel['project_item_unit_id']]);
 // Complete the planned parallel discipline too.
 foreach(DB::all('SELECT * FROM production_units WHERE project_item_unit_id IN ('.implode(',',array_fill(0,count($uids),'?')).') AND deleted_at IS NULL AND status<>\'ready\'', $uids) as $pu){$w=DB::one('SELECT * FROM work_orders WHERE id=?',[$pu['work_order_id']]);DB::update('work_orders',['expected_delivery'=>date('Y-m-d',strtotime('+7 days'))],'id=?',[$w['id']]);WorkflowFixtures::handover((int)$pu['work_order_id']);foreach(array_keys(P::STAGES) as $stage){$log=P::start((int)$pu['id'],$stage,'Fictional second discipline','',$reason);P::complete((int)$pu['id'],$log,$reason);}}
 $counts=DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget');
 rejects(fn()=>R::add($dn,[$uids[0],$uids[0]],$reason),422,'Duplicate submitted identities rejected');
 rejects(fn()=>R::add($dn,[$uids[1],99999999],$reason),422,'Later invalid identity rolls back earlier hold');check(R::items($dn)===[],'Failed unit batch leaves no holds');
 R::add($dn,$uids,$reason);check(count(R::items($dn))===3,'Delivery uses permanent identities, one piece per code');rejects(fn()=>R::add($other,[$uids[0]],$reason),409,'Competing delivery cannot hold the same unit');
 $li=R::items($dn);R::remove($dn,(int)$li[2]['id'],$reason);R::add($other,[$uids[2]],$reason);R::delete($other,$reason);R::add($dn,[$uids[2]],$reason);check(count(R::items($dn))===3,'Draft removal/deletion releases exclusive holds');
 rejects(fn()=>R::submit($dn,$reason),422,'Dispatch requires signed Scan');$proof('delivery_note',$dn);$a=R::submit($dn,$reason);rejects(fn()=>Approval::decide($a,'approve'),403,'Dispatcher cannot approve own shipment');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[1]])==='ready','Pending approval never ships a unit');rejects(fn()=>R::remove($dn,(int)$li[0]['id'],$reason),409,'Pending unit selection frozen');check(!R::editable($dn),'Pending evidence frozen');
 $act($ops);DB::update('projects',['status'=>'on_hold'],'id=?',[$base['project_id']]);rejects(fn()=>Approval::decide($a,'approve'),409,'Final dispatch repeats active project check');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed dispatch rolls back approval');DB::update('projects',['status'=>'active'],'id=?',[$base['project_id']]);Approval::decide($a,'reject',$reason);$act($admin);rejects(fn()=>R::add($dn,[$uids[0]],$reason),409,'Reviewed selections remain fixed after rejection');$a=R::submit($dn,$reason);Approval::cancel($a,$reason);check(R::find($dn)['status']==='draft','Withdrawal restores draft without posting');$a=R::submit($dn,$reason);
 $act($ops);DB::update('project_item_units',['status'=>'planned'],'id=?',[$uids[2]]);rejects(fn()=>Approval::decide($a,'approve'),409,'Bad later unit aborts entire dispatch');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uids[1]])==='ready','Earlier shipped status rolled back on later failure');DB::update('project_item_units',['status'=>'ready'],'id=?',[$uids[2]]);Approval::decide($a,'approve');$act($admin);check(R::find($dn)['status']==='dispatched','Approved delivery dispatched');foreach($uids as $uid)check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$uid])==='shipped','Dispatch updates same permanent physical identity');rejects(fn()=>R::delete($dn,$reason),409,'Dispatched delivery cannot be deleted');
 $li=R::items($dn);$receipt=R::createReceipt($dn,[$li[0]['id']],'accepted','Fictional receiver','Received intact',$reason);rejects(fn()=>R::submitReceipt($receipt,$reason),422,'Each receiving report requires its own signed evidence');$proof('delivery_receipt',$receipt);$a=R::submitReceipt($receipt,$reason);$duplicate=R::createReceipt($dn,[$li[0]['id']],'accepted','Fictional receiver','Competing claim',$reason);$proof('delivery_receipt',$duplicate);rejects(fn()=>R::submitReceipt($duplicate,$reason),409,'Pending receipt reserves unit against duplicate reports');rejects(fn()=>Approval::decide($a,'approve'),403,'Site reporter cannot approve own report');$act($ops);Approval::decide($a,'approve');$act($admin);check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$li[0]['project_item_unit_id']])==='received_on_site','Partial acceptance changes selected unit only');check(R::find($dn)['status']==='dispatched','Partial receipt leaves delivery outstanding');rejects(fn()=>R::submitReceipt($duplicate,$reason),409,'Stale duplicate cannot accept the same unit');R::deleteReceipt($duplicate,$reason);
 $dispute=R::createReceipt($dn,[$li[1]['id']],'disputed','Fictional receiver','Damaged packaging; inspect before acceptance',$reason);$proof('delivery_receipt',$dispute);$a=R::submitReceipt($dispute,$reason);$act($ops);Approval::decide($a,'approve');$act($admin);check(R::find($dn)['status']==='disputed','Approved dispute remains visible');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$li[1]['project_item_unit_id']])==='shipped','Disputed unit cannot become received');
 $resolve=R::createReceipt($dn,[$li[1]['id'],$li[2]['id']],'accepted','Fictional receiver','Damage checked and resolved; remaining units received intact',$reason);rejects(fn()=>R::submitReceipt($resolve,$reason),422,'Resolving dispute needs fresh signed report');$proof('delivery_receipt',$resolve);$a=R::submitReceipt($resolve,$reason);$act($ops);DB::update('project_item_units',['status'=>'received_on_site'],'id=?',[$li[2]['project_item_unit_id']]);rejects(fn()=>Approval::decide($a,'approve'),409,'Final receiving repeats every shipped-state check');check(R::receipt($resolve)['status']==='pending'&&DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed site finalization rolls back real approval and report');check(DB::value('SELECT status FROM project_item_units WHERE id=?',[$li[1]['project_item_unit_id']])==='shipped','Failed multi-unit receipt leaves earlier unit unchanged');DB::update('project_item_units',['status'=>'shipped'],'id=?',[$li[2]['project_item_unit_id']]);Approval::decide($a,'approve');$act($admin);check(R::find($dn)['status']==='received','Only complete acceptance closes delivery');check(R::receipt($dispute)['status']==='posted','Dispute evidence/history retained after resolution');
 check($counts===DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget'),'Finished-unit delivery posts no raw stock or budget');
 // Import, independent scopes, and alarm recipient checks.
 $draft=$make((int)$base['id']);$ready=(int)DB::value("SELECT project_item_unit_id FROM production_units WHERE work_order_id=? AND status='ready' AND deleted_at IS NULL LIMIT 1",[$base['id']]);$row=['delivery_number'=>R::find($draft)['number'],'unit_code'=>DB::value('SELECT unit_code FROM project_item_units WHERE id=?',[$ready]),'reason'=>$reason];$ctx=[];check(I::validate($row,$ctx)===[],'Import preview resolves ready permanent unit');check(I::validate($row,$ctx)!==[],'Import duplicate rejected');rejects(fn()=>DB::transaction(function()use($row){$ctx=[];I::save($row,$ctx);I::save(array_replace($row,['unit_code'=>'MISSING']),$ctx);}),422,'Later import row rolls back earlier hold');check(R::items($draft)===[],'Import rollback leaves draft untouched');
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='projects.items.view'",[$ops]);$act($ops);check(R::find($dn)===null&&R::receipt($receipt)===null,'Output deny hides delivery and receipt details');[$q,$pp]=R::scope();check(DB::value('SELECT COUNT(*) FROM '.R::FROM.' WHERE '.$q,$pp)==0,'Output deny also hides empty drafts in list scope');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect,scope) SELECT ?,id,'grant','own' FROM permissions WHERE `key`='delivery.export'",[$ops]);$act($ops);check(R::find($dn)!==null&&R::find($dn,'export')===null,'Independent export scope blocks another creator document');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);
 DB::update('delivery_notes',['status'=>'disputed','dispatched_at'=>date('Y-m-d H:i:s',strtotime('-3 days'))],'id=?',[$dn]);$alarms=R::alarmItems();check(count(array_filter($alarms,fn($a)=>$a['entity_id']===$dn))===1,'A20 flags overdue outstanding/disputed deliveries');DB::update('delivery_notes',['status'=>'received'],'id=?',[$dn]);check(count(array_filter(R::alarmItems(),fn($a)=>$a['entity_id']===$dn))===0,'A20 resolves on full acceptance');
 DB::pdo()->rollBack();
 // Actual concurrent holds against existing fictional ready unit, with prior consistent snapshots.
 $base=DB::one("SELECT * FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL");$ready=(int)DB::value("SELECT project_item_unit_id FROM production_units WHERE work_order_id=? AND status='ready' AND deleted_at IS NULL LIMIT 1",[$base['id']]);$race=[$make((int)$base['id']),$make((int)$base['id'])];$workers=[];foreach($race as $dnid){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--hold-worker',(string)$admin,(string)$dnid,(string)$ready],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent dispatcher establishes prior snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Concurrent hold worker exits cleanly');}check(count(array_filter($results,fn($v)=>$v==='DONE'))===1&&in_array('BLOCKED:409',$results,true),'Exactly one competing delivery can hold a permanent unit');
 $demo=(int)DB::value("SELECT id FROM delivery_notes WHERE notes='Fictional delivery dispatch — training' AND deleted_at IS NULL");$draft=(int)DB::value("SELECT id FROM delivery_notes WHERE notes='Fictional delivery draft — training' AND deleted_at IS NULL");$rec=(int)DB::value('SELECT id FROM delivery_receipts WHERE delivery_note_id=? ORDER BY id LIMIT 1',[$demo]);
 if($demo&&$draft&&$rec){foreach(['/delivery-notes','/delivery-notes/create','/delivery-notes/'.$demo,'/delivery-notes/'.$draft,'/delivery-notes/'.$demo.'/receive','/site-receipts/'.$rec,'/import/delivery_units'] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Warning:')&&!str_contains($body,'Fatal error'),'Delivery page renders '.$url);labelledControls($body,$url);}foreach(['delivery_notes','delivery_units','delivery_receipts'] as $list)foreach(['csv','xlsx','pdf'] as $fmt){[$status,$body]=http('/lists/'.$list.'/export?format='.$fmt,$sid);check($status===200&&strlen($body)>100,'Delivery export '.$list.' '.$fmt);}foreach(['/delivery-notes/'.$demo.'/pdf'=>'/tmp/delivery-note.pdf','/site-receipts/'.$rec.'/pdf'=>'/tmp/delivery-receipt.pdf'] as $url=>$path){[$status,$body]=http($url,$sid);check($status===200&&str_starts_with($body,'%PDF'),'Delivery paper '.$url);file_put_contents($path,$body);}}
 check(http('/delivery-notes/'.$race[0].'/submit',$sid,[])[0]===403,'Delivery writes require CSRF');check(!str_contains(json_encode(Menu::build()),'Delivery notes'),'No duplicate delivery sidebar destination');check(str_contains(http('/work-orders',$sid)[1],'Delivery notes'),'Work orders exposes delivery destination');echo "All delivery checks passed.\n";
} finally {if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);foreach($race as $id){DB::run('DELETE FROM delivery_note_items WHERE delivery_note_id=?',[$id]);DB::run('DELETE FROM delivery_notes WHERE id=?',[$id]);Search::remove('delivery_note',$id);}foreach($paths as $path)if($path)Storage::disk()->delete($path);session_id($sid);App::startSession();session_destroy();ob_end_flush();}
