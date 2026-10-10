<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/store_issues.php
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


use App\Core\{Auth,Permission,Approval,Settings,Alarms,Importer};
use App\Modules\Processing\{ProcessingRepository as R,ProcessingImport as I};
use App\Modules\Inventory\StockRepository as S;
use App\Modules\Lookups\LookupRepository as L;
use App\Modules\Vendors\VendorRepository as V;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--submit-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM processing_receipts');usleep(150000);try{echo R::submitReceipt((int)$argv[3]);DB::pdo()->commit();}catch(HttpException $e){DB::pdo()->rollBack();echo 'blocked:'.$e->status;}exit;}
$stamp=bin2hex(random_bytes(6));$orders=$receipts=$approvals=$users=$roles=$sessions=[];$warehouse=$vendor=0;
$paper=function(string $entity,int $id)use($stamp){return DB::insert('attachments',['entity_type'=>$entity,'entity_id'=>$id,'disk'=>'local','path'=>'processing-fixture-'.$stamp.'.pdf','original_name'=>'Fictional processing paper.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>Auth::id()]);};
$reason='Fictional processor inspection and handover test';
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['approver'=>['inventory.processing.view'=>'all','inventory.processing.approve'=>'all','inventory.view_costs'=>'all','inventory.view'=>'all','materials.view'=>'all','vendors.view'=>'all'],'reader'=>['inventory.processing.view'=>'assigned','inventory.processing.export'=>'assigned','inventory.view'=>'assigned','materials.view'=>'all','vendors.view'=>'all'],'outsider'=>['inventory.processing.view'=>'all','inventory.processing.export'=>'all','inventory.view'=>'assigned','materials.view'=>'all','vendors.view'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'Processing fixture '.$kind,'slug'=>'processing-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$uid=DB::insert('users',['name'=>'Fictional processing '.$kind,'username'=>'processing-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$uid;[$ss,$tt]=sessionFor($uid);$sessions[]=$ss;$actors[$kind]=[$uid,$ss,$tt];}
 $act($admin);$warehouse=L::save('warehouses',['name'=>'Fictional processing store '.$stamp,'manager_user_id'=>$actors['reader'][0]]);
 $materials=DB::all('SELECT m.id,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.is_active=1 AND m.deleted_at IS NULL AND m.unit_id=(SELECT unit_id FROM materials WHERE is_active=1 AND deleted_at IS NULL GROUP BY unit_id HAVING COUNT(*)>=2 LIMIT 1) LIMIT 2');[$source,$target]=$materials;
 DB::transaction(function()use($source,$target,$warehouse){S::receive((int)$source['id'],$warehouse,'10','2.00','grn',999993,$warehouse);S::receive((int)$target['id'],$warehouse,'2','3.00','grn',999992,$warehouse);DB::insert('stock_movements',['material_id'=>$source['id'],'warehouse_id'=>$warehouse,'type'=>'reservation','qty'=>'0','reserved_delta'=>'2','source_type'=>'processing_fixture','source_id'=>$warehouse,'moved_by'=>Auth::id()]);DB::run('UPDATE stock_balances SET reserved=2 WHERE warehouse_id=? AND material_id=?',[$warehouse,$source['id']]);});
 $vendor=V::save(['code'=>'PROCESSOR-'.$stamp,'name'=>'Fictional painting processor '.$stamp,'category'=>'Services','commercial_register_no'=>'CR-'.$stamp,'tax_card_no'=>'TAX-'.$stamp,'payment_terms_days'=>30]);V::setApproved($vendor,true,$reason);
 $input=['warehouse_id'=>$warehouse,'vendor_id'=>$vendor,'process'=>'painting','date'=>date('Y-m-d'),'due_at'=>date('Y-m-d',strtotime('+7 days')),'reference'=>'PAINT-FICTIONAL-01','notes'=>$reason];
 $make=function(array $d)use(&$orders){$id=R::save($d);$orders[]=$id;return $id;};$send=function(int $id)use(&$approvals){$a=R::submit($id);$approvals[]=$a;return $a;};$receive=function(int $o,int $l,array $d)use(&$receipts){$id=R::saveReceipt($o,$l,$d);$receipts[]=$id;return $id;};$request=function(int $c)use(&$approvals){$a=R::submitReceipt($c);$approvals[]=$a;return $a;};$approve=function(int $a)use($act,$actors,$admin){$act($actors['approver'][0]);Approval::decide($a,'approve');$act($admin);};$balance=fn($m)=>DB::one('SELECT * FROM stock_balances WHERE warehouse_id=? AND material_id=?',[$warehouse,$m]);
 rejects(fn()=>$make($input+['status'=>'sent']),422,'Dispatch state cannot be injected');$o=$make($input);$l=R::saveLine($o,['material_id'=>$source['id'],'target_material_id'=>$target['id'],'qty'=>'9','cost_limit'=>'10']);$paper('processing_order',$o);rejects(fn()=>$send($o),409,'Processing dispatch protects project reservations');R::saveLine($o,['material_id'=>$source['id'],'target_material_id'=>$target['id'],'qty'=>'6','cost_limit'=>'10'],$l,$reason);
 $same=R::saveLine($o,['material_id'=>$target['id'],'target_material_id'=>$target['id'],'qty'=>'1','cost_limit'=>'0']);
 $empty=$make($input);rejects(fn()=>$send($empty),422,'Dispatch requires signed evidence');$a=$send($o);$act($actors['approver'][0]);check(R::find($o)!==null,'Approver sees independently scoped processor order');$act($admin);rejects(fn()=>Approval::decide($a,'approve'),403,'Dispatch requester cannot self approve');check($balance($source['id'])['on_hand']==='10.000','Pending dispatch creates no stock movement');rejects(fn()=>R::save($input,$o,$reason),409,'Pending dispatch terms locked');rejects(fn()=>R::lockDocuments($o),409,'Pending dispatch papers locked');
 DB::transaction(fn()=>S::receive((int)$source['id'],$warehouse,'2','4.00','grn',999991,$warehouse));$act($actors['approver'][0]);rejects(fn()=>Approval::decide($a,'approve'),409,'Changed moving average blocks stale dispatch approval');$act($admin);Approval::cancel($a,$reason);$a=$send($o);$pre=$balance($source['id']);DB::run('UPDATE stock_balances SET on_hand=3 WHERE warehouse_id=? AND material_id=?',[$warehouse,$target['id']]);$act($actors['approver'][0]);rejects(fn()=>Approval::decide($a,'approve'),409,'Later dispatch line integrity failure blocks approval');$act($admin);check($balance($source['id'])===$pre && R::find($o)['status']==='pending' && DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed multi-line dispatch rolls back earlier stock and approval');DB::run('UPDATE stock_balances SET on_hand=2 WHERE warehouse_id=? AND material_id=?',[$warehouse,$target['id']]);$approve($a);check(R::find($o)['status']==='sent' && $balance($source['id'])['on_hand']==='6.000' && $balance($source['id'])['reserved']==='2.000','Approved dispatch posts available stock once and keeps reservations');check($balance($target['id'])['on_hand']==='1.000','Multi-line dispatch also supports same-SKU processing');rejects(fn()=>$send($o),409,'Dispatched order cannot replay');rejects(fn()=>R::delete($o,$reason),409,'Dispatched history cannot delete');
 $rin=['date'=>date('Y-m-d'),'qty'=>'2','scrap_qty'=>'1','cost'=>'4','notes'=>$reason];$c=$receive($o,$l,$rin);rejects(fn()=>$request($c),422,'Return requires its own signed inspection evidence');$paper('processing_receipt',$c);$a=$request($c);check($balance($target['id'])['on_hand']==='1.000','Pending return creates no receipt stock');rejects(fn()=>R::lockDocuments($c,true),409,'Pending return papers locked');rejects(fn()=>R::saveReceipt($o,$l,$rin,$c,$reason),409,'Pending return quantities locked');DB::run('UPDATE stock_balances SET on_hand=99 WHERE warehouse_id=? AND material_id=?',[$warehouse,$target['id']]);$act($actors['approver'][0]);rejects(fn()=>Approval::decide($a,'approve'),409,'Return refuses a damaged target stock cache');$act($admin);check(R::receipt($c)['status']==='pending' && R::totals($l)['received']==='0.000' && DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed converted return preserves processor custody and approval atomically');DB::run('UPDATE stock_balances SET on_hand=1 WHERE warehouse_id=? AND material_id=?',[$warehouse,$target['id']]);$approve($a);$posted=R::receipt($c);check($posted['unit_cost']==='4.33' && $posted['scrap_value']==='2.33','Return capitalizes exact original stock cost plus charge and records scrap value');check($balance($target['id'])['on_hand']==='3.000' && $balance($target['id'])['avg_cost']==='3.89','Converted SKU receives weighted average and physical accepted units only');check(R::lines($o)[0]['outstanding']==='3.000','Partial receipt and scrap reduce processor custody exactly');rejects(fn()=>$receive($o,$l,array_replace($rin,['qty'=>'4','scrap_qty'=>'0','cost'=>'0'])),409,'Cannot return more than processor custody');rejects(fn()=>$receive($o,$l,array_replace($rin,['qty'=>'1','scrap_qty'=>'0','cost'=>'7'])),409,'Processing charges cannot exceed agreed line limit');rejects(fn()=>$receive($o,$l,array_replace($rin,['qty'=>'0','scrap_qty'=>'1','cost'=>'1'])),422,'Scrap-only batches cannot capitalize charges into zero stock');
 $race=[];foreach([1,2] as $n){$rc=$receive($o,$l,array_replace($rin,['qty'=>'3','scrap_qty'=>'0','cost'=>'6']));$paper('processing_receipt',$rc);$race[]=$rc;}
 $workers=[];foreach($race as $rc){$pipes=[];$p=proc_open([PHP_BINARY,__FILE__,'--submit-worker',(string)$admin,(string)$rc],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$p,$pipes];}$results=[];foreach($workers as [$p,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($p)===0 && $err==='','Competing return submission worker clean');}check(count(array_filter($results,fn($v)=>$v==='blocked:409'))===1,'Current locks permit only one competing processor remainder claim');foreach($results as $v)if(ctype_digit($v)){$approvals[]=(int)$v;$approve((int)$v);}check(R::totals($l)['charged']==='10.00','Partial processing fees respect exact cumulative line cost');
 $sameReceipt=$receive($o,$same,array_replace($rin,['qty'=>'1','scrap_qty'=>'0','cost'=>'0']));$paper('processing_receipt',$sameReceipt);$approve($request($sameReceipt));check(R::find($o)['status']==='completed','Order completes only when every dispatched line is returned or scrapped');rejects(fn()=>$request($sameReceipt),409,'Posted return cannot replay');
 check(S::reconciliation()===[],'Processing movement cache reconciles to immutable ledger');check((int)DB::value("SELECT COUNT(*) FROM budget_consumption WHERE source_type LIKE 'processing%' ")===0,'Warehouse processing creates no duplicate project budget allocation');
 // Overdue reminder recipients must independently see store, vendor and both SKUs.
 $alarm=$make(array_replace($input,['due_at'=>date('Y-m-d')]));$al=R::saveLine($alarm,['material_id'=>$source['id'],'target_material_id'=>$source['id'],'qty'=>'1','cost_limit'=>'0']);$paper('processing_order',$alarm);$approve($send($alarm));DB::update('processing_orders',['due_at'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$alarm]);$items=array_values(array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$alarm));check(count($items)===1 && in_array($actors['reader'][0],$items[0]['recipients'],true) && !in_array($actors['outsider'][0],$items[0]['recipients'],true),'Overdue processing reminder respects independent store recipient scope');Alarms::scan();$n=(int)DB::value("SELECT COUNT(*) FROM notifications WHERE entity_type='processing_order' AND entity_id=?",[$alarm]);Alarms::scan();check((int)DB::value("SELECT COUNT(*) FROM notifications WHERE entity_type='processing_order' AND entity_id=?",[$alarm])===$n,'Overdue processing reminder deduplicates');
 $act($actors['reader'][0]);check(R::find($o)!==null && !isset(R::lines($o)[0]['unit_cost']),'Assigned storekeeper sees material quantities without valuation');[$code,$body]=http('/external-processing/'.$o,$actors['reader'][1]);check($code===200 && !str_contains($body,'Agreed cost limit'),'Order detail hides independent processing costs');[$code,$body]=http('/processing-returns/'.$c,$actors['reader'][1]);check($code===200 && !str_contains($body,'Processing charge'),'Return detail hides independent processing costs');$act($actors['outsider'][0]);check(R::find($o)===null,'Independent inventory scope denies otherwise all processing scope');$act($admin);
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='materials.view'",[$actors['reader'][0]]);$act($actors['reader'][0]);check(R::find($o)===null,'Material deny protects source and converted SKU document');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$actors['reader'][0]]);
 $draft=$make($input);$row=['order_number'=>R::find($draft)['number'],'material_code'=>DB::value('SELECT code FROM materials WHERE id=?',[$source['id']]),'target_material_code'=>DB::value('SELECT code FROM materials WHERE id=?',[$target['id']]),'qty'=>'1','cost_limit'=>'2'];$ctx=[];check(I::validate($row,$ctx)===[] && R::lines($draft)===[],'Processing import preview performs no writes');check(I::validate($row,$ctx)!==[],'Duplicate import source rejected');rejects(fn()=>DB::transaction(function()use($row){$ctx=[];I::save($row,$ctx);I::save(array_replace($row,['material_code'=>'UNKNOWN-'.$row['material_code']]),$ctx);}),422,'Invalid later import row rolls back earlier line');check(R::lines($draft)===[],'Processing import is atomic');$dl=R::saveLine($draft,['material_id'=>$source['id'],'target_material_id'=>$target['id'],'qty'=>'1','cost_limit'=>'2']);
 $editDraft=$receive($alarm,$al,array_replace($rin,['qty'=>'0.500','scrap_qty'=>'0','cost'=>'0']));
 foreach(['/external-processing','/external-processing/create','/external-processing/'.$o,'/external-processing/'.$draft.'/edit','/external-processing/'.$draft.'/lines/create','/external-processing/'.$draft.'/lines/'.$dl.'/edit','/processing-returns/'.$c,'/processing-returns/'.$editDraft.'/edit','/external-processing/'.$alarm.'/lines/'.$al.'/receive','/import/processing_material_pairs'] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Warning:') && labelledControls($body,$url)>0,'Labelled processing page '.$url);}
 foreach(['processing_orders','processing_order_lines','processing_receipts'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>100,'Processing export '.$list.' '.$format);}
 foreach(['/external-processing/'.$o.'/pdf','/processing-returns/'.$c.'/pdf'] as $url){[$status,$body]=http($url,$actors['reader'][1]);check($status===200 && str_starts_with($body,'%PDF'),'Scoped unpriced processing paper '.$url);}
 foreach([false,true] as $child){[$q,$params]=R::searchVisibility($child);$rows=DB::all('SELECT entity_id FROM search_index WHERE entity_type=? AND ('.$q.')',[$child?'processing_receipt':'processing_order',...$params]);check(count($rows)>0,'Scoped processing global search query '.($child?'returns':'orders'));}
 check(http('/external-processing/'.$draft.'/submit',$sid,[])[0]===403,'Dispatch requires CSRF');check(!str_contains(json_encode(Menu::build()),'External processing'),'Processing stays inside Warehouse stock sidebar parent');
 $ac=$receive($alarm,$al,array_replace($rin,['qty'=>'0','scrap_qty'=>'1','cost'=>'0']));$paper('processing_receipt',$ac);$approve($request($ac));check(R::receipt($ac)['unit_cost']===null && R::receipt($ac)['status']==='posted','All-scrap batch accounts for custody without invented incoming valuation');check(count(array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$alarm))===0,'Complete return resolves overdue processing condition');Alarms::scan();
 echo "All external processing checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);
 foreach($orders as $id){foreach(['attachments','search_index','notifications'] as $t)DB::run("DELETE FROM `$t` WHERE entity_type='processing_order' AND entity_id=?",[$id]);DB::update('processing_orders',['approval_id'=>null],'id=?',[$id]);}
 foreach($receipts as $id){foreach(['attachments','search_index','notifications'] as $t)DB::run("DELETE FROM `$t` WHERE entity_type='processing_receipt' AND entity_id=?",[$id]);DB::run('DELETE FROM processing_receipts WHERE id=?',[$id]);}
 foreach($orders as $id){DB::run('DELETE FROM processing_order_lines WHERE order_id=?',[$id]);DB::run('DELETE FROM processing_orders WHERE id=?',[$id]);}
 foreach($approvals as $a){$title=DB::value('SELECT title FROM approvals WHERE id=?',[$a]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$title.'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$title.'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a]);DB::run('DELETE FROM approvals WHERE id=?',[$a]);}
 if($warehouse){DB::run('DELETE FROM stock_movements WHERE warehouse_id=?',[$warehouse]);DB::run('DELETE FROM stock_balances WHERE warehouse_id=?',[$warehouse]);DB::run('DELETE FROM warehouses WHERE id=?',[$warehouse]);}if($vendor){DB::run("DELETE FROM search_index WHERE entity_type='vendor' AND entity_id=?",[$vendor]);DB::run('DELETE FROM vendors WHERE id=?',[$vendor]);}
 foreach($users as $id){DB::run('DELETE FROM user_permissions WHERE user_id=?',[$id]);DB::run('DELETE FROM notifications WHERE user_id=?',[$id]);DB::run('DELETE FROM users WHERE id=?',[$id]);}foreach($roles as $id){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$id]);DB::run('DELETE FROM roles WHERE id=?',[$id]);}foreach($sessions as $id){session_id($id);App::startSession();session_destroy();}ob_end_flush();
}
