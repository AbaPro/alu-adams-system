<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/custody.php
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
    session_id('custody-test-' . bin2hex(random_bytes(12)));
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

use App\Core\{Auth,Permission,Approval,Audit,Importer,ListQuery,Attachments,Alarms,Settings,Search};
use App\Modules\Finance\{AccountRepository as A,AdjustmentRepository as Adj};
use App\Modules\Custody\CustodyRepository as R;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Budgets\BudgetRepository as B;
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(in_array($argv[1]??'',['--approve','--submit'],true)){
 $act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM custody_settlements');usleep(150000);
 try{if($argv[1]==='--approve')Approval::decide((int)$argv[3],'approve');else R::submitSettlement((int)$argv[3],(int)$argv[4]);DB::pdo()->commit();echo $argv[1]==='--approve'?'posted':'pending';}
 catch(HttpException $e){DB::pdo()->rollBack();echo $e->status;}exit;
}
$stamp=bin2hex(random_bytes(5));$reason='Fictional employee advance fixture verified against signed cash and receipt papers';$admin=$project=$budget=0;$accounts=$users=$roles=$sessions=[];$oldThreshold=setting('budget.block_at_pct',100);
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 $full=['finance.view_balances'=>'all','finance.custodies.view'=>'all','finance.custodies.approve'=>'all','finance.custodies.settle_approve'=>'all','finance.adjustments.view'=>'all','finance.adjustments.approve'=>'all','projects.view'=>'all','projects.budget.view'=>'all','projects.budget.approve'=>'all','projects.budget.consume'=>'all'];
 foreach(['approver'=>$full,'holder'=>$full,'scoped'=>['finance.view_balances'=>'assigned','finance.custodies.view'=>'assigned','finance.custodies.export'=>'own','finance.custodies.create'=>'assigned','finance.custodies.import'=>'own'],'reader'=>['finance.custodies.view'=>'all','system.audit.view'=>'all','approvals.view_all'=>'all']] as $kind=>$grants){
  $role=DB::insert('roles',['name'=>'Custody fixture '.$kind,'slug'=>'custody-'.$kind.'-'.$stamp]);$roles[]=$role;
  foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);
  $user=DB::insert('users',['name'=>'Fictional custody '.$kind,'username'=>'custody-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$user;[$ss,$tt]=sessionFor($user);$sessions[]=$ss;$actors[$kind]=[$ss,$tt,$user];
 }
 $act($admin);
 $paper=function(string $entity,int $id)use($stamp){return DB::insert('attachments',['entity_type'=>$entity,'entity_id'=>$id,'disk'=>'local','path'=>'custody-fixture-'.$stamp.'.pdf','original_name'=>'Fictional signed advance evidence.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('e',64),'uploaded_by'=>Auth::id()]);};
 $approve=function(int $ap)use($act,$actors,$admin){$act($actors['approver'][2]);Approval::decide($ap,'approve');$act($admin);};
 $base=['kind'=>'safe','name'=>'Fictional custody safe '.$stamp,'bank_id'=>'','account_no'=>'','iban'=>'','location'=>'Training','custodian_user_id'=>$actors['scoped'][2],'currency'=>'EGP','min_balance'=>'0','is_active'=>1,'notes'=>$reason];
 foreach(['main'=>'100','race'=>'10','other'=>'100','identity'=>null] as $key=>$value){$id=A::save($base+['code'=>'ADV-'.$key.'-'.$stamp]);$accounts[$key]=$id;if($value!==null){$o=Adj::save(['account_id'=>$id,'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>$value,'reason'=>$reason]);$paper('account_adjustment',$o);$approve(Adj::submit($o));}}
 $input=['user_id'=>$actors['holder'][2],'account_id'=>$accounts['main'],'amount'=>'10','given_at'=>date('Y-m-d',strtotime('-10 days')),'settle_by'=>date('Y-m-d',strtotime('-8 days')),'project_id'=>'','budget_line_id'=>'','purpose'=>$reason];
 rejects(fn()=>R::save($input+['status'=>'open']),422,'Advance workflow injection rejected');rejects(fn()=>R::save(array_replace($input,['amount'=>'0'])),422,'Zero advance rejected');rejects(fn()=>R::save(array_replace($input,['amount'=>'1.001'])),422,'Advance rejects excess money precision');
 $id=R::save($input);check(R::remaining(R::find($id))==='0.00','Unapproved advance is not outstanding cash');rejects(fn()=>R::submit($id),422,'Advance requires signed handover scan');$scan=$paper('custody',$id);$ap=R::submit($id);check(A::find($accounts['main'])['balance']==='100.00','Pending advance moves no cash');rejects(fn()=>Approval::decide($ap,'approve'),403,'Advance requester cannot self approve');
 $act($actors['holder'][2]);rejects(fn()=>Approval::decide($ap,'approve'),403,'Holder cannot approve their advance even when another user requested it');$act($admin);rejects(fn()=>R::save($input,$id,$reason),409,'Pending advance terms locked');rejects(fn()=>R::lockDocuments('custody',$id),409,'Pending handover papers locked');$approve($ap);check(A::find($accounts['main'])['balance']==='90.00' && R::find($id)['status']==='open' && R::remaining(R::find($id))==='10.00','Advance approval debits once and opens employee balance');check(!Attachments::canManage('custody',$id),'Approved advance evidence locked');
 $expense=['department_id'=>(int)DB::value('SELECT id FROM departments ORDER BY id LIMIT 1'),'kind'=>'expense','date'=>date('Y-m-d'),'amount'=>'4','expense_category'=>'overhead','description'=>$reason];$cash=['kind'=>'return','date'=>date('Y-m-d'),'amount'=>'6','expense_category'=>'','description'=>$reason];
 rejects(fn()=>R::saveSettlement($id,array_replace($expense,['date'=>date('Y-m-d',strtotime('-11 days'))])),422,'Settlement cannot precede advance');rejects(fn()=>R::saveSettlement($id,array_replace($cash,['expense_category'=>'overhead'])),422,'Cash return cannot claim an expense category');
 $e=R::saveSettlement($id,$expense);rejects(fn()=>R::submitSettlement($id,$e),422,'Expense settlement requires receipts');$expenseScan=$paper('custody_settlement',$e);$ea=R::submitSettlement($id,$e);rejects(fn()=>R::saveSettlement($id,$expense,$e,$reason),409,'Pending settlement terms locked');rejects(fn()=>R::lockDocuments('custody_settlement',$e),409,'Pending receipt evidence locked');$act($actors['holder'][2]);rejects(fn()=>Approval::decide($ea,'approve'),403,'Holder cannot approve their own expense settlement');$act($admin);$approve($ea);
 check(A::find($accounts['main'])['balance']==='90.00' && R::find($id)['settled_amount']==='4.00' && R::remaining(R::find($id))==='6.00','Expense settles part of advance without another safe debit');check(Attachments::canManage('custody_settlement',$e) && !Attachments::canDelete('custody_settlement',$e),'Posted receipt evidence can append but original cannot be removed');
 $ret=R::saveSettlement($id,$cash);$paper('custody_settlement',$ret);$ra=R::submitSettlement($id,$ret);
 $excess=R::saveSettlement($id,array_replace($expense,['amount'=>'3']));$paper('custody_settlement',$excess);rejects(fn()=>R::submitSettlement($id,$excess),409,'Pending cash return reserves advance remainder');Approval::cancel($ra,$reason);$xa=R::submitSettlement($id,$excess);Approval::cancel($xa,$reason);R::saveSettlement($id,array_replace($expense,['amount'=>'2']),$excess,$reason);$xa=R::submitSettlement($id,$excess);$act($actors['approver'][2]);Approval::decide($xa,'reject',$reason);$act($admin);check(R::settlement($id,$excess)['status']==='draft','Rejected settlement returns to draft');rejects(fn()=>R::delete($id,$reason,$excess),409,'Reviewed settlement history cannot be deleted');
 $approve(R::submitSettlement($id,$ret));check(A::find($accounts['main'])['balance']==='96.00' && R::find($id)['returned_amount']==='6.00' && R::find($id)['status']==='settled','Cash return credits original safe and closes exact advance remainder');rejects(fn()=>R::saveSettlement($id,$expense),409,'Fully settled advance cannot accept extra expense');
 rejects(fn()=>R::reverseSettlement($id,$e,$reason),422,'Expense reversal needs fresh correction evidence');$paper('custody_settlement',$e);$approve(R::reverseSettlement($id,$e,$reason));check(R::find($id)['settled_amount']==='0.00' && R::remaining(R::find($id))==='4.00' && A::find($accounts['main'])['balance']==='96.00','Expense reversal reopens advance without changing safe cash');rejects(fn()=>R::reverseSettlement($id,$e,$reason),409,'Settlement reversal cannot replay');
 $paper('custody_settlement',$ret);$approve(R::reverseSettlement($id,$ret,$reason));check(R::find($id)['returned_amount']==='0.00' && A::find($accounts['main'])['balance']==='90.00','Return reversal appends debit for cash repaid to employee');check(count(A::ledger($accounts['main']))===4,'All custody cash movements remain as immutable entries');
 $identity=R::save(array_replace($input,['account_id'=>$accounts['identity']]));rejects(fn()=>A::save(array_replace($base,['code'=>'CHANGED-'.$stamp]),$accounts['identity'],$reason),409,'Draft advance locks account identity before opening');rejects(fn()=>A::delete($accounts['identity'],$reason),409,'Advance history protects account deletion');rejects(fn()=>R::save(array_replace($input,['account_id'=>$accounts['identity']]),$id,$reason),409,'Approved advance source cannot move');R::delete($identity,$reason);check(R::find($identity)===null,'Never-reviewed advance soft deletes');
 // Two pending advances compete for current cash, each with an old repeatable-read snapshot.
 $aps=[];foreach([1,2] as $n){$c=R::save(array_replace($input,['account_id'=>$accounts['race'],'amount'=>'6']));$paper('custody',$c);$aps[]=R::submit($c);}
 $race=function(array $commands) { $ps=[];foreach($commands as $cmd){$pipes=[];$proc=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$ps[]=[$proc,$pipes];}$out=[];foreach($ps as [$proc,$pipes]){$out[]=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);check(proc_close($proc)===0,'Concurrency worker clean '.$err);}sort($out);return $out;};
 $results=$race(array_map(fn($ap)=>[PHP_BINARY,__FILE__,'--approve',(string)$actors['approver'][2],(string)$ap],$aps));check($results===['409','posted'] && A::find($accounts['race'])['balance']==='4.00','Competing six-unit advances against ten allow exactly one');
 $children=[];foreach([1,2] as $n){$c=R::saveSettlement($id,array_replace($expense,['amount'=>'6']));$paper('custody_settlement',$c);$children[]=$c;}
 $results=$race(array_map(fn($child)=>[PHP_BINARY,__FILE__,'--submit',(string)$admin,(string)$id,(string)$child],$children));check($results===['409','pending'],'Competing settlement submissions use current reserved remainder');
 // Project capacity: reserve advance, convert receipts to actual, release only returned money.
 $demo=DB::one('SELECT * FROM projects WHERE deleted_at IS NULL LIMIT 1');$pd=array_intersect_key($demo,P::fields());$pd['code']='ADV-'.$stamp;$pd['name']='Fictional custody project '.$stamp;$pd['status']='active';$project=P::save($pd);$budget=B::create(['project_id'=>$project]);$line=B::saveLine($budget,['category'=>'overhead','material_id'=>'','description'=>'Fictional custody costs','qty'=>'0','unit'=>'EGP','weight_kg'=>'','amount'=>'10','warn_pct'=>'80']);$approve(B::submit($budget));
 $pin=array_replace($input,['account_id'=>$accounts['other'],'amount'=>'8','project_id'=>$project,'budget_line_id'=>$line]);$pc=R::save($pin);$paper('custody',$pc);$pa=R::submit($pc);check(B::usage($line)['amount']==='8.00','Pending project advance reserves full budget capacity');
 $over=R::save(array_replace($pin,['amount'=>'3']));$paper('custody',$over);rejects(fn()=>R::submit($over),409,'Project overrun blocks advance');check(R::find($over)['status']==='draft' && (bool)DB::value('SELECT id FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL',[$line]),'Failed advance submission rolls back and preserves A2 evidence');
 Settings::set('budget.block_at_pct',50,$reason);$before=A::find($accounts['other'])['balance'];$count=count(A::ledger($accounts['other']));$act($actors['approver'][2]);rejects(fn()=>Approval::decide($pa,'approve'),409,'Final advance repeats current budget limit even when commitment is unchanged');$act($admin);check(A::find($accounts['other'])['balance']===$before && count(A::ledger($accounts['other']))===$count && R::find($pc)['status']==='pending' && DB::value('SELECT status FROM approvals WHERE id=?',[$pa])==='pending','Budget failure rolls back cash append and approval');Settings::set('budget.block_at_pct',$oldThreshold,$reason);$approve($pa);
 rejects(fn()=>R::saveSettlement($pc,array_replace($expense,['expense_category'=>'aluminium'])),422,'Expense category must match the project allocation');$pe=R::saveSettlement($pc,array_replace($expense,['amount'=>'3']));$paper('custody_settlement',$pe);$approve(R::submitSettlement($pc,$pe));check(B::usage($line)['amount']==='8.00' && DB::value("SELECT actual_amount FROM budget_consumption WHERE source_type='custody' AND source_id=?",[$pc])==='3.00','Receipt actual replaces reserved cost without double counting');
 P::save(array_replace(P::find($project),['status'=>'on_hold']),$project);$pr=R::saveSettlement($pc,array_replace($cash,['amount'=>'5']));$paper('custody_settlement',$pr);$approve(R::submitSettlement($pc,$pr));check(B::usage($line)['amount']==='3.00' && R::find($pc)['status']==='settled','Held project can settle existing advance and release unused commitment');
 $paper('custody_settlement',$pr);$rev=R::reverseSettlement($pc,$pr,$reason);Settings::set('budget.block_at_pct',50,$reason);$before=A::find($accounts['other'])['balance'];$act($actors['approver'][2]);rejects(fn()=>Approval::decide($rev,'approve'),409,'Return reversal cannot restore commitment above current budget');$act($admin);check(A::find($accounts['other'])['balance']===$before && R::settlement($pc,$pr)['status']==='posted','Blocked return reversal rolls back compensating cash debit');Settings::set('budget.block_at_pct',$oldThreshold,$reason);$approve($rev);check(B::usage($line)['amount']==='8.00' && R::remaining(R::find($pc))==='5.00','Approved return reversal restores budget commitment and employee balance');
 $due=array_values(array_filter(R::alarmItems(),fn($r)=>(int)$r['entity_id']===$id));check(count($due)===1 && $due[0]['severity']==='critical' && in_array($actors['holder'][2],$due[0]['recipients'],true) && !in_array($actors['reader'][2],$due[0]['recipients'],true),'A22 overdue advance targets authorized holder and Finance only');[$raised]=Alarms::sync('custody-fixture-'.$stamp,$due);[$again]=Alarms::sync('custody-fixture-'.$stamp,$due);check($raised===1 && $again===0,'Advance overdue reminders deduplicate');[, $resolved]=Alarms::sync('custody-fixture-'.$stamp,[]);check($resolved===1,'Resolved advance condition clears reminder');check((bool)array_filter(R::deadlineRows(),fn($r)=>$r['key']==='custody:'.$id),'Outstanding advance appears on scoped dashboard deadline');
 foreach(['/finance/custodies','/finance/custodies/create','/finance/custodies/settlements','/finance/custodies/'.$id,'/finance/custodies/'.$id.'/settlements/create','/finance/custodies/'.$id.'/settlements/'.$excess,'/finance/custodies/'.$id.'/settlements/'.$excess.'/edit','/import/custody_drafts','/import/custody_settlement_drafts'] as $path){[$status,$body]=http($path,$sid);check($status===200,'Custody page '.$path);labelledControls($body,$path);}
 foreach(['custodies','custody_settlements'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200 && strlen($body)>100,'Custody export '.$list.' '.$format);}
 foreach(['/finance/custodies/'.$id.'/pdf','/finance/custodies/'.$id.'/settlements/'.$e.'/pdf'] as $path){[$status,$body]=http($path,$sid);check($status===200 && str_starts_with($body,'%PDF'),'Custody document PDF');}
 [$status]=http('/finance/custodies/'.$pc.'/settlements/'.$e,$sid);check($status===404,'Settlement URL verifies matching advance parent');[$status]=http('/finance/custodies/'.$excess.'/submit',$sid,[]);check($status===403,'Advance writes require CSRF');
 $act($actors['reader'][2]);check(R::find($id)===null && R::settlementParent($e)===null,'Balance grant independently protects advance and settlement');check(Audit::visibleData('custody',['amount'=>'10.00'])['amount']==='Restricted','Advance audit masks restricted money');[$status]=http('/files/'.$expenseScan,$actors['reader'][0]);check(in_array($status,[403,404],true),'Receipt direct download respects financial scope');$act($actors['scoped'][2]);check(R::find($id)!==null && ListQuery::run(ListQuery::definition('custodies'),[],false)['rows']===[],'Assigned safe scope intersects independent own export scope');check(R::find($pc)!==null && R::references(R::find($pc))['budget']['label']==='Restricted budget line','Budget reference does not reveal independently restricted allocation');$act($admin);
 $def=Importer::definition('custody_drafts');$count=(int)DB::value('SELECT COUNT(*) FROM custodies');check(Importer::validate($def,[2=>$input])===[] && (int)DB::value('SELECT COUNT(*) FROM custodies')===$count,'Advance import preview is read only');rejects(fn()=>Importer::commit($def,[$input,array_replace($input,['amount'=>'-1'])]),422,'Invalid advance import rolls back prior rows');check((int)DB::value('SELECT COUNT(*) FROM custodies')===$count,'No partial advance import');
 $sd=Importer::definition('custody_settlement_drafts');check(Importer::validate($sd,[2=>['custody_id'=>$id]+$expense])===[],'Settlement import validates matching open parent');$count=(int)DB::value('SELECT COUNT(*) FROM custody_settlements');rejects(fn()=>Importer::commit($sd,[['custody_id'=>$id]+$expense,['custody_id'=>$id]+array_replace($expense,['amount'=>'0'])]),422,'Invalid settlement import rolls back batch');check((int)DB::value('SELECT COUNT(*) FROM custody_settlements')===$count,'No partial imported settlement');check(!str_contains(json_encode(Menu::build()),'"label":"Employee advances"'),'Finance parent suppresses duplicate advance sidebar entry');
 check((bool)array_filter(Search::query(R::settlement($id,$e)['number']),fn($r)=>$r['entity_type']==='custody_settlement' && (int)$r['entity_id']===$e),'Settlements are globally searchable by document number');$act($actors['reader'][2]);check(!(bool)array_filter(Search::query(R::find($id,'view')['number']??'ADV-'),fn($r)=>$r['entity_type']==='custody_settlement'),'Global search cannot reveal restricted settlement records');$act($admin);echo "All custody checks passed.\n";
} finally {
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);Settings::set('budget.block_at_pct',$oldThreshold,'Restore custody fixture budget threshold');DB::run('DELETE FROM alarms WHERE rule_key=?',['custody-fixture-'.$stamp]);DB::run('DELETE FROM notifications WHERE type=?',['alarm.custody-fixture-'.$stamp]);DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND html LIKE ?',['%'.$stamp.'%']);
 $entities=[];foreach($accounts as $account){DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$account]);foreach(DB::all('SELECT id FROM custodies WHERE account_id=?',[$account]) as $r){$entities['custody'][]=$r['id'];foreach(DB::all('SELECT id FROM custody_settlements WHERE custody_id=?',[$r['id']]) as $s)$entities['custody_settlement'][]=$s['id'];}foreach(DB::all('SELECT id FROM account_adjustments WHERE account_id=?',[$account]) as $r)$entities['account_adjustment'][]=$r['id'];}if($budget)$entities['project_budget'][]=$budget;
 $tables=['custody'=>'custodies','custody_settlement'=>'custody_settlements','account_adjustment'=>'account_adjustments','project_budget'=>'project_budgets'];
 foreach($entities as $entity=>$ids)foreach($ids as $id){foreach(DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',[$entity,$id]) as $ap){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND html LIKE ?',['%/approvals/'.$ap['id'].'"%']);DB::run('DELETE FROM notifications WHERE url LIKE ?',['%/approvals/'.$ap['id']]);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$ap['id']]);DB::update($tables[$entity],['approval_id'=>null],'id=?',[$id]);DB::run('DELETE FROM approvals WHERE id=?',[$ap['id']]);}foreach(['attachments','notifications','audit_log','search_index'] as $table)DB::run('DELETE FROM '.$table.' WHERE entity_type=? AND entity_id=?',[$entity,$id]);}
 foreach($accounts as $account){DB::run('DELETE FROM custody_settlements WHERE custody_id IN(SELECT id FROM custodies WHERE account_id=?)',[$account]);DB::run('DELETE FROM custodies WHERE account_id=?',[$account]);DB::run('DELETE FROM account_adjustments WHERE account_id=?',[$account]);DB::run('DELETE FROM finance_accounts WHERE id=?',[$account]);DB::run("DELETE FROM search_index WHERE entity_type='finance_account' AND entity_id=?",[$account]);}
 if($budget){DB::run('DELETE FROM budget_blocks WHERE budget_line_id IN(SELECT id FROM budget_lines WHERE budget_id=?)',[$budget]);DB::run('DELETE FROM budget_consumption WHERE budget_line_id IN(SELECT id FROM budget_lines WHERE budget_id=?)',[$budget]);DB::run('DELETE FROM budget_lines WHERE budget_id=?',[$budget]);DB::run('DELETE FROM project_budgets WHERE id=?',[$budget]);}if($project){DB::run('DELETE FROM project_members WHERE project_id=?',[$project]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$project]);DB::run('DELETE FROM projects WHERE id=?',[$project]);DB::run("DELETE FROM search_index WHERE entity_type='project' AND entity_id=?",[$project]);}
 foreach($users as $u){DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]);DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
