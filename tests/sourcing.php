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


use App\Modules\Sourcing\{RfqRepository as R,QuoteRepository as Q,QuoteImport as I};
use App\Modules\Purchasing\PurchaseRequestRepository as PR;
use App\Modules\Mto\MtoRepository as M;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Vendors\VendorRepository as V;
use App\Core\{Auth,Permission,Approval,Importer,Audit};
Router::load();
if(($argv[1]??'')==='--revise-worker'){$_SESSION=['user_id'=>(int)$argv[2]];DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM vendor_quotations');usleep(200000);try{$new=Q::revise((int)$argv[3],'Concurrent fictional supplier revision review');DB::pdo()->commit();echo 'created:'.$new;}catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;}
$stamp=bin2hex(random_bytes(6));$roles=$users=$sessions=$vendors=$rfqs=$quotes=[];$project=$client=$mto=$pr=0;
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$paper=function(string $entity,int $id)use($stamp){DB::insert('attachments',['entity_type'=>$entity,'entity_id'=>$id,'disk'=>'local','path'=>'sourcing-fixture-'.$stamp.'.pdf','original_name'=>'Fictional sourcing paper.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>Auth::id()]);};
$reason='Fictional sourcing fixture reason for reviewed changes';
try{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;
 foreach(['approver'=>['purchases.rfq.approve_late'=>'all'],'reader'=>['purchases.rfq.view'=>'all','purchases.rfq.export'=>'own','system.audit.view'=>'all'],'outsider'=>['purchases.rfq.view'=>'assigned','purchases.rfq.export'=>'all','purchases.rfq.view_prices'=>'all'],'writer'=>['purchases.rfq.view'=>'all','purchases.rfq.manage_quotes'=>'all'],'buyer'=>['purchases.rfq.view'=>'all','purchases.pr.view'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'RFQ fixture '.$kind,'slug'=>'rfq-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'RFQ fixture '.$kind,'username'=>'rfq-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$ss,$tt]=sessionFor($u);$sessions[]=$ss;$actors[$kind]=[$ss,$tt,$u];}
 $act($admin);$client=ClientRepository::save(['code'=>'RFQ-C-'.$stamp,'name'=>'RFQ client '.$stamp,'type'=>'contractor']);$project=P::save(['code'=>'RFQ-P-'.$stamp,'name'=>'RFQ project '.$stamp,'client_id'=>$client,'project_manager_id'=>$admin,'stage'=>'mto','status'=>'active']);
 $mat=DB::one('SELECT m.id,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.is_active=1 AND m.deleted_at IS NULL LIMIT 1');
 $mto=M::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'0']);$ml=M::saveLine($mto,['section'=>'OTHER','material_id'=>$mat['id'],'description'=>'Fictional supplier demand','unit'=>$mat['unit'],'qty'=>'10','required_date'=>date('Y-m-d',strtotime('+7 days'))]);DB::update('mtos',['status'=>'approved'],'id=?',[$mto]);
 $pr=PR::create(['mto_id'=>$mto,'date'=>date('Y-m-d')]);$prline=PR::rawLines($pr)[0];DB::update('purchase_requests',['status'=>'approved'],'id=?',[$pr]);DB::update('purchase_request_items',['stock_qty'=>'4','ordering_qty'=>'6'],'id=?',[$prline['id']]);
 for($i=0;$i<3;$i++){$v=V::save(['code'=>'RFQ-V'.$i.'-'.$stamp,'name'=>'Fictional RFQ supplier '.$i.' '.$stamp,'category'=>'Glass','commercial_register_no'=>'Fictional RFQ '.$stamp,'tax_card_no'=>'RFQ TAX '.$stamp,'payment_terms_days'=>30]);$vendors[]=$v;if($i<2)V::setApproved($v,true,$reason);}
 $input=['pr_id'=>$pr,'date'=>date('Y-m-d'),'response_due_at'=>date('Y-m-d',strtotime('+7 days')),'currency'=>'egp','notes'=>'RFQ fixture '.$stamp];
 rejects(fn()=>R::create($input+['status'=>'open']),422,'Workflow injection rejected');$id=R::create($input);$rfqs[]=$id;$f=R::lines($id)[0];check($f['qty']==='6.000' && (int)$f['pr_item_id']===(int)$prline['id'] && R::find($id)['currency']==='EGP','Only purchasing remainder copied with immutable provenance');rejects(fn()=>R::create($input),409,'One active RFQ per request');rejects(fn()=>R::addVendor($id,$vendors[2]),422,'Unapproved supplier cannot be invited');$inv=R::addVendor($id,$vendors[0]);$inv2=R::addVendor($id,$vendors[1]);rejects(fn()=>R::addVendor($id,$vendors[0]),409,'Duplicate supplier invitation rejected');rejects(fn()=>R::issue($id,$reason),422,'Issue evidence required');$paper('rfq',$id);V::setApproved($vendors[1],false,$reason);rejects(fn()=>R::issue($id,$reason),409,'Supplier approval repeated at issue');check(R::find($id)['status']==='draft' && R::vendors($id)[0]['sent_at']===null,'Failed issue rolls back every invitation');V::setApproved($vendors[1],true,$reason);R::issue($id,$reason);check(R::find($id)['sent_at']!==null,'Manual issuance uses server timestamp');rejects(fn()=>R::update($id,array_diff_key($input,['pr_id'=>1]),$reason),409,'Issued header and currency locked');rejects(fn()=>PR::cancel($pr,$reason),409,'Active RFQ protects its purchase request');rejects(fn()=>R::lockDocuments($id),409,'Issued evidence locked');
 [$status]=http('/rfqs/'.$id.'/select',$sid,['quote_id'=>1,'reason'=>$reason]);check($status===403,'RFQ selection CSRF protected');[$status,$body]=http('/rfqs/'.$id,$actors['outsider'][0]);check($status===404,'Assigned scope hides unassigned RFQ');[$status,$body]=http('/lists/rfqs/data?draw=1&length=100',$actors['outsider'][0]);check($status===200 && !str_contains($body,R::find($id)['number']),'Scoped RFQ list');
 $offer=['number'=>'Fictional response '.$stamp,'date'=>date('Y-m-d'),'valid_until'=>date('Y-m-d',strtotime('+30 days')),'delivery_days'=>7,'payment_terms'=>'30 days from delivery','discount'=>'1.00','vat_rate'=>'14','notes'=>'Fictional supplier terms'];$q=Q::create($id,$inv,$offer);$quotes[]=$q;$q2=Q::create($id,$inv2,array_replace($offer,['number'=>'Other offer '.$stamp,'discount'=>'0']));$quotes[]=$q2;
 rejects(fn()=>Q::saveLine($q,['rfq_item_id'=>$f['id'],'qty'=>'6.001','unit_price'=>'2.35'],$reason),422,'Offered quantity cannot exceed demand');rejects(fn()=>Q::saveLine($q,['rfq_item_id'=>$f['id'],'qty'=>'6','unit_price'=>'2.351'],$reason),422,'Price precision enforced');$line=Q::saveLine($q,['rfq_item_id'=>$f['id'],'qty'=>'6','unit_price'=>'2.35'],$reason);check(Q::raw($q)['subtotal']==='14.10' && Q::raw($q)['vat_amount']==='1.83' && Q::raw($q)['total']==='14.93','Exact quantity, discount and VAT rounding');rejects(fn()=>Q::submit($q),422,'Supplier paper required');$paper('supplier_quote',$q);Q::submit($q);check(Q::complete($q) && Q::raw($q)['status']==='submitted','Complete on-time response submitted');rejects(fn()=>Q::saveLine($q,['rfq_item_id'=>$f['id'],'qty'=>'5','unit_price'=>'2.35'],$reason),409,'Submitted lines freeze');rejects(fn()=>Q::lockDocuments($q),409,'Submitted evidence freezes');
 Q::saveLine($q2,['rfq_item_id'=>$f['id'],'qty'=>'3','unit_price'=>'1.00'],$reason);$paper('supplier_quote',$q2);Q::submit($q2);rejects(fn()=>R::select($id,$q2,$reason),409,'Partial offer cannot win full demand');
 $act($actors['writer'][2]);rejects(fn()=>Q::revise($q,$reason),403,'Non-price writer cannot revise prices');check(!isset(Q::find($q)['total']) && !isset(Q::lines($q)[0]['unit_price']),'Repository masks supplier costs');$act($admin);
 $file=(int)DB::value("SELECT id FROM attachments WHERE entity_type='supplier_quote' AND entity_id=? LIMIT 1",[$q]);[$status]=http('/files/'.$file,$actors['reader'][0]);check($status===403,'Supplier papers require independent price access');[$status]=http('/files/'.$file,$actors['outsider'][0]);check($status===404,'Price authority alone cannot read unassigned supplier papers');
 [$status,$body]=http('/rfqs/'.$id.'/comparison',$actors['reader'][0]);check($status===200 && !str_contains($body,'14.93') && !str_contains($body,'Total offered amount'),'Comparison masks restricted prices');[$status,$body]=http('/rfqs/'.$id.'/quotations/'.$q,$actors['reader'][0]);check($status===200 && !str_contains($body,'14.93'),'Price audit history redacted');[$status,$body]=http('/lists/supplier_quotations/data?draw=1&length=100',$actors['reader'][0]);check($status===200 && !str_contains($body,'14.93'),'List costs restricted');[$status,$body]=http('/lists/supplier_quotations/export?format=csv&f[rfq_id]='.$id,$actors['reader'][0]);check($status===200 && !str_contains($body,$offer['number']),'Export independently intersects own scope');
 $rev=Q::revise($q,$reason);$quotes[]=$rev;check(!Q::raw($q)['is_current'] && Q::raw($rev)['revision']==1,'Revision retains original submitted response');rejects(fn()=>R::select($id,$q,$reason),409,'Previous quotation cannot be selected');Q::delete($rev,$reason);check((bool)Q::raw($q)['is_current'],'Deleting unused revision restores previous response');$rev=Q::revise($q,$reason);$quotes[]=$rev;check(Q::raw($rev)['revision']==2,'Deleted revision numbers never reused');
 $row=['rfq_number'=>R::find($id)['number'],'vendor_code'=>V::find($vendors[0])['code'],'line_no'=>$f['line_no'],'qty'=>'6','unit_price'=>'3.00','reason'=>$reason];$ctx=[];check(I::validate($row,$ctx)===[],'Draft import preview authorized');rejects(fn()=>DB::transaction(function()use($row){$c=[];I::save($row,$c);I::save(array_replace($row,['qty'=>'99']),$c);}),422,'Invalid import line rolls back batch');check(Q::raw($rev)['subtotal']==='14.10','Import rollback preserves original totals');$ctx=[];I::save($row,$ctx);check(Q::raw($rev)['subtotal']==='18.00','Draft offer import updates current revision');
 $paper('supplier_quote',$rev);DB::update('rfqs',['response_due_at'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$id]);$late=Q::submit($rev,$reason);check($late!==null && Q::raw($rev)['status']==='pending_late','Late response enters independent approval');rejects(fn()=>Approval::decide($late,'approve'),403,'Late response requester cannot self-approve');rejects(fn()=>R::close($id,'closed',$reason),409,'Pending late response prevents orphaned closure');$requested=Q::raw($rev)['response_requested_at'];$act($actors['approver'][2]);check(R::find($id)===null,'Late approval authority does not grant record visibility');Approval::decide($late,'approve','Accept fictional late supplier delivery');$act($admin);check(Q::raw($rev)['received_at']===$requested && Q::raw($rev)['status']==='submitted','Late approval preserves actual request timestamp');
 V::setApproved($vendors[0],false,$reason);rejects(fn()=>R::select($id,$rev,$reason),409,'Selection repeats supplier approval');V::setApproved($vendors[0],true,$reason);DB::update('mtos',['is_current'=>0],'id=?',[$mto]);rejects(fn()=>R::select($id,$rev,$reason),409,'Stale MTO source cannot advance supplier selection');DB::update('mtos',['is_current'=>1],'id=?',[$mto]);R::select($id,$rev,$reason);check((int)R::find($id)['selected_quote_id']===$rev,'Explicit selection records exact quotation revision');rejects(fn()=>Q::revise($rev,$reason),409,'Selection freezes revisions');R::clearSelection($id,$reason);
 $workers=$pipesList=[];for($i=0;$i<2;$i++){$workers[]=proc_open([PHP_BINARY,__FILE__,'--revise-worker',(string)$admin,(string)$rev],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$pipesList[]=$pipes;}
 $results=[];foreach($workers as $i=>$worker){$out=stream_get_contents($pipesList[$i][1]);$err=stream_get_contents($pipesList[$i][2]);fclose($pipesList[$i][1]);fclose($pipesList[$i][2]);check(proc_close($worker)===0 && $err==='','Concurrent RFQ revision worker clean');$results[]=$out;if(str_starts_with($out,'created:')){$quoteForm=(int)substr($out,8);$quotes[]=$quoteForm;}}
 check(count(array_filter($results,fn($r)=>str_starts_with($r,'created:')))===1 && in_array('409',$results,true),'Competing revisions create exactly one current successor despite stale snapshots');
 foreach(['/rfqs','/rfqs/create','/rfqs/'.$id,'/rfqs/'.$id.'/comparison','/rfqs/'.$id.'/quotations/'.$quoteForm,'/rfqs/'.$id.'/quotations/'.$quoteForm.'/edit','/import/supplier_quote_lines'] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Fatal error'),'RFQ page '.$url);labelledControls($body,$url);}
 foreach(['rfqs','rfq_items','supplier_quotations','supplier_quotation_items'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format.'&f[rfq_id]='.$id,$sid);check($status===200 && strlen($body)>20,'Sourcing export '.$list.' '.$format);}
 $act($admin);$menu=Menu::build();$entries=array_merge(...array_column($menu,'items'));check(!in_array('rfqs.index',array_column($entries,'route'),true),'RFQs stay inside accessible purchasing parent');$act($actors['reader'][2]);$entries=array_merge(...array_column(Menu::build(),'items'));check(in_array('rfqs.index',array_column($entries,'route'),true),'RFQ-only user has one sidebar fallback');$act($admin);
 check((int)DB::value('SELECT COUNT(*) FROM budget_consumption c JOIN budget_lines l ON l.id=c.budget_line_id JOIN project_budgets b ON b.id=l.budget_id WHERE b.project_id=?',[$project])===0 && (int)DB::value('SELECT COUNT(*) FROM stock_movements WHERE project_id=?',[$project])===0,'RFQs never duplicate budget allocations or post stock');
 R::close($id,'closed',$reason);check(R::find($id)['status']==='closed','RFQ closed without purchasing or stock posting');$next=R::create($input);$rfqs[]=$next;$pending=R::addVendor($next,$vendors[0]);$paper('rfq',$next);R::issue($next,$reason);DB::update('rfqs',['response_due_at'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$next]);check(count(array_filter(R::alarmItems(),fn($a)=>(int)$a['entity_id']===$next))===1,'A17 identifies only missing supplier response');check(count(array_filter(R::deadlineRows(),fn($d)=>$d['key']==='rfq:'.$next))===1,'Outstanding RFQ on dashboard deadlines');P::save(array_replace(P::find($project),['operation_manager_id'=>$actors['reader'][2]]),$project);$alerts=array_values(array_filter(R::alarmItems(),fn($a)=>(int)$a['entity_id']===$next));check(in_array($actors['reader'][2],$alerts[0]['recipients'],true),'A17 includes authorized project responsible staff');DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='purchases.rfq.view'",[$actors['reader'][2]]);$alerts=array_values(array_filter(R::alarmItems(),fn($a)=>(int)$a['entity_id']===$next));check(!in_array($actors['reader'][2],$alerts[0]['recipients'],true),'A17 respects explicit user denies');R::decline($next,$pending,$reason);check(count(array_filter(R::alarmItems(),fn($a)=>(int)$a['entity_id']===$next))===0,'Explicit supplier decline clears A17');R::close($next,'cancelled',$reason);PR::cancel($pr,$reason);check(PR::find($pr)['status']==='cancelled','Historical closed RFQs permit request cancellation');
 echo "All sourcing checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();
 foreach($rfqs as $id)DB::update('rfqs',['selected_quote_id'=>null],'id=?',[$id]);
 foreach($quotes as $q){DB::update('vendor_quotations',['supersedes_id'=>null],'supersedes_id=?',[$q]);foreach(DB::all("SELECT * FROM approvals WHERE entity_type='supplier_quote' AND entity_id=?",[$q]) as $a){DB::update('vendor_quotations',['late_approval_id'=>null],'id=?',[$q]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]);DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]);}DB::run("DELETE FROM attachments WHERE entity_type='supplier_quote' AND entity_id=?",[$q]);DB::run('DELETE FROM vendor_quotation_items WHERE vq_id=?',[$q]);DB::run('DELETE FROM vendor_quotations WHERE id=?',[$q]);}
 foreach($rfqs as $id){DB::run('DELETE FROM rfq_vendors WHERE rfq_id=?',[$id]);DB::run('DELETE FROM rfq_items WHERE rfq_id=?',[$id]);DB::run("DELETE FROM attachments WHERE entity_type='rfq' AND entity_id=?",[$id]);DB::run("DELETE FROM search_index WHERE entity_type='rfq' AND entity_id=?",[$id]);DB::run('DELETE FROM rfqs WHERE id=?',[$id]);}
 if($pr){DB::run("DELETE FROM search_index WHERE entity_type='purchase_request' AND entity_id=?",[$pr]);DB::run('DELETE FROM purchase_request_items WHERE request_id=?',[$pr]);DB::run('DELETE FROM purchase_requests WHERE id=?',[$pr]);}
 if($mto){DB::run('DELETE FROM mto_items WHERE mto_id=?',[$mto]);DB::run('DELETE FROM mtos WHERE id=?',[$mto]);DB::run("DELETE FROM search_index WHERE entity_type='mto' AND entity_id=?",[$mto]);}
 if($project){DB::run('DELETE FROM mto_series WHERE project_id=?',[$project]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$project]);DB::run('DELETE FROM projects WHERE id=?',[$project]);DB::run("DELETE FROM search_index WHERE entity_type='project' AND entity_id=?",[$project]);}if($client){DB::run('DELETE FROM clients WHERE id=?',[$client]);DB::run("DELETE FROM search_index WHERE entity_type='client' AND entity_id=?",[$client]);}
 foreach($vendors as $v){DB::run('DELETE FROM vendors WHERE id=?',[$v]);DB::run("DELETE FROM search_index WHERE entity_type='vendor' AND entity_id=?",[$v]);}foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
