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
    session_id('fabrication-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Approval,Auth,Permission,Importer,Search};
use App\Modules\Fabrication\{FabricationRepository as R,CutRuleRepository as CR,FabricationImport as RI};
use App\Modules\WorkOrders\WorkOrderRepository as W;
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");[$sid,$token]=sessionFor($admin);$act($admin);
$cut=(int)DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional approved cutting list — training'");$draft=(int)DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional cutting revision draft — training'");$glass=(int)DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional approved glass order — training'");$gd=(int)DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional glass revision draft — training'");$reason='Fictional fabrication regression instructions';$persistent=0;
if(($argv[1]??'')==='--revision-worker'){$act((int)$argv[2]);DB::pdo()->beginTransaction();DB::value('SELECT COUNT(*) FROM fabrication_plans');echo "READY\n";ob_flush();flush();fgets(STDIN);try{$new=R::revise((int)$argv[3],'Fictional concurrent fabrication revision');DB::pdo()->commit();echo 'DONE:'.$new."\n";}catch(HttpException $e){DB::pdo()->rollBack();echo 'BLOCKED:'.$e->status."\n";}ob_end_flush();exit;}
try{
 DB::pdo()->beginTransaction();$r=R::find($draft);$wo=W::find((int)$r['work_order_id']);$line=R::lines($draft)[0];$out=W::lines((int)$wo['id'])[0];$product=(int)DB::value('SELECT product_id FROM project_items WHERE id=?',[$out['project_item_id']]);
 check((int)$line['qty']===(int)$line['units']*(int)$line['pieces_per_unit'],'Cut quantities include all work-order locations exactly once');
 $layout=R::optimization($draft);check(count($layout)===1&&count($layout[0]['bars'])>0,'Same material and bar length share optimization group');$pieceCount=0;foreach($layout as $g)foreach($g['bars'] as $bar){$used=20000;foreach($bar['pieces'] as $piece){$used+=$piece['length']+3000;$pieceCount++;}check($used+$bar['remaining']===(int)bcmul($g['bar_length_mm'],'1000',0)&&$bar['remaining']>=0,'Every bar exactly balances cuts, kerf, both trims and offcut');}check($pieceCount===array_sum(array_column(R::lines($draft),'qty')),'Optimization includes every profile piece once');check($layout===R::optimization($draft),'Optimization is deterministic');
 $fixture=$line;$fixture['length_mm']='5990';$fixture['qty']=1;rejects(fn()=>R::optimizeRows($r,[$fixture]),422,'Cut plus kerf must fit after both end trims');$fixture['qty']=10001;rejects(fn()=>R::optimizeRows($r,[$fixture]),422,'Expansion limit prevents unbounded optimization work');rejects(fn()=>R::dimension('1e3'),422,'Scientific notation cannot bypass exact dimensions');rejects(fn()=>R::dimension('1.0001'),422,'Millimetres retain at most three decimals');
 rejects(fn()=>R::save('cutting',['work_order_id'=>$wo['id'],'work_order_item_id'=>$out['id'],'date'=>date('Y-m-d'),'finish'=>'Fixture','actual_width_mm'=>'1000','actual_height_mm'=>'1000','kerf_mm'=>'3','trim_mm'=>'10']),409,'Duplicate current cutting list rejected');
 $header=array_intersect_key($r,R::fields('cutting',(int)$wo['id'],false));rejects(fn()=>R::save('cutting',array_replace($header,['actual_width_mm'=>'999']),$draft,$reason),409,'Frame dimensions lock while cut rows exist');
 $before=R::lines($draft);$rule=CR::rows($product)[0];CR::save($product,array_replace($rule,['allowance_mm'=>'-30']),(int)$rule['id'],$reason);check(R::lines($draft)===$before,'Changing product rule leaves fabrication snapshots intact');
 foreach(R::lines($draft) as $l)R::removeLine($draft,(int)$l['id'],$reason);R::generate($draft,$reason);check(count(R::lines($draft))===2,'Explicit product cut rules regenerate an empty draft');
 // A later invalid rule rolls back all generated earlier rows.
 foreach(R::lines($draft) as $l)R::removeLine($draft,(int)$l['id'],$reason);$bad=array_replace($rule,['tag'=>'BAD-FIXTURE','allowance_mm'=>'-999999']);CR::save($product,$bad);rejects(fn()=>R::generate($draft,$reason),422,'Invalid later rule rolls back multi-line generation');check(R::lines($draft)===[],'Failed generation leaves the draft empty');$badId=(int)DB::value('SELECT id FROM product_cut_rules WHERE product_id=? AND tag=?',[$product,'BAD-FIXTURE']);CR::delete($product,$badId,$reason);R::generate($draft,$reason);
 rejects(fn()=>W::revise((int)$wo['id'],$reason),409,'Fabrication children protect approved work-order source');
 $counts=DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget');$a=R::submit($draft);rejects(fn()=>Approval::decide($a,'approve'),403,'Requester cannot approve own fabrication instructions');rejects(fn()=>R::removeLine($draft,(int)R::lines($draft)[0]['id'],$reason),409,'Pending piece rows are frozen');$act($ops);Approval::decide($a,'approve');DB::update('work_orders',['is_current'=>0],'id=?',[$wo['id']]);rejects(fn()=>Approval::decide($a,'approve'),409,'Final approval repeats current work-order checks');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending'&&R::find($draft)['status']==='pending','Failed finalization rolls back approval step and document');DB::update('work_orders',['is_current'=>1],'id=?',[$wo['id']]);Approval::decide($a,'approve');$act($admin);check($counts===DB::one('SELECT (SELECT COUNT(*) FROM stock_movements) AS stock,(SELECT COUNT(*) FROM budget_consumption) AS budget'),'Fabrication approval creates no stock or budget posting');
 $next=R::revise($draft,$reason);check(R::find($draft)['status']==='approved'&&!R::find($draft)['is_current']&&count(R::lines($next))===2,'Replacement retains previous approved instructions and copies piece snapshots');rejects(fn()=>R::delete($next,$reason),409,'Replacement revision cannot be deleted');
 $gr=R::find($gd);$gl=R::lines($gd)[0];check($gl['area_m2']===R::area($gl['width_mm'],$gl['height_mm'],(int)$gl['qty']),'Glass area uses exact outer pane dimensions and complete quantity');$gh=array_intersect_key($gr,R::fields('glass',(int)$gr['work_order_id'],false));rejects(fn()=>R::save('glass',array_replace($gh,['glass_type'=>'single','inner_thickness_mm'=>'','spacer_mm'=>'','inner_treatment'=>'']),$gd,$reason),409,'Existing double-glass rows protect layer specification changes');
 R::removeLine($gd,(int)$gl['id'],$reason);$glassInput=['work_order_item_id'=>$gl['work_order_item_id'],'tag'=>'FIXTURE-GLASS','description'=>'Fixture panel','pieces_per_unit'=>1,'width_mm'=>'500','height_mm'=>'1000'];rejects(fn()=>R::saveLine($gd,$glassInput,$reason),422,'Double glass requires both inner pane dimensions');R::saveLine($gd,$glassInput+['inner_width_mm'=>'498','inner_height_mm'=>'998'],$reason);$a=R::submit($gd);$act($ops);Approval::decide($a,'reject',$reason);$act($admin);check(R::find($gd)['status']==='draft','Rejected glass instructions return to draft');
 $row=['document_number'=>R::find($next)['number'],'revision'=>R::find($next)['revision'],'kind'=>'accessory','material_id'=>$line['material_code'],'tag'=>'IMPORT-FIXTURE','description'=>'Fixture accessory','pieces_per_unit'=>1,'reason'=>$reason];$ctx=[];check(RI::validate($row,$ctx)===[],'Import preview accepts existing accessible draft');check(RI::validate($row,$ctx)!==[],'Import duplicate piece tags rejected');$ruleRow=['product_code'=>\App\Modules\Products\ProductRepository::find($product)['code'],'kind'=>'accessory','tag'=>'RULE-IMPORT-FIXTURE','description'=>'Fixture accessory','material_id'=>$line['material_code'],'length_basis'=>'fixed','allowance_mm'=>'0','pieces_per_unit'=>1,'reason'=>$reason];$ctx=[];check(\App\Modules\Fabrication\CutRuleImport::validate($ruleRow,$ctx)===[],'Cut rule preview resolves product and material codes');rejects(fn()=>DB::transaction(function()use($ruleRow){$ctx=[];\App\Modules\Fabrication\CutRuleImport::save($ruleRow,$ctx);\App\Modules\Fabrication\CutRuleImport::save(array_replace($ruleRow,['tag'=>'BAD-RULE','material_id'=>'NOT-A-MATERIAL']),$ctx);}),422,'Later cut-rule import failure rolls back earlier rows');check(!DB::value('SELECT id FROM product_cut_rules WHERE product_id=? AND tag=?',[$product,'RULE-IMPORT-FIXTURE']),'Cut-rule import rollback retains catalog');
 $before=R::lines($next);rejects(fn()=>DB::transaction(function()use($row){$ctx=[];RI::save($row,$ctx);RI::save(array_replace($row,['tag'=>'BAD','material_id'=>99999999]),$ctx);}),422,'Bad later piece rolls back earlier import rows');check(R::lines($next)===$before,'Import rollback preserves original snapshots');
 // Independent material and parent denies hide complete documents, including shared attachments/search.
 DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='materials.view'",[$ops]);$act($ops);check(R::find($cut)===null,'Material deny hides whole fabrication document');$act($admin);DB::run('DELETE FROM user_permissions WHERE user_id=?',[$ops]);DB::run("INSERT INTO user_permissions(user_id,permission_id,effect) SELECT ?,id,'deny' FROM permissions WHERE `key`='technical.work_orders.view'",[$ops]);$act($ops);check(R::find($cut)===null,'Work-order deny independently hides fabrication document');$act($admin);DB::pdo()->rollBack();
 // Actual concurrent committed revision claims permit only one successor.
 $base=R::raw($cut);foreach(['id','created_at','updated_at','deleted_at','updated_by','previous_id','approval_id'] as $k)unset($base[$k]);$base['number']='FAB-RACE-'.bin2hex(random_bytes(6));$base['is_current']=1;$base['status']='approved';$persistent=DB::insert('fabrication_plans',$base);
 $workers=[];foreach([1,2] as $n){$pipes=[];$proc=proc_open([PHP_BINARY,__FILE__,'--revision-worker',(string)$admin,(string)$persistent],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);$workers[]=[$proc,$pipes];}foreach($workers as [$proc,$pipes])check(trim(fgets($pipes[1]))==='READY','Revision worker establishes stale snapshot');foreach($workers as [$proc,$pipes]){fwrite($pipes[0],"GO\n");fclose($pipes[0]);}$results=[];foreach($workers as [$proc,$pipes]){$results[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0&&$err==='','Revision worker completes cleanly');}check(count(array_filter($results,fn($r)=>str_starts_with($r,'DONE:')))===1&&in_array('BLOCKED:409',$results,true),'Exactly one concurrent fabrication successor is created');
 foreach(['/fabrication-documents','/fabrication-documents/create?work_order_id='.$wo['id'],'/fabrication-documents/create?kind=glass&work_order_id='.$gr['work_order_id'],'/fabrication-documents/'.$cut,'/fabrication-documents/'.$draft.'/edit','/fabrication-documents/'.$draft.'/pieces/create','/fabrication-documents/'.$cut.'/optimization','/fabrication-documents/'.$glass,'/import/fabrication_pieces','/import/product_cut_rules','/products/'.$product.'/cut-rules/create','/products/'.$product] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Warning:')&&!str_contains($body,'Fatal error'),'Fabrication page renders '.$url);labelledControls($body,$url);}
 foreach(['product_cut_rules','fabrication_plans','fabrication_plan_items'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format,$sid);check($status===200&&strlen($body)>100,'Fabrication export '.$list.' '.$format);}
 foreach([$cut,$draft,$glass] as $id){[$status,$body]=http('/fabrication-documents/'.$id.'/pdf',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Company fabrication PDF '.$id);file_put_contents('/tmp/fabrication-'.$id.'.pdf',$body);}[$status,$body]=http('/fabrication-documents/'.$cut.'/pdf?optimization=1',$sid);check($status===200&&str_starts_with($body,'%PDF'),'Optimization PDF');file_put_contents('/tmp/fabrication-optimization.pdf',$body);
 check(http('/fabrication-documents/'.$draft.'/submit',$sid,[])[0]===403,'Fabrication submission requires CSRF');check(!str_contains(json_encode(Menu::build()),'Cutting lists and glass orders'),'Fabrication pages remain inside work-order navigation');[$status,$body]=http('/work-orders',$sid);check(str_contains($body,'Cutting lists and glass orders'),'Work-order register provides the suppressed sidebar destination');echo "All fabrication checks passed.\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();$act($admin);if($persistent){foreach(DB::all('SELECT id FROM fabrication_plans WHERE previous_id=?',[$persistent]) as $child){DB::run('DELETE FROM fabrication_plan_items WHERE plan_id=?',[$child['id']]);DB::run('DELETE FROM fabrication_plans WHERE id=?',[$child['id']]);Search::remove('fabrication_plan',(int)$child['id']);}DB::run('DELETE FROM fabrication_plans WHERE id=?',[$persistent]);Search::remove('fabrication_plan',$persistent);}session_id($sid);App::startSession();session_destroy();ob_end_flush();}
