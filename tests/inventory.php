<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/inventory.php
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
    session_id('inventory-test-' . bin2hex(random_bytes(12)));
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


use App\Modules\Inventory\{StockRepository as S,OpeningRepository as O,ReservationRepository as R};
use App\Modules\Mto\MtoRepository as Mto;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Lookups\LookupRepository as L;
use App\Core\{Auth,Permission,Approval,Importer};
Router::load();
if(($argv[1]??'')==='--reserve-worker'){$_SESSION=['user_id'=>(int)$argv[2]];DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM stock_balances');usleep(200000);try{R::set((int)$argv[3],(int)$argv[4],'6','Concurrent allocation for inventory fixture');DB::pdo()->commit();echo 'reserved';}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;}
$stamp=bin2hex(random_bytes(6));$users=$roles=$sessions=$projects=$clients=$warehouses=[];
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['approver'=>['inventory.opening.approve'=>'all'],'manager'=>['inventory.view'=>'assigned','inventory.export'=>'assigned','inventory.opening.view'=>'assigned','inventory.opening.edit'=>'assigned','inventory.reserve'=>'assigned','inventory.release'=>'assigned','materials.view'=>'all','technical.mto.view'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'Inventory fixture '.$kind,'slug'=>'inventory-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'Inventory fixture '.$kind,'username'=>'inventory-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$s,$t]=sessionFor($u);$sessions[]=$s;$actors[$kind]=[$s,$t,$u];}
 $act($admin);$warehouse=L::save('warehouses',['name'=>'Inventory fixture '.$stamp,'manager_user_id'=>$actors['manager'][2]]);$warehouses[]=$warehouse;$other=L::save('warehouses',['name'=>'Other inventory fixture '.$stamp,'manager_user_id'=>$admin]);$warehouses[]=$other;$material=DB::one('SELECT m.id,m.code,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.is_active=1 AND m.deleted_at IS NULL LIMIT 1');check((bool)$material,'Active material fixture exists');
 $header=['warehouse_id'=>$warehouse,'date'=>date('Y-m-d'),'reference'=>'Inventory opening '.$stamp];[$status]=http('/warehouse-stock/openings',$sid,$header);check($status===403,'Opening CSRF protection');$opening=O::save($header);rejects(fn()=>O::save($header+['status'=>'posted']),422,'Forged posting state rejected');rejects(fn()=>O::save(array_replace($header,['date'=>date('Y-m-d',strtotime('+1 day'))])),422,'Future count date rejected');$line=O::saveLine($opening,['material_id'=>$material['id'],'qty'=>'10','unit_cost'=>'2']);check(!DB::value('SELECT id FROM stock_balances WHERE warehouse_id=?',[$warehouse]),'Draft counts do not change stock');rejects(fn()=>O::saveLine($opening,['material_id'=>$material['id'],'qty'=>'3']),422,'Duplicate counted material rejected');rejects(fn()=>O::submit($opening),422,'Count evidence required before review');
 DB::insert('attachments',['entity_type'=>'stock_opening','entity_id'=>$opening,'disk'=>'local','path'=>'inventory-fixture-'.$stamp.'.pdf','original_name'=>'Fixture count.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>$admin]);$a=O::submit($opening);rejects(fn()=>Approval::decide($a,'approve'),403,'Opening requester cannot approve');rejects(fn()=>O::saveLine($opening,['material_id'=>$material['id'],'qty'=>'4']),409,'Pending counted quantities lock');rejects(fn()=>O::lockDocuments($opening),409,'Pending evidence locks');$act($actors['approver'][2]);Approval::decide($a,'reject','Please verify the count paper before posting');$act($admin);check(O::find($opening)['status']==='draft','Rejection restores draft without posting');$a=O::submit($opening);Approval::cancel($a,'Withdraw the count to verify its warehouse');check(O::find($opening)['status']==='draft','Withdrawal restores draft');$a=O::submit($opening);$act($actors['approver'][2]);Approval::decide($a,'approve');$act($admin);$balance=DB::one('SELECT * FROM stock_balances WHERE warehouse_id=?',[$warehouse]);check($balance['on_hand']==='10.000' && $balance['available']==='10.000' && $balance['avg_cost']==='2.00','Approval atomically posts opening ledger and balance');rejects(fn()=>O::delete($opening,'Attempt removing an opening already posted'),409,'Posted opening cannot be deleted');DB::transaction(fn()=>S::receive((int)$material['id'],$warehouse,'10','2','opening',$opening,$line));check(DB::value('SELECT COUNT(*) FROM stock_movements WHERE warehouse_id=?',[$warehouse])===1,'Receipt replay is idempotent');rejects(fn()=>DB::transaction(fn()=>S::receive((int)$material['id'],$warehouse,'11','2','opening',$opening,$line)),409,'Changed replay payload rejected');
 $dup=O::save(array_replace($header,['reference'=>'Duplicate opening '.$stamp]));O::saveLine($dup,['material_id'=>$material['id'],'qty'=>'7']);DB::insert('attachments',['entity_type'=>'stock_opening','entity_id'=>$dup,'disk'=>'local','path'=>'inventory-fixture-'.$stamp.'.pdf','original_name'=>'Fixture.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('b',64),'uploaded_by'=>$admin]);$a=O::submit($dup);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($a,'approve'),409,'Second opening cannot reset initialized stock');$act($admin);check(DB::value('SELECT on_hand FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='10.000','Rejected duplicate posting preserves balance');
 $client=ClientRepository::save(['code'=>'IN-C-'.$stamp,'name'=>'Inventory client '.$stamp,'type'=>'contractor']);$clients[]=$client;$mtoLines=[];
 foreach([1,2] as $i){$project=P::save(['code'=>'IN-P-'.$stamp.'-'.$i,'name'=>'Inventory project '.$stamp.' '.$i,'client_id'=>$client,'project_manager_id'=>$admin,'stage'=>'mto','status'=>'active']);$projects[]=$project;$m=Mto::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14']);$ml=Mto::saveLine($m,['section'=>'OTHER','material_id'=>$material['id'],'description'=>'Inventory reservation fixture','unit'=>$material['unit'],'qty'=>'10','required_date'=>date('Y-m-d',strtotime('+7 days'))]);rejects(fn()=>R::set($ml,$warehouse,'1','Attempt allocating from an unapproved takeoff'),409,'Unapproved MTO cannot reserve');DB::update('mtos',['status'=>'approved'],'id=?',[$m]);$mtoLines[]=$ml;}
 $workers=$workerPipes=[];foreach($mtoLines as $ml){$workers[]=proc_open(['php',__FILE__,'--reserve-worker',(string)$admin,(string)$ml,(string)$warehouse],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workerPipes[]=$pipes;}$results=[];foreach($workers as $i=>$worker){fclose($workerPipes[$i][0]);$results[]=trim(stream_get_contents($workerPipes[$i][1]));$errors=stream_get_contents($workerPipes[$i][2]);fclose($workerPipes[$i][1]);fclose($workerPipes[$i][2]);check(proc_close($worker)===0 && $errors==='','Reservation worker finishes cleanly');}sort($results);check($results===['409','reserved'],'Competing six-unit reservations against ten stock allow exactly one');$reservation=DB::one('SELECT * FROM stock_reservations WHERE warehouse_id=? AND qty>0',[$warehouse]);$ml=(int)$reservation['mto_item_id'];$rid=(int)$reservation['id'];check(DB::value('SELECT available FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='4.000','Available quantity excludes reservations');$moves=(int)DB::value('SELECT COUNT(*) FROM stock_movements WHERE warehouse_id=?',[$warehouse]);R::set($ml,$warehouse,'6','Idempotent reservation quantity replay');check(DB::value('SELECT COUNT(*) FROM stock_movements WHERE warehouse_id=?',[$warehouse])===$moves,'Reservation replay adds no duplicate ledger movement');rejects(fn()=>R::set($ml,$warehouse,'11','Attempt allocation over approved quantity'),409,'Reservations cannot exceed approved line');R::release($rid,'Release unused materials after site planning changed');check(DB::value('SELECT available FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='10.000','Release restores available without changing on-hand');R::release($rid,'Repeat release to verify stable quantity');check(DB::value('SELECT reserved FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='0.000','Repeated release cannot produce negative reserved stock');
 DB::transaction(fn()=>S::receive((int)$material['id'],$warehouse,'2','4','grn',999999,(int)$opening));check(DB::value('SELECT avg_cost FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='2.33','Weighted receipt cost uses exact decimal arithmetic');check(S::reconciliation()===[],'Cached balances reconcile to immutable ledger');
 foreach(['/warehouse-stock','/warehouse-stock/openings','/warehouse-stock/openings/'.$opening,'/warehouse-stock/reservations','/warehouse-stock/reservations/create','/warehouse-stock/reservations/'.$rid,'/warehouse-stock/movements'] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Fatal error'),'Inventory page '.$url);labelledControls($body,$url);}
 [$status,$body]=http('/warehouse-stock/openings/'.$opening,$actors['manager'][0]);check($status===200 && !str_contains($body,'Unit cost'),'Warehouse staff cannot see costs');$outside=O::save(array_replace($header,['warehouse_id'=>$other,'reference'=>'Other opening '.$stamp]));[$status]=http('/warehouse-stock/openings/'.$outside,$actors['manager'][0]);check($status===404,'Assigned warehouse scope enforced');[$status,$body]=http('/lists/stock_balances/export?format=csv',$actors['manager'][0]);check($status===200 && !str_contains($body,'Average cost'),'Staff stock export hides costs');
 foreach(['stock_balances','stock_movements','stock_openings','stock_reservations','stock_opening_items'] as $list){foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>70,'Inventory export '.$list.' '.$format);}}
 $draft=O::save(array_replace($header,['warehouse_id'=>$other,'reference'=>'Import opening '.$stamp]));$def=Importer::definition('stock_opening_items');$row=['opening_id'=>$draft,'material_id'=>$material['code'],'qty'=>'5'];check(Importer::validate($def,[2=>$row])===[] && Importer::commit($def,[2=>$row])['created']===1,'Opening line imports create draft counts only');check(!DB::value('SELECT id FROM stock_balances WHERE warehouse_id=?',[$other]),'Imports never post stock');rejects(fn()=>L::delete('warehouses',$warehouse,'Attempt deleting a warehouse with stock records'),409,'Ledger references protect warehouse deletion');
 DB::transaction(fn()=>S::receive((int)$material['id'],$other,'10',null,'grn',999998,$opening));R::set($ml,$warehouse,'4','Allocate four units before checking cross-store limits');rejects(fn()=>R::set($ml,$other,'7','Attempt overallocating across two warehouses'),409,'Combined warehouse reservations cannot exceed approved demand');check(DB::value('SELECT avg_cost FROM stock_balances WHERE warehouse_id=?',[$other])===null,'Unknown costs remain unknown instead of zero');$pr=P::find((int)$reservation['project_id']);P::save(array_replace($pr,['status'=>'on_hold']),(int)$pr['id']);rejects(fn()=>R::set($ml,$warehouse,'5','Attempt additional allocation to paused project'),409,'Paused project cannot take more stock');R::release($rid,'Release allocated stock from paused project safely');check(DB::value('SELECT reserved FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='0.000','Paused project may release unused stock');check(S::reconciliation()===[],'Reservation changes reconcile across warehouses');
 $existingMaterial=DB::one('SELECT * FROM materials WHERE id=?',[$material['id']]);$differentUnit=DB::value('SELECT id FROM units WHERE id<>? AND deleted_at IS NULL LIMIT 1',[$existingMaterial['unit_id']]);check((bool)$differentUnit,'Alternative unit fixture exists');rejects(fn()=>\App\Modules\Materials\MaterialRepository::save(array_replace($existingMaterial,['unit_id'=>$differentUnit]),(int)$material['id'],'Attempt reinterpreting existing warehouse quantities'),409,'Stock unit cannot change after ledger posting');check(DB::value('SELECT unit_id FROM materials WHERE id=?',[$material['id']])===$existingMaterial['unit_id'],'Rejected unit change preserves material');
 $act($admin);P::save(array_replace($pr,['status'=>'active']),(int)$pr['id']);DB::update('mto_items',['unit'=>'STALE-UNIT'],'id=?',[$ml]);rejects(fn()=>R::set($ml,$warehouse,'1','Attempt allocating a stale takeoff quantity unit'),409,'Stale MTO unit cannot allocate stock');DB::update('mto_items',['unit'=>$material['unit']],'id=?',[$ml]);
 echo "All inventory checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();foreach($warehouses as $w){DB::run('DELETE FROM stock_movements WHERE warehouse_id=?',[$w]);foreach(DB::all('SELECT id FROM stock_reservations WHERE warehouse_id=?',[$w]) as $sr)DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['stock_reservation',$sr['id']]);DB::run('DELETE FROM stock_reservations WHERE warehouse_id=?',[$w]);DB::run('DELETE FROM stock_balances WHERE warehouse_id=?',[$w]);foreach(DB::all('SELECT id FROM stock_openings WHERE warehouse_id=?',[$w]) as $r){DB::update('stock_openings',['approval_id'=>null],'id=?',[$r['id']]);foreach(DB::all('SELECT id,title FROM approvals WHERE entity_type=? AND entity_id=?',['stock_opening',$r['id']]) as $a){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]);DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]);}foreach(['attachments','search_index'] as $t)DB::run("DELETE FROM `$t` WHERE entity_type=? AND entity_id=?",['stock_opening',$r['id']]);DB::run('DELETE FROM stock_opening_items WHERE opening_id=?',[$r['id']]);}DB::run('DELETE FROM stock_openings WHERE warehouse_id=?',[$w]);DB::run('DELETE FROM warehouses WHERE id=?',[$w]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',[\App\Modules\Lookups\LookupDefinition::entity('warehouses'),$w]);}
 foreach($projects as $p){foreach(DB::all('SELECT id FROM mtos WHERE project_id=?',[$p]) as $m){DB::run('DELETE FROM mto_items WHERE mto_id=?',[$m['id']]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['mto',$m['id']]);}DB::run('DELETE FROM mtos WHERE project_id=?',[$p]);DB::run('DELETE FROM mto_series WHERE project_id=?',[$p]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]);DB::run('DELETE FROM projects WHERE id=?',[$p]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$p]);}foreach($clients as $c){DB::run('DELETE FROM clients WHERE id=?',[$c]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]);}foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}DB::run('DELETE FROM number_sequences WHERE seq_key=? AND scope LIKE ?',['mto','%'.$stamp.'%']);foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
