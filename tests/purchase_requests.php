<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/purchase_requests.php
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


use App\Modules\Purchasing\PurchaseRequestRepository as R;
use App\Modules\Mto\MtoRepository as M;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Budgets\BudgetRepository as B;
use App\Modules\Inventory\{StockRepository as S,ReservationRepository as Reservation};
use App\Modules\Lookups\LookupRepository as L;
use App\Core\{Auth,Permission,Approval,Importer};
Router::load();
if (($argv[1]??'')==='--submit-worker') {
 $_SESSION=['user_id'=>(int)$argv[2]];DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM purchase_requests');usleep(200000);
 try {R::submit((int)$argv[3]);DB::pdo()->commit();echo 'submitted';}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;
}
$stamp=bin2hex(random_bytes(6));$users=$roles=$sessions=$projects=$clients=$warehouses=$requests=$mtoIds=$budgets=[];
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$paper=function(int $id)use($stamp){DB::insert('attachments',['entity_type'=>'purchase_request','entity_id'=>$id,'disk'=>'local','path'=>'pr-fixture-'.$stamp.'.pdf','original_name'=>'Fictional request.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>Auth::id()]);};
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['approver'=>['purchases.pr.approve'=>'all','projects.budget.consume'=>'all'],'checker'=>['purchases.pr.view'=>'all','purchases.pr.check'=>'all','inventory.view'=>'assigned','inventory.reserve'=>'assigned','inventory.release'=>'assigned','materials.view'=>'all','technical.mto.view'=>'all'],'reader'=>['purchases.pr.view'=>'all','purchases.pr.export'=>'own'],'editor'=>['purchases.pr.view'=>'all','purchases.pr.edit'=>'all','projects.budget.view'=>'all'],'outsider'=>['purchases.pr.view'=>'assigned','purchases.pr.export'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'PR fixture '.$kind,'slug'=>'pr-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'PR fixture '.$kind,'username'=>'pr-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$s,$t]=sessionFor($u);$sessions[]=$s;$actors[$kind]=[$s,$t,$u];}
 $act($admin);$warehouse=L::save('warehouses',['name'=>'PR fixture warehouse '.$stamp,'manager_user_id'=>$actors['checker'][2]]);$warehouses[]=$warehouse;$outside=L::save('warehouses',['name'=>'Outside PR fixture '.$stamp,'manager_user_id'=>$admin]);$warehouses[]=$outside;
 $material=DB::one('SELECT m.id,m.code,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.is_active=1 AND m.deleted_at IS NULL LIMIT 1');check((bool)$material,'Active material exists');
 $client=ClientRepository::save(['code'=>'PR-C-'.$stamp,'name'=>'PR client '.$stamp,'type'=>'contractor']);$clients[]=$client;
 $project=P::save(['code'=>'PR-P-'.$stamp,'name'=>'PR project '.$stamp,'client_id'=>$client,'project_manager_id'=>$admin,'stage'=>'mto','status'=>'active']);$projects[]=$project;
 $budget=B::create(['project_id'=>$project,'notes'=>'PR fixture budget']);$budgets[]=$budget;
 $bl=B::saveLine($budget,['category'=>'aluminium','material_id'=>$material['id'],'description'=>'PR fixture allocation','qty'=>'10','unit'=>$material['unit'],'amount'=>'100','warn_pct'=>'80']);DB::update('project_budgets',['status'=>'approved'],'id=?',[$budget]);
 $m=M::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14']);$mtoIds[]=$m;$ml=M::saveLine($m,['section'=>'OTHER','material_id'=>$material['id'],'description'=>'PR requested fixture material','unit'=>$material['unit'],'qty'=>'10','required_date'=>date('Y-m-d',strtotime('+7 days')),'budget_line_id'=>$bl]);
 $header=['mto_id'=>$m,'date'=>date('Y-m-d'),'notes'=>'PR request fixture '.$stamp];
 rejects(fn()=>R::create($header),409,'Unapproved MTO cannot create request');DB::update('mtos',['status'=>'approved'],'id=?',[$m]);
 [$status]=http('/purchase-requests',$sid,$header);check($status===403,'Purchase request CSRF protection');
 rejects(fn()=>R::create($header+['status'=>'approved']),422,'Forged workflow state blocked');rejects(fn()=>R::create(array_replace($header,['date'=>date('Y-m-d',strtotime('+1 day'))])),422,'Future request date blocked');
 $id=R::create($header);$requests[]=$id;$line=R::rawLines($id)[0];check($line['requested_qty']==='10.000' && (int)$line['mto_item_id']===$ml && $line['estimated_unit_cost']===null,'Copied MTO quantity and provenance with unknown estimate');rejects(fn()=>R::create($header),409,'One active request per MTO series prevents duplicate demand');rejects(fn()=>R::submit($id),409,'Stock check required before submission');
 rejects(fn()=>R::updateLine($id,(int)$line['id'],['requested_qty'=>'10.001','budget_line_id'=>$bl],'Attempt increasing demand beyond the approved takeoff'),422,'Requested quantity capped by approved MTO');rejects(fn()=>R::updateLine($id,(int)$line['id'],['requested_qty'=>'1.0001','budget_line_id'=>$bl],'Attempt unsupported quantity precision'),422,'Quantity precision enforced');rejects(fn()=>R::updateLine($id,(int)$line['id'],['requested_qty'=>'10','budget_line_id'=>$bl,'ordering_qty'=>'1'],'Attempt injecting stock calculation'),422,'Derived ordering quantity blocked');
 R::updateLine($id,(int)$line['id'],['requested_qty'=>'10','budget_line_id'=>$bl,'estimated_unit_cost'=>'2.35'],'Set estimated costs in the approved costing basis');
 $act($actors['editor'][2]);R::updateLine($id,(int)$line['id'],['requested_qty'=>'10','budget_line_id'=>$bl],'Revise quantities while retaining restricted cost estimate');check(R::rawLines($id)[0]['estimated_unit_cost']==='2.35','Non-price editor preserves stored estimate');rejects(fn()=>R::updateLine($id,(int)$line['id'],['requested_qty'=>'10','budget_line_id'=>$bl,'estimated_unit_cost'=>'0'],'Attempt injecting zero through restricted price field'),403,'Zero estimate injection still requires cost permission');$act($admin);
 [$status]=http('/purchase-requests/'.$id,$actors['outsider'][0]);check($status===404,'Assigned request visibility enforced');[$status,$body]=http('/lists/purchase_requests/data?draw=1&start=0&length=100',$actors['outsider'][0]);check($status===200 && !str_contains($body,R::find($id)['number']),'Assigned list hides unassigned requests');[$status,$body]=http('/search?q='.rawurlencode(R::find($id)['number']),$actors['outsider'][0]);check($status===200 && !str_contains($body,'/purchase-requests/'.$id.'"'),'Search respects request scope');
 $act($admin);$menu=Menu::build();$entries=array_merge(...array_column($menu,'items'));check(!in_array('purchase_requests.index',array_column($entries,'route'),true),'Purchasing has no duplicate sidebar entry when Warehouse stock is accessible');$act($actors['reader'][2]);$entries=array_merge(...array_column(Menu::build(),'items'));check(in_array('purchase_requests.index',array_column($entries,'route'),true),'Purchase-only user retains one reachable sidebar fallback');$act($admin);
 DB::transaction(fn()=>S::receive((int)$material['id'],$warehouse,'4',null,'grn',999997,$id));
 $act($actors['checker'][2]);$preview=R::stockPreview($id,$warehouse);check($preview[0]['suggested_stock_qty']==='4.000' && !isset($preview[0]['estimated_unit_cost']),'Stock preview respects availability and hides costs');rejects(fn()=>R::checkStock($id,$outside,[$line['id']=>'0'],'Check a warehouse outside the current assignment'),404,'Checker warehouse scope enforced');rejects(fn()=>R::checkStock($id,$warehouse,[$line['id']=>'5'],'Attempt reserving more stock than the warehouse holds'),409,'Stock shortage rejects whole check');check(R::find($id)['status']==='draft','Failed stock check rolls back request state');
 R::checkStock($id,$warehouse,[$line['id']=>'4'],'Reserve warehouse material against the approved takeoff');$l=R::rawLines($id)[0];check($l['stock_qty']==='4.000' && $l['ordering_qty']==='6.000','Stock coverage reduces quantity to purchase');$reservation=(int)DB::value('SELECT id FROM stock_reservations WHERE mto_item_id=? AND warehouse_id=?',[$ml,$warehouse]);rejects(fn()=>Reservation::release($reservation,'Attempt changing an allocation after request stock check'),409,'Checked request prevents allocation drift');
 [$status,$body]=http('/purchase-requests/'.$id,$actors['checker'][0]);check($status===200 && !str_contains($body,'Estimated unit cost') && !str_contains($body,'Estimated budget amount'),'Warehouse request detail hides prices');[$status]=http('/purchase-requests/'.$id.'/lines/'.$line['id'].'/edit',$actors['checker'][0]);check($status===403,'Warehouse checker cannot edit commercial line estimates');
 $act($admin);rejects(fn()=>R::submit($id),422,'Required request evidence enforced');$paper($id);$approval=R::submit($id);check(R::find($id)['status']==='pending','Submission starts supply chain approval');$c=DB::one("SELECT * FROM budget_consumption WHERE source_type='pr' AND source_id=? AND deleted_at IS NULL",[$id]);check($c['committed_qty']==='10.000' && $c['committed_amount']==='23.50','Submission commits full resource demand in budget costing basis');rejects(fn()=>Approval::decide($approval,'approve'),403,'Requester cannot self-approve');rejects(fn()=>R::updateLine($id,(int)$line['id'],['requested_qty'=>'1'],'Attempt editing an estimate under approval'),409,'Pending quantities and costs freeze');rejects(fn()=>R::lockDocuments($id),409,'Pending request evidence freezes');
 $act($actors['approver'][2]);Approval::decide($approval,'reject','Revise the estimate before accepting this purchase');$act($admin);check(R::find($id)['status']==='checked' && B::usage($bl)['qty']==='0.000','Rejection retains stock check and releases commitments');$approval=R::submit($id);Approval::cancel($approval,'Withdraw approval to verify supplier specifications');check(B::usage($bl)['qty']==='0.000','Withdrawal releases budget capacity');$approval=R::submit($id);$act($actors['approver'][2]);DB::update('stock_reservations',['qty'=>'3'],'id=?',[$reservation]);rejects(fn()=>Approval::decide($approval,'approve'),409,'Final approval repeats authoritative stock coverage check');check(DB::value('SELECT status FROM approvals WHERE id=?',[$approval])==='pending','Stale coverage cannot finalize approval');DB::update('stock_reservations',['qty'=>'4'],'id=?',[$reservation]);Approval::decide($approval,'approve');$act($admin);check(R::find($id)['status']==='approved' && B::usage($bl)['qty']==='10.000','Approval retains one stable commitment without double counting');rejects(fn()=>R::delete($id,'Attempt deleting an approved purchasing paper'),409,'Approved request cannot be deleted');
 foreach(['purchase_requests','purchase_request_items'] as $list){foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>70,'Request export '.$list.' '.$format);}}[$status,$body]=http('/lists/purchase_request_items/export?format=csv',$actors['reader'][0]);check($status===200 && !str_contains($body,R::find($id)['number']) && !str_contains($body,'Estimated cost'),'Export intersects own scope and cost authority');
 [$status]=http('/purchase-requests/'.$id,$actors['approver'][0]);check($status===403,'Approval authority grants no direct request access');
 R::cancel($id,'Cancel unused purchasing demand and release budget');check(R::find($id)['status']==='cancelled' && B::usage($bl)['qty']==='0.000','Cancellation releases commitments');check(DB::value('SELECT reserved FROM stock_balances WHERE warehouse_id=?',[$warehouse])==='4.000','Cancellation preserves separate MTO allocations');Reservation::release($reservation,'Release unused MTO stock after cancelling procurement');
 $replacement=R::create($header);$requests[]=$replacement;$rl=R::rawLines($replacement)[0];R::updateLine($replacement,(int)$rl['id'],['requested_qty'=>'10','budget_line_id'=>$bl,'estimated_unit_cost'=>'12'],'Estimate exceeds current approved budget capacity');R::checkStock($replacement,$warehouse,[$rl['id']=>'0'],'Purchase full demand without using this warehouse stock');$paper($replacement);rejects(fn()=>R::submit($replacement),409,'Budget amount overrun blocks approval submission');check(R::find($replacement)['status']==='checked' && B::usage($bl)['qty']==='0.000','Blocked submission leaves no partial commitments or pending approval');check((int)DB::value('SELECT COUNT(*) FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL',[$bl])===1,'Blocked source retains A2 attempt after rollback');R::cancel($replacement,'Cancel over-budget demand pending a revised estimate');check((int)DB::value('SELECT COUNT(*) FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL',[$bl])===0,'Cancellation clears obsolete blocked attempt');
 $editable=R::create($header);$requests[]=$editable;$el=R::rawLines($editable)[0];$def=Importer::definition('purchase_request_lines');$row=['request_number'=>R::find($editable)['number'],'line_no'=>$el['line_no'],'requested_qty'=>'6','budget_line_id'=>$bl,'estimated_unit_cost'=>'2','reason'=>'Import reviewed purchasing estimate for fixture'];check(Importer::validate($def,[2=>$row])===[] && Importer::commit($def,[2=>$row])['created']===1 && R::rawLines($editable)[0]['requested_qty']==='6.000','Imports update existing draft quantities and estimates');check(R::find($editable)['status']==='draft' && !DB::value("SELECT id FROM budget_consumption WHERE source_type='pr' AND source_id=? AND deleted_at IS NULL",[$editable]),'Imports cannot post budget or stock checks');
 rejects(fn()=>Importer::commit($def,[2=>array_replace($row,['requested_qty'=>'5']),3=>array_replace($row,['line_no'=>'999999'])]),422,'Invalid later import row rolls back earlier line update');check(R::rawLines($editable)[0]['requested_qty']==='6.000','Atomic import preserves original quantities after failure');check(Importer::validate($def,[2=>array_replace($row,['budget_line_id'=>'999999'])])!==[],'Preview rejects inaccessible budget allocation');
 $otherM=M::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14']);$mtoIds[]=$otherM;$otherMl=M::saveLine($otherM,['section'=>'OTHER','material_id'=>$material['id'],'description'=>'Competing purchasing demand','unit'=>$material['unit'],'qty'=>'6','required_date'=>date('Y-m-d',strtotime('+8 days')),'budget_line_id'=>$bl]);$extraMl=M::saveLine($otherM,['section'=>'OTHER','material_id'=>$material['id'],'description'=>'Second rollback fixture line','unit'=>$material['unit'],'qty'=>'6','required_date'=>date('Y-m-d',strtotime('+8 days')),'budget_line_id'=>$bl]);DB::update('mtos',['status'=>'approved'],'id=?',[$otherM]);$competitor=R::create(['mto_id'=>$otherM,'date'=>date('Y-m-d')]);$requests[]=$competitor;$cl=R::rawLines($competitor)[0];R::updateLine($competitor,(int)$cl['id'],['requested_qty'=>'6','budget_line_id'=>$bl,'estimated_unit_cost'=>'2'],'Set competing request cost for concurrency check');
 $extra=R::rawLines($competitor)[1];R::updateLine($competitor,(int)$extra['id'],['requested_qty'=>'6','budget_line_id'=>$bl,'estimated_unit_cost'=>'2'],'Set second allocation for rollback verification');rejects(fn()=>R::checkStock($competitor,$warehouse,[$cl['id']=>'3',$extra['id']=>'3'],'Reserve competing lines that cannot both fit warehouse stock'),409,'Later stock shortage rolls back earlier line reservation');check(!DB::value('SELECT id FROM stock_reservations WHERE mto_item_id IN(?,?) AND qty>0',[$otherMl,$extraMl]),'Failed multi-line check preserves all allocations');R::checkStock($competitor,$warehouse,[$cl['id']=>'0',$extra['id']=>'0'],'Check both lines without warehouse stock coverage');$paper($competitor);rejects(fn()=>R::submit($competitor),409,'Later budget limit failure rolls back earlier commitment');check(!DB::value("SELECT id FROM budget_consumption WHERE source_type='pr' AND source_id=? AND deleted_at IS NULL",[$competitor]),'Failed multi-line submission posts no partial budget');R::updateLine($competitor,(int)$extra['id'],['requested_qty'=>'0','budget_line_id'=>$bl,'estimated_unit_cost'=>'2'],'Exclude second line to keep request within budget');check(!DB::value('SELECT id FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL',[$bl]),'Revised failed allocation clears stale blocked attempt');
 foreach([[$editable,$el],[$competitor,$cl]] as [$ri,$li]){R::checkStock($ri,$warehouse,array_fill_keys(array_column(R::rawLines($ri),'id'),'0'),'Check zero stock coverage for concurrent requests');if($ri!==$competitor)$paper($ri);}
 $workers=$pipesList=[];foreach([$editable,$competitor] as $ri){$workers[]=proc_open(['php',__FILE__,'--submit-worker',(string)$admin,(string)$ri],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$pipesList[]=$pipes;}$results=[];foreach($workers as $i=>$worker){fclose($pipesList[$i][0]);$results[]=trim(stream_get_contents($pipesList[$i][1]));$error=stream_get_contents($pipesList[$i][2]);fclose($pipesList[$i][1]);fclose($pipesList[$i][2]);check(proc_close($worker)===0 && $error==='','Concurrent request worker finishes cleanly');}sort($results);check($results===['409','submitted'] && B::usage($bl)['qty']==='6.000','Competing six-unit requests against ten budget allow one');
 $pending=R::find($editable)['status']==='pending'?$editable:$competitor;$a=(int)R::find($pending)['approval_id'];$source=(int)R::find($pending)['mto_id'];DB::update('mtos',['is_current'=>0],'id=?',[$source]);$act($actors['approver'][2]);rejects(fn()=>Approval::decide($a,'approve'),409,'Stale MTO revision blocks final approval atomically');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed finalization preserves pending approval');$act($admin);Approval::cancel($a,'Withdraw stale takeoff demand before requesting revision');check(B::usage($bl)['qty']==='0.000','Stale revision withdrawal releases budget');DB::update('mtos',['is_current'=>1],'id=?',[$source]);
 foreach(['/purchase-requests','/purchase-requests/create','/purchase-requests/'.$editable,'/purchase-requests/'.$editable.'/edit','/purchase-requests/'.$editable.'/lines/'.$el['id'].'/edit','/purchase-requests/'.$editable.'/stock-check?warehouse_id='.$warehouse,'/import/purchase_request_lines'] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Fatal error'),'Request page '.$url);labelledControls($body,$url);}
 $act($admin);$pr=P::find($project);P::save(array_replace($pr,['status'=>'on_hold']),$project);rejects(fn()=>R::checkStock($editable,$warehouse,[$el['id']=>'0'],'Attempt checking stock for a paused project'),409,'Paused project cannot progress purchasing');R::cancel($editable,'Cancel unused purchasing request on paused project');check(R::find($editable)['status']==='cancelled','Paused project may cancel unused purchasing demand');check(S::reconciliation()===[],'Purchasing allocations reconcile to immutable stock ledger');
 echo "All purchase request checks passed.\n";
} finally {
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();
 foreach($requests as $ri){foreach(DB::all('SELECT id,title FROM approvals WHERE entity_type=? AND entity_id=?',['purchase_request',$ri]) as $a){DB::update('purchase_requests',['approval_id'=>null],'id=?',[$ri]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]);DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]);}DB::run("DELETE FROM budget_consumption WHERE source_type='pr' AND source_id=?",[$ri]);DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['purchase_request',$ri]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['purchase_request',$ri]);DB::run('DELETE FROM purchase_request_items WHERE request_id=?',[$ri]);DB::run('DELETE FROM purchase_requests WHERE id=?',[$ri]);}
 foreach($warehouses as $w){DB::run('DELETE FROM stock_movements WHERE warehouse_id=?',[$w]);foreach(DB::all('SELECT id FROM stock_reservations WHERE warehouse_id=?',[$w]) as $sr)DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['stock_reservation',$sr['id']]);DB::run('DELETE FROM stock_reservations WHERE warehouse_id=?',[$w]);DB::run('DELETE FROM stock_balances WHERE warehouse_id=?',[$w]);DB::run('DELETE FROM warehouses WHERE id=?',[$w]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',[\App\Modules\Lookups\LookupDefinition::entity('warehouses'),$w]);}
 foreach($mtoIds as $m){DB::run('DELETE FROM mto_items WHERE mto_id=?',[$m]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['mto',$m]);DB::run('DELETE FROM mtos WHERE id=?',[$m]);}
 foreach($budgets as $b){DB::run('DELETE FROM budget_blocks WHERE budget_line_id IN(SELECT id FROM budget_lines WHERE budget_id=?)',[$b]);DB::run('DELETE FROM budget_lines WHERE budget_id=?',[$b]);DB::run('DELETE FROM project_budgets WHERE id=?',[$b]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_budget',$b]);}
 foreach($projects as $p){DB::run('DELETE FROM mto_series WHERE project_id=?',[$p]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]);DB::run('DELETE FROM projects WHERE id=?',[$p]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$p]);}foreach($clients as $c){DB::run('DELETE FROM clients WHERE id=?',[$c]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]);}foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}DB::run('DELETE FROM number_sequences WHERE seq_key=? AND scope LIKE ?',['mto','%'.$stamp.'%']);foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
