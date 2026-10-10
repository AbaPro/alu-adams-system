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
    session_id('indents-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Indents\{IndentRepository as R,IndentImport as RI};
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\StoreIssues\{StoreRepository as S,IssueBudgetRepository as IB};
use App\Modules\Mto\MtoRepository as M;
use App\Modules\Purchasing\PurchaseRequestRepository as PR;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
if(($argv[1]??'')==='--claim-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM material_indent_items');echo "READY\n";ob_flush();flush();fgets(STDIN);try{R::saveLine((int)$argv[3],(int)$argv[4],['qty'=>'2.500'],'Fictional concurrent plan quantity');DB::pdo()->commit();echo "DONE\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");$supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim'");
[$sid,$token]=sessionFor($admin);$act($admin);
$wo=W::find((int)DB::value("SELECT id FROM work_orders WHERE notes='Fictional indent work order — training' AND deleted_at IS NULL"));
$pr=(int)W::mtos((int)$wo['id'])[0]['mto_id'];$pr=(int)DB::value("SELECT id FROM purchase_requests WHERE mto_id=? AND status='approved' AND deleted_at IS NULL",[$pr]);
$input=['work_order_id'=>$wo['id'],'pr_id'=>$pr,'destination'=>'factory','date'=>date('Y-m-d'),'required_date'=>date('Y-m-d',time()+604800),'location_ref'=>'Fictional indent regression fixture'];$reason='Fictional indent regression quantity checked';$persistent=[];
$paper=function(int $id){DB::insert('attachments',['entity_type'=>'store_document','entity_id'=>$id,'disk'=>'local','path'=>'fictional-indent-test.pdf','original_name'=>'Fictional handover.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>Auth::id()]);};
$approve=function(int $a)use($act,$ops,$admin){$act($ops);Approval::decide($a,'approve');Approval::decide($a,'approve');$act($admin);};
try{
 DB::pdo()->beginTransaction();
 rejects(fn()=>R::save(array_replace($input,['destination'=>'elsewhere'])),422,'Unknown destination rejected');
 $other=(int)DB::value("SELECT id FROM purchase_requests WHERE id<>? AND project_id=? AND status='approved' AND deleted_at IS NULL LIMIT 1",[$pr,$wo['project_id']]);
 rejects(fn()=>R::save(array_replace($input,['pr_id'=>$other])),409,'Request must belong to a linked work-order MTO');
 $id=R::save($input);$line=R::lines($id)[0];check($line['qty']==='0.000','Copied materials start at zero without extra location multiplication');
 rejects(fn()=>R::submit($id),422,'Empty material indent cannot be submitted');
 R::saveLine($id,(int)$line['id'],['qty'=>'0.500','notes'=>'Fictional colour'],$reason);
 rejects(fn()=>R::saveLine($id,(int)$line['id'],['qty'=>'5'],$reason),409,'All live plans and previous issues share the approved request cap');
 rejects(fn()=>R::save(['date'=>date('Y-m-d'),'required_date'=>date('Y-m-d'),'location_ref'=>'Changed','destination'=>'site'],$id,$reason),422,'Destination and source cannot change');
 rejects(fn()=>W::revise((int)$wo['id'],$reason),409,'Live indents protect work-order revisions');
 rejects(fn()=>M::revise((int)W::mtos((int)$wo['id'])[0]['mto_id'],$reason),409,'Live indents protect their material allocation revision');
 rejects(fn()=>PR::cancel($pr,$reason),409,'Live downstream records protect request cancellation');
 $counts=DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget');
 $a=R::submit($id);rejects(fn()=>Approval::decide($a,'approve'),403,'Requester cannot review own indent');rejects(fn()=>R::saveLine($id,(int)$line['id'],['qty'=>'0.1'],$reason),409,'Pending material quantities are frozen');$approve($a);
 check(R::find($id)['status']==='approved'&&$counts===DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget'),'Indent approval leaves stock and budget allocations unchanged');
 $base=['kind'=>'issue','indent_id'=>$id,'date'=>date('Y-m-d'),'received_by_name'=>'Fictional factory receiver','notes'=>$reason];
 $make=function(string $qty)use($base,$paper,$reason){$d=S::save($base);$l=S::lines($d)[0];S::saveLine($d,['qty'=>$qty],(int)$l['id'],$reason);$paper($d);return [$d,$l];};
 $unlinked=S::save(['kind'=>'issue','pr_id'=>$pr,'date'=>date('Y-m-d'),'received_by_name'=>'Fictional receiver','notes'=>$reason]);$ul=S::lines($unlinked)[0];S::saveLine($unlinked,['qty'=>'4.500'],(int)$ul['id'],$reason);$paper($unlinked);rejects(fn()=>S::submit($unlinked),409,'Unlinked issue cannot consume quantities planned by active indents');
 [$issue,$il]=$make('0.300');check((int)$il['pr_item_id']===(int)$line['pr_item_id']&&(int)$il['indent_item_id']===(int)$line['id'],'Store issue retains fixed original request and indent identities');
 $sa=S::submit($issue);check(R::progress((int)$line['id'])['held']==='0.300','Pending store issue holds indent remainder');
 [$competing,$cl]=$make('0.300');rejects(fn()=>S::submit($competing),409,'Competing pending issue cannot overdraw indent');
 $act($supply);Approval::decide($sa,'approve');$act($admin);$progress=R::progress((int)$line['id']);check($progress['issued']==='0.300'&&$progress['held']==='0.000'&&$progress['remaining']==='0.200','Posted handover updates net progress from original store records');
 check((int)DB::value("SELECT COUNT(*) FROM budget_consumption WHERE source_type='issue' AND source_id=?",[$issue])===0,'Linked issue reuses request budget source instead of adding another allocation');
 $ret=S::save(['kind'=>'return','original_id'=>$issue,'date'=>date('Y-m-d'),'received_by_name'=>'Fictional store receiver','notes'=>$reason]);$rl=S::lines($ret)[0];check((int)$rl['indent_item_id']===(int)$line['id']&&(int)S::find($ret)['indent_id']===$id,'Original-source return retains indent provenance');S::saveLine($ret,['qty'=>'0.100'],(int)$rl['id'],$reason);$paper($ret);$ra=S::submit($ret);$act($supply);Approval::decide($ra,'approve');$act($admin);check(R::progress((int)$line['id'])['remaining']==='0.300','Posted partial return reopens the same indent remainder');
 rejects(fn()=>R::cancel($id,$reason),409,'Physical voucher history prevents indent cancellation');
 // Final approval repeats source checks and rolls back the step when a source becomes stale.
 $stale=R::save($input);$sl=R::lines($stale)[0];R::saveLine($stale,(int)$sl['id'],['qty'=>'0.100'],$reason);$a=R::submit($stale);$act($ops);Approval::decide($a,'approve');$act($admin);$mto=(int)W::mtos((int)$wo['id'])[0]['mto_id'];DB::update('mtos',['is_current'=>0],'id=?',[$mto]);$act($ops);rejects(fn()=>Approval::decide($a,'approve'),409,'Stale material source rejects final approval');$act($admin);check(R::find($stale)['status']==='pending'&&DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Failed finalization leaves approval and indent pending');DB::update('mtos',['is_current'=>1],'id=?',[$mto]);Approval::cancel($a,$reason);R::cancel($stale,$reason);
 $draft=R::save(array_replace($input,['destination'=>'site']));$dl=R::lines($draft)[0];R::saveLine($draft,(int)$dl['id'],['qty'=>'0.200'],$reason);
 $row=['indent_number'=>R::find($draft)['number'],'line_id'=>$dl['id'],'qty'=>'0.250','notes'=>'Fictional import','reason'=>$reason];$ctx=[];check(RI::validate($row,$ctx)===[]&&R::lines($draft)[0]['qty']==='0.200','Import preview preserves draft quantity');check(RI::validate($row,$ctx)!==[],'Import rejects duplicate lines');
 rejects(fn()=>DB::transaction(function()use($row){$ctx=[];RI::save($row,$ctx);RI::save(array_replace($row,['line_id'=>99999999]),$ctx);}),422,'Later import failure rolls back prior row');check(R::lines($draft)[0]['qty']==='0.200','Atomic failed import restores original quantity');
 // Explicit parent deny affects detail, search visibility and linked store vouchers.
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='technical.work_orders.view'",[$supply]);$act($supply);check(R::find($id)===null&&S::find($issue)===null,'Work-order visibility independently protects indent and store source');$act($admin);
 DB::pdo()->rollBack();
 // HTTP pages use committed fictional examples so the web process sees them.
 $seed=(int)DB::value("SELECT id FROM material_indents WHERE notes='Fictional factory material indent — training'");$draft=(int)DB::value("SELECT id FROM material_indents WHERE notes='Fictional site indent draft — training'");$dl=(int)R::lines($draft)[0]['id'];
 foreach(['/material-indents','/material-indents/create?work_order_id='.$wo['id'],'/material-indents/'.$seed,'/material-indents/'.$draft.'/edit','/material-indents/'.$draft.'/materials/'.$dl.'/edit','/import/indent_quantities'] as $url){[$status,$body]=http($url,$sid);check($status===200&&labelledControls($body,$url)>0,'Labelled indent page '.$url);}
 foreach(['material_indents','material_indent_items'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'Scoped indent export '.$list.' '.$format);}
 [$status,$body]=http('/material-indents/'.$seed.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Company-frame unpriced indent PDF');file_put_contents('/tmp/indent-test.pdf',$body);$si=(int)DB::value("SELECT id FROM store_documents WHERE notes='Fictional partial indent issue — training'");[$status,$body]=http('/store-documents/'.$si.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Linked store PDF retains original indent source');file_put_contents('/tmp/indent-store-test.pdf',$body);check(http('/material-indents/'.$draft.'/submit',$sid,[])[0]===403,'Indent submission requires CSRF');check(!str_contains(json_encode(Menu::build()),'Factory and site indents'),'Accessible work-order parent suppresses duplicate sidebar entry');
 // Two stale snapshots compete for the same remaining approved request quantity.
 foreach([1,2] as $n){$d=R::save(array_replace($input,['notes'=>'Fictional concurrent indent fixture']));$persistent[]=$d;}
 $workers=[];foreach($persistent as $d){$l=R::lines($d)[0];$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--claim-worker',(string)$admin,(string)$d,(string)$l['id']],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}
 foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Concurrent planner establishes stale snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Concurrent planner completed cleanly');}sort($results);check($results===['BLOCKED:409','DONE'],'Current project/quantity locks allow exactly one competing 2.5-unit plan: '.json_encode($results));
 echo "Indent tests passed\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);foreach($persistent as $d){DB::run("DELETE FROM audit_log WHERE entity_type='material_indent_item' AND entity_id IN(SELECT id FROM material_indent_items WHERE indent_id=?)",[$d]);DB::run('DELETE FROM material_indent_items WHERE indent_id=?',[$d]);DB::run('DELETE FROM material_indents WHERE id=?',[$d]);Search::remove('material_indent',$d);DB::run("DELETE FROM audit_log WHERE entity_type='material_indent' AND entity_id=?",[$d]);}foreach([$sid] as $ss){session_id($ss);App::startSession();session_destroy();}}
ob_end_flush();
