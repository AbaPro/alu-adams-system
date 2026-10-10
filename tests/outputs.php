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
    session_id('outputs-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Outputs\OutputRepository as R;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Products\{ProductRepository as Product, ProductImport};
use App\Modules\Materials\MaterialRepository as Material;
use App\Modules\Vendors\VendorRepository;
use App\Modules\Lookups\LookupRepository;
use App\Core\{Importer, ListQuery};
Router::load();
if (($argv[1] ?? '')==='--resize-worker') {
    $_SESSION=['user_id'=>(int)$argv[2]];
    DB::transaction(function () use ($argv) {
        $row=R::find((int)$argv[3]); $input=array_intersect_key($row,R::fields()); $input['qty']=(int)$argv[4];
        echo "READY\n"; ob_flush(); flush(); fgets(STDIN);
        R::save($input,(int)$argv[3],'Concurrent quantity revision fixture.');
    });
    echo "DONE\n"; ob_end_flush(); exit;
}
$stamp=bin2hex(random_bytes(6)); $users=$roles=$sessions=$projects=$clients=$products=$materials=$vendors=$lookups=$uploads=$paths=[];
try {
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$sid,$token]=sessionFor($admin); $sessions[]=$sid;
    $itemPerm=['projects.items.view'=>'assigned','projects.items.create'=>'assigned','projects.items.edit'=>'assigned','projects.items.delete'=>'assigned','projects.items.import'=>'assigned','projects.items.export'=>'assigned','projects.view'=>'assigned','products.view'=>'all','materials.view'=>'all'];
    foreach (['pm'=>$itemPerm,'other'=>['projects.items.view'=>'assigned','projects.items.export'=>'assigned'],'viewer'=>['projects.items.view'=>'all'],'no_materials'=>['projects.items.view'=>'all','projects.items.export'=>'all','products.view'=>'all'],'no_product'=>['projects.items.view'=>'all','projects.items.export'=>'all','materials.view'=>'all'],'denied'=>[]] as $kind=>$grants) {
        $role=DB::insert('roles',['name'=>'Outputs test ' . $kind,'slug'=>'outputs-test-' . $kind . '-' . $stamp]); $roles[]=$role;
        foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $user=DB::insert('users',['name'=>'Outputs test ' . $kind,'username'=>'outputs-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$user;
        [$s,$t]=sessionFor($user); $sessions[]=$s; $actors[$kind]=[$s,$t,$user];
    }
    $_SESSION=['user_id'=>$admin];
    $client=ClientRepository::save(['code'=>'OU-C-' . $stamp,'name'=>'Output client ' . $stamp,'type'=>'contractor']); $clients[]=$client;
    $project=P::save(['code'=>'OU-P-' . $stamp,'name'=>'Output project ' . $stamp,'client_id'=>$client,'project_manager_id'=>$actors['pm'][2],'status'=>'active','stage'=>'estimation']); $projects[]=$project;
    $otherProject=P::save(['code'=>'OU-OTHER-' . $stamp,'name'=>'Other output project','client_id'=>$client,'project_manager_id'=>$admin,'status'=>'active','stage'=>'estimation']); $projects[]=$otherProject;
    $zone=P::saveChild($project,'zones',['code'=>'B01','name'=>'Building 1']); $otherZone=P::saveChild($otherProject,'zones',['code'=>'B01','name'=>'Other building']);
    $system=LookupRepository::save('systems',['name'=>'Output system ' . $stamp]); $lookups[]=['systems',$system];
    $productBase=['code'=>'OU-T-' . $stamp,'name'=>'Output window ' . $stamp,'category'=>'window','system_id'=>$system]; $product=Product::save($productBase); $products[]=$product;
    $vendor=VendorRepository::save(['code'=>'OU-V-' . $stamp,'name'=>'Output vendor ' . $stamp,'category'=>'Other','commercial_register_no'=>'0123','tax_card_no'=>'0456','payment_terms_days'=>0]); $vendors[]=$vendor;
    $cat=(int)DB::value('SELECT id FROM material_categories WHERE deleted_at IS NULL LIMIT 1'); $unit=(int)DB::value('SELECT id FROM units WHERE deleted_at IS NULL LIMIT 1');
    $expected=['fixed'=>['2.125','6.375'],'width_m'=>['1.200','3.600'],'height_m'=>['1.500','4.500'],'perimeter_m'=>['5.400','16.200'],'area_m2'=>['1.800','5.400']];
    foreach ($expected as $basis=>$values) {
        $m=Material::save(['code'=>'OU-M-' . $basis . '-' . $stamp,'name'=>'Output material ' . $basis . '-' . $stamp,'category_id'=>$cat,'unit_id'=>$unit,'default_vendor_id'=>$vendor,'is_active'=>1,'min_stock'=>0,'reorder_qty'=>0,'last_price'=>'98765.43','price_unit'=>'per_unit']); $materials[]=$m;
        $boms[$basis]=Product::saveBom($product,['material_id'=>$m,'qty_per_unit'=>$basis==='fixed' ? '2.125' : '1','quantity_basis'=>$basis]);
    }
    rejects(fn()=>Product::saveBom($product,['material_id'=>$materials[0],'qty_per_unit'=>'1','quantity_basis'=>'eval(width)']),422,'BOM basis restricts formulas to supported dimensions');
    $plan=['project_id'=>$project,'zone_id'=>$zone,'product_id'=>$product,'item_code'=>'TYPE 103','description'=>'Output window fixture','width_mm'=>'1200','height_mm'=>'1500','qty'=>3,'notes'=>'Output fixture ' . $stamp];
    [$status]=http('/project-outputs',$sid,$plan); check($status===403,'Output creation requires CSRF');
    [$status]=http('/project-outputs',$actors['pm'][0],$plan+['_token'=>$actors['pm'][1]]); $id=(int)DB::value('SELECT id FROM project_items WHERE project_id=? AND item_code=?',[$project,'TYPE 103']); check($status===302 && $id,'Assigned PM creates output and units');
    $r=R::find($id); check($r['area_m2']==='1.800' && $r['total_area_m2']==='5.400' && count(R::units($id))===3,'Area and whole physical piece count calculated');
    $pdf=tempnam('/tmp','output-doc-'); $uploads[]=$pdf; $mpdf=new \Mpdf\Mpdf(['tempDir'=>BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Output drawing fixture</p>'); file_put_contents($pdf,$mpdf->Output('','S'));
    [$status]=http('/files/upload',$actors['pm'][0],['_token'=>$actors['pm'][1],'entity_type'=>'project_item','entity_id'=>$id,'category'=>'drawing','files[0]'=>new CURLFile($pdf,'application/pdf','output-drawing.pdf')],true);
    $file=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=?',['project_item',$id]); if ($file) { $paths[]=[$file['disk'],$file['path']]; } check($status===302 && $file,'Output drawing uploaded through scoped Storage');
    [$status]=http('/files/' . $file['id'],$actors['other'][0]); check($status===404,'Unassigned actor cannot download output drawing');
    [$status]=http('/files/' . $file['id'],$actors['viewer'][0]); check($status===200,'Output-only viewer can read drawing');
    $units=R::units($id); $codes=array_column($units,'unit_code'); check(count(array_unique($codes))===3 && str_contains($codes[0],'OU') && str_contains($codes[0],'B01') && str_contains($codes[0],'-I' . $id . '-001'),'Unit identities contain project/zone/item and unique item ID');
    [$status,$body]=http('/search?q=' . urlencode($codes[0]),$sid); check($status===200 && str_contains($body,$codes[0]),'Permanent physical unit identity is searchable');
    [$status,$body]=http('/search?q=' . urlencode($codes[0]),$actors['other'][0]); check($status===200 && !str_contains($body,'href="' . route('outputs.unit',['id'=>$units[0]['id']]) . '"'),'Global unit search applies live scope');
    foreach (R::estimate($r) as $b) { check([$b['estimated_per_piece'],$b['estimated_total']]===$expected[$b['quantity_basis']],'BOM estimate for ' . $b['quantity_basis']); }
    foreach (['qty'=>'1.5','width_mm'=>'0','height_mm'=>'1.0001','zone_id'=>$otherZone,'status'=>'ready','area_m2'=>'999'] as $key=>$bad) { [$status]=http('/project-outputs',$sid,array_replace($plan,[$key=>$bad,'item_code'=>'INVALID-' . $key,'_token'=>$token])); check($status===422,'Invalid or forged output field rejected: ' . $key); }
    [$status]=http('/project-outputs',$sid,$plan+['_token'=>$token]); check($status===422,'Same zone/item duplicate rejected');
    $general=R::save(array_replace($plan,['zone_id'=>null])); check($general!==$id,'Same type may exist in a different zone');
    foreach (['/project-outputs/' . $id,'/project-outputs/' . $id . '/edit','/project-outputs/create?project_id=' . $project,'/output-units/' . $units[0]['id'],'/output-estimates','/projects/' . $project,'/products/' . $product . '/bom/' . $boms['width_m'] . '/edit'] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:') && !str_contains($body,'Fatal error'),'Output views rendered: ' . $path); labelledControls($body,$path); }
    [$status]=http('/project-outputs/' . $id,$actors['other'][0]); check($status===404,'Unassigned actor cannot see output');
    [$status]=http('/output-units/' . $units[0]['id'],$actors['other'][0]); check($status===404,'Unassigned actor cannot see unit');
    [$status]=http('/project-outputs/' . $id,$actors['viewer'][0],$plan+['_token'=>$actors['viewer'][1],'reason'=>'Attempt editing a read-only output']); check($status===403,'Read-only actor cannot edit outputs');
    [$status]=http('/project-outputs',$actors['pm'][0],array_replace($plan,['project_id'=>$otherProject,'zone_id'=>$otherZone,'_token'=>$actors['pm'][1]])); check($status===404,'Create scope follows project assignment');
    [$status]=http('/project-outputs/' . $id,$sid,array_replace($plan,['project_id'=>$otherProject,'zone_id'=>$otherZone,'_token'=>$token,'reason'=>'Attempt moving a physical output'])); check($status===409,'Output project identity cannot move');
    R::save(array_replace($plan,['qty'=>2]),$id,'Reduce planned quantity before fabrication.'); check(count(R::units($id))===2 && DB::value('SELECT deleted_at FROM project_item_units WHERE id=?',[$units[2]['id']]),'Quantity reduction retires highest planned serial');
    R::save(array_replace($plan,['qty'=>3]),$id,'Restore planned quantity after site review.'); $resized=R::units($id); check(array_column($resized,'serial')===[1,2,4] && $resized[0]['unit_code']===$codes[0],'Retired serials never reused and retained codes unchanged');
    $projectRow=P::find($project); P::save(array_replace($projectRow,['code'=>'OU-RENAMED-' . $stamp]),$project); P::saveChild($project,'zones',['code'=>'B02','name'=>'Renamed zone'], $zone,'Zone renamed after layout review.');
    check(array_column(R::units($id),'unit_code')===array_column($resized,'unit_code'),'Project and zone renames preserve unit identities');
    $precision=R::save(array_replace($plan,['item_code'=>'TINY','width_mm'=>'1','height_mm'=>'400','qty'=>3])); check(R::find($precision)['area_m2']==='0.000' && R::find($precision)['total_area_m2']==='0.001','Total area uses unrounded per-piece dimensions');
    $row=array_replace($plan,['project_id'=>'OU-RENAMED-' . $stamp,'zone_id'=>'B02','product_id'=>$productBase['code'],'item_code'=>'IMPORTED']); $def=Importer::definition('project_items'); check(Importer::validate($def,[2=>$row])===[] && Importer::commit($def,[2=>$row])['created']===1,'Output imports resolve project/zone/product and generate units');
    rejects(fn()=>Importer::commit($def,[2=>array_replace($row,['item_code'=>'ROLLBACK']),3=>array_replace($row,['item_code'=>'INVALID','qty'=>'1.5'])]),422,'Output import fails atomically'); check(!DB::value('SELECT id FROM project_items WHERE project_id=? AND item_code=?',[$project,'ROLLBACK']),'Atomic import leaves no partial items or units');
    foreach (['project_items','project_item_units','output_estimates'] as $list) {
        [$status,$body]=http('/lists/' . $list . '/data?draw=1&start=0&length=20&f[item_id]=' . $id,$sid); $data=json_decode($body,true); check($status===200 && !empty($data['data']),'Output data list ' . $list);
        if ($list==='output_estimates') { $by=[]; foreach ($data['data'] as $b) { $by[strip_tags($b['quantity_basis'])]=strip_tags($b['estimated_total']); } check(isset($by['Area in square metres']) && bccomp(str_replace(',','',$by['Area in square metres']),'5.400',3)===0,'List SQL estimates agree with BCMath totals'); }
        [$status,$body]=http('/lists/' . $list . '/data?draw=1&start=0&length=20',$actors['other'][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'Assigned list excludes unrelated outputs: ' . $list);
        foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/' . $list . '/export?format=' . $format . '&f[item_id]=' . $id,$sid); check($status===200 && strlen($body)>60 && !str_contains($body,'98765.43'),'Scoped output export ' . $list . ' ' . $format); }
    }
    foreach (['no_materials','no_product'] as $actor) { [$status,$body]=http('/project-outputs/' . $id,$actors[$actor][0]); check($status===200 && !str_contains($body,'OU-M-') && !str_contains($body,'98765.43'),'Estimate detail respects ' . $actor); [$status,$body]=http('/lists/output_estimates/data?draw=1&start=0&length=20',$actors[$actor][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'Estimate list respects ' . $actor); }
    [$status,$body]=http('/project-outputs',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('outputs.index') . '"'),'Output-only sidebar fallback');
    $menus=array_merge(...array_column(Menu::build(),'items')); check(!array_filter($menus,fn($i)=>$i['route']==='outputs.index'),'Outputs remains inside Projects navigation');
    rejects(fn()=>P::deleteChild($project,'zones',$zone,'Try deleting an output zone.'),409,'Live outputs protect zone deletion'); rejects(fn()=>Product::delete($product,'Try deleting an output product.'),409,'Live outputs protect product deletion'); rejects(fn()=>P::delete($project,'Try deleting an output project.'),409,'Live outputs protect project deletion');
    foreach ([4,5] as $qty) { $workers[]=proc_open(['php',__FILE__,'--resize-worker',(string)$admin,(string)$id,(string)$qty],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes); $workerPipes[]=$pipes; }
    foreach ($workerPipes as $pipes) { check(trim(fgets($pipes[1]))==='READY','Quantity worker establishes an earlier database snapshot'); }
    foreach ($workers as $n=>$worker) { fwrite($workerPipes[$n][0],"GO\n"); fclose($workerPipes[$n][0]); $out=stream_get_contents($workerPipes[$n][1]); $error=stream_get_contents($workerPipes[$n][2]); fclose($workerPipes[$n][1]); fclose($workerPipes[$n][2]); check(proc_close($worker)===0 && trim($out)==='DONE' && $error==='','Quantity worker commits without serial collision'); }
    $raced=R::units($id); check(count($raced)===5 && array_column($raced,'serial')===[1,2,4,5,6],'Current locked reads allocate new serials across stale snapshots');
    DB::update('project_item_units',['status'=>'cutting'],'id=?',[$resized[0]['id']]);
    rejects(fn()=>R::save($plan,$id,'Try changing fabricated dimensions.'),409,'Production tracking freezes output edits'); rejects(fn()=>R::delete($id,'Try deleting tracked physical units.'),409,'Production tracking prevents deletion'); check(R::editable($id)===null,'Tracked outputs disable editable documents'); [$status]=http('/files/' . $file['id'] . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt removing a tracked drawing']); check($status===403,'Tracked outputs protect document removal');
    DB::update('project_item_units',['status'=>'planned','label_printed_at'=>date('Y-m-d H:i:s')],'id=?',[$resized[0]['id']]); rejects(fn()=>R::save($plan,$id,'Try editing an already labelled piece.'),409,'Printed labels freeze outputs'); DB::update('project_item_units',['label_printed_at'=>null],'id=?',[$resized[0]['id']]);
    R::delete($general,'Remove unused planned general-zone output.'); check(R::find($general)===null && !DB::value('SELECT id FROM project_item_units WHERE project_item_id=? AND deleted_at IS NULL',[$general]),'Delete soft-retires output and all units');
    $r=P::find($project); P::save(array_replace($r,['status'=>'on_hold']),$project); rejects(fn()=>R::save(array_replace($plan,['item_code'=>'HELD'])),409,'On-hold project blocks output creation'); P::save(array_replace($r,['status'=>'active','project_manager_id'=>$actors['other'][2]]),$project);
    [$status]=http('/project-outputs/' . $id,$actors['pm'][0]); check($status===404,'Reassignment revokes prior manager output access'); [$status]=http('/project-outputs/' . $id,$actors['other'][0]); check($status===200,'New manager gains assigned output access');
    echo "All output checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($projects as $p) { foreach (DB::all('SELECT id FROM project_items WHERE project_id=?',[$p]) as $r) { foreach (DB::all('SELECT id FROM project_item_units WHERE project_item_id=?',[$r['id']]) as $u) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item_unit',$u['id']]); } DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['project_item',$r['id']]); DB::run('DELETE FROM project_item_units WHERE project_item_id=?',[$r['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item',$r['id']]); } DB::run('DELETE FROM project_items WHERE project_id=?',[$p]); DB::run('DELETE FROM project_zones WHERE project_id=?',[$p]); DB::run('DELETE FROM project_members WHERE project_id=?',[$p]); DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$p]); DB::run('DELETE FROM projects WHERE id=?',[$p]); }
    foreach ($products as $p) { DB::run('DELETE FROM product_bom WHERE product_id=?',[$p]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['product',$p]); DB::run('DELETE FROM products WHERE id=?',[$p]); }
    foreach ($materials as $m) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['material',$m]); DB::run('DELETE FROM material_vendors WHERE material_id=?',[$m]); DB::run('DELETE FROM materials WHERE id=?',[$m]); }
    foreach ($vendors as $v) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['vendor',$v]); DB::run('DELETE FROM vendors WHERE id=?',[$v]); }
    foreach ($lookups as [$table,$id]) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',[$table,$id]); DB::run("DELETE FROM `$table` WHERE id=?",[$id]); }
    foreach ($clients as $c) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]); DB::run('DELETE FROM clients WHERE id=?',[$c]); }
    foreach ($users as $u) { DB::run('DELETE FROM users WHERE id=?',[$u]); } foreach ($roles as $r) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]); DB::run('DELETE FROM roles WHERE id=?',[$r]); }
    foreach ($paths as [$disk,$path]) { Storage::disk($disk)->delete($path); } foreach ($uploads as $path) { if (is_file($path)) { unlink($path); } }
    foreach ($sessions as $s) { session_id($s); App::startSession(); session_destroy(); } ob_end_flush();
}
