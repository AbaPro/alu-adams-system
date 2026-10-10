<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/budgets.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Menu, Router, Storage};
use App\Modules\Commercial\{LeadRepository, QuotationRepository};
use App\Core\Approval;
use App\Modules\Clients\ClientRepository;
use App\Core\{Alarms};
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
    session_id('budgets-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Budgets\BudgetRepository as R;
use App\Core\{Importer, Settings};
use App\Modules\Projects\ProjectRepository as P;
Router::load();
if (($argv[1] ?? '')==='--worker') {
    $_SESSION=['user_id'=>(int)$argv[2]];
    $proposal=['source_type'=>'pr','source_id'=>(int)$argv[4],'source_line'=>'race','committed_qty'=>'6','committed_amount'=>'600','actual_qty'=>'0','actual_amount'=>'0'];
    try { R::recordConsumption((int)$argv[3],$proposal); echo "POSTED"; } catch (HttpException $e) { echo "REJECTED:" . $e->status; }
    ob_end_flush(); exit;
}
$stamp=bin2hex(random_bytes(6)); $users=$roles=$sessions=$projects=$clients=$paths=$uploads=[];
try {
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$sid,$token]=sessionFor($admin); $sessions[]=$sid;
    foreach (['pm'=>['projects.budget.view'=>'assigned','projects.budget.create'=>'assigned','projects.budget.edit'=>'assigned','projects.budget.submit'=>'assigned','projects.budget.request_extension'=>'assigned','projects.budget.export'=>'assigned','projects.budget.import'=>'assigned','projects.view'=>'assigned'], 'other'=>['projects.budget.view'=>'assigned','projects.budget.request_extension'=>'assigned','projects.budget.export'=>'assigned'], 'viewer'=>['projects.budget.view'=>'all'], 'approver'=>['projects.budget.approve'=>'all','projects.budget.approve_extension'=>'all'], 'denied'=>[]] as $kind=>$grants) {
        $role=DB::insert('roles',['name'=>'Budgets test ' . $kind,'slug'=>'budget-test-' . $kind . '-' . $stamp]); $roles[]=$role;
        foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $user=DB::insert('users',['name'=>'Budgets test ' . $kind,'username'=>'budget-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$user;
        [$s,$t]=sessionFor($user); $sessions[]=$s; $actors[$kind]=[$s,$t,$user];
    }
    $_SESSION=['user_id'=>$admin];
    $client=ClientRepository::save(['code'=>'BD-C-' . $stamp,'name'=>'Budget client ' . $stamp,'type'=>'contractor']); $clients[]=$client;
    $projectBase=['code'=>'BD-P-' . $stamp,'name'=>'Budget project ' . $stamp,'client_id'=>$client,'project_manager_id'=>$actors['pm'][2],'status'=>'active','stage'=>'estimation'];
    $project=P::save($projectBase); $projects[]=$project;
    [$status]=http('/budgets',$actors['pm'][0],['project_id'=>$project,'notes'=>'Cost plan']); check($status===403,'Budget CSRF protection');
    [$status]=http('/budgets',$actors['pm'][0],['project_id'=>$project,'notes'=>'Cost plan','_token'=>$actors['pm'][1]]); $id=(int)DB::value('SELECT id FROM project_budgets WHERE project_id=?',[$project]); check($status===302 && $id,'Assigned PM creates project budget');
    [$status]=http('/budgets',$sid,['project_id'=>$project,'_token'=>$token]); check($status===409,'Cannot replace budget with another version');
    [$status]=http('/budgets/' . $id . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); check($status===422,'Empty budget cannot submit');
    $base=['category'=>'aluminium','description'=>'Aluminium allocation ' . $stamp,'qty'=>'10.000','unit'=>'bar','weight_kg'=>'30.125','amount'=>'1000.00','warn_pct'=>'80'];
    [$status]=http('/budgets/' . $id . '/lines',$actors['pm'][0],$base+['_token'=>$actors['pm'][1]]); $line=(int)DB::value('SELECT id FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL',[$id]); check($status===302 && $line && R::find($id)['total']==='1000.00','Draft line and decimal total created');
    foreach (['amount'=>'1.001','qty'=>'1.0001','warn_pct'=>'0','category'=>'unknown','effective_amount'=>'9999'] as $k=>$v) { [$status]=http('/budgets/' . $id . '/lines',$sid,array_replace($base,[$k=>$v,'_token'=>$token])); check($status===422,'Invalid line field blocked: ' . $k); }
    [$status]=http('/budgets/' . $id . '/lines',$sid,array_replace($base,['amount'=>'9999999999999.99','_token'=>$token])); check($status===422 && count(R::lines($id))===1,'Budget total overflow rolls back added line');
    [$status]=http('/budgets/' . $id,$actors['other'][0]); check($status===404,'Unassigned user cannot view budget');
    [$status]=http('/budgets/' . $id,$actors['viewer'][0]); check($status===200,'Read-only budget viewer');
    [$status]=http('/budgets/' . $id . '/edit',$actors['viewer'][0]); check($status===403,'Read-only viewer cannot edit');
    $proposal=['source_type'=>'pr','source_id'=>$project,'source_line'=>'one','committed_qty'=>'8','committed_amount'=>'800','actual_qty'=>'0','actual_amount'=>'0'];
    rejects(fn()=>R::recordConsumption($line,$proposal),409,'Unapproved budgets cannot be consumed');
    foreach (['/budgets/' . $id,'/budgets/' . $id . '/edit','/budgets/' . $id . '/lines/create','/budgets/' . $id . '/lines/' . $line . '/edit'] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:'),'Budget form rendered: ' . $path); labelledControls($body,$path); }
    $pdf=tempnam('/tmp','bd-doc-'); $uploads[]=$pdf; $mpdf=new \Mpdf\Mpdf(['tempDir'=>BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Budget costing paper</p>'); file_put_contents($pdf,$mpdf->Output('','S'));
    [$status]=http('/files/upload',$actors['pm'][0],['_token'=>$actors['pm'][1],'entity_type'=>'project_budget','entity_id'=>$id,'files[0]'=>new CURLFile($pdf,'application/pdf','costs.pdf')],true); $file=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=?',['project_budget',$id]); if ($file) { $paths[]=[$file['disk'],$file['path']]; } check($status===302 && $file,'Draft budget document upload');
    [$status]=http('/budgets/' . $id . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)R::find($id)['approval_id']; check($status===302 && $a,'Initial budget submitted for finance approval');
    [$status]=http('/budgets/' . $id . '/lines',$sid,$base+['_token'=>$token]); check($status===409,'Pending budget lines locked');
    [$status]=http('/files/' . $file['id'] . '/delete',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Attempt to remove pending budget documents']); check($status===403,'Submitted budget documents locked');
    [$status]=http('/approvals/' . $a . '/decide',$actors['pm'][0],['_token'=>$actors['pm'][1],'decision'=>'approve']); check($status===403,'Requester cannot approve own budget');
    [$status]=http('/approvals/' . $a . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw to confirm draft line allocations']); check($status===302 && R::find($id)['status']==='draft','Withdrawal unlocks draft budget');
    [$status]=http('/budgets/' . $id . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)R::find($id)['approval_id'];
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'Please confirm the allocated aluminium cost.']); check($status===302 && R::find($id)['status']==='rejected','Rejected budget remains inactive');
    [$status]=http('/budgets/' . $id . '/reopen',$actors['pm'][0],['_token'=>$actors['pm'][1],'reopen_reason'=>'Revised costing has now been confirmed.']); check($status===302 && R::find($id)['status']==='draft','Rejected budget returns to draft with reason');
    [$status]=http('/budgets/' . $id . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)R::find($id)['approval_id'];
    [$status]=http('/approvals/' . $a,$actors['approver'][0]); check($status===200,'Global finance authority reviews approval without budget view');
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::find($id)['status']==='approved','Finance activates budget');
    [$status]=http('/budgets/' . $id . '/lines/' . $line,$sid,$base+['_token'=>$token,'reason'=>'Attempt changing locked budget limit']); check($status===409,'Approved original lines cannot be edited');
    [$status]=http('/budgets/' . $id . '/delete',$sid,['_token'=>$token,'deletion_reason'=>'Attempt deleting approved financial history']); check($status===409,'Approved budget cannot be deleted');
    $c=R::recordConsumption($line,$proposal); check(R::usage($line)===['qty'=>'8.000','amount'=>'800.00'],'Commitments count toward consumption');
    check(R::recordConsumption($line,$proposal)===$c && R::usage($line)['qty']==='8.000','Source replay is idempotent');
    $fulfilled=array_replace($proposal,['actual_qty'=>'5','actual_amount'=>'500']);
    rejects(fn()=>R::recordConsumption($line,$fulfilled),422,'Changing source totals requires justification');
    R::recordConsumption($line,$fulfilled,'Posted partial receipt and payment for allocation.'); check(R::usage($line)['qty']==='8.000' && R::usage($line)['amount']==='800.00','Committed and fulfilled allocation is not counted twice');
    $rule='test_budget_warn_' . $stamp; $items=array_values(array_filter(R::warningItems(),fn($i)=>(int)$i['entity_id']===$id)); check(count($items)===1 && in_array($actors['pm'][2],$items[0]['recipients'],true),'A1 warning at configured threshold includes authorized PM');
    foreach ($items as &$item) { $item['recipients']=array_values(array_intersect($item['recipients'],$users)); } unset($item);
    check(Alarms::sync($rule,$items)===[1,0] && Alarms::sync($rule,$items)===[0,0],'Budget warnings deduplicate');
    $blocked=array_replace($proposal,['source_line'=>'two','committed_qty'=>'3','committed_amount'=>'300']);
    rejects(fn()=>R::recordConsumption($line,$blocked),409,'Over-budget quantity and amount blocked'); check(R::usage($line)['qty']==='8.000' && !DB::value('SELECT id FROM budget_consumption WHERE source_id=? AND source_line=?',[$project,'two']),'Blocked posting does not persist consumption');
    $blockedItems=array_values(array_filter(R::blockedItems(),fn($i)=>(int)$i['entity_id']===$id)); check(count($blockedItems)===1 && $blockedItems[0]['severity']==='critical','A2 blocked attempt persists outside rejected transaction');
    $bRule='test_budget_block_' . $stamp; foreach ($blockedItems as &$item) { $item['recipients']=array_values(array_intersect($item['recipients'],$users)); } unset($item); check(Alarms::sync($bRule,$blockedItems)===[1,0],'A2 private alarm raised');
    $ext=['extra_qty'=>'5','extra_amount'=>'500.01','reason'=>'Additional windows require additional project allocation.'];
    [$status]=http('/budget-lines/' . $line . '/extensions',$actors['pm'][0],$ext+['_token'=>$actors['pm'][1]]); $e=(int)DB::value('SELECT MAX(id) FROM budget_extensions WHERE budget_line_id=?',[$line]); check($status===302 && $e,'PM saves budget amendment proposal');
    foreach ([['extra_qty'=>'-1'],['extra_amount'=>'1.001'],['extra_qty'=>'0','extra_amount'=>'0'],['status'=>'approved']] as $bad) { [$status]=http('/budget-extensions/' . $e,$sid,array_replace($ext,$bad,['_token'=>$token])); check($status===422,'Invalid or forged extension rejected'); }
    foreach (['/budget-lines/' . $line . '/extensions/create','/budget-extensions/' . $e,'/budget-extensions/' . $e . '/edit'] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:'),'Budget extension form rendered'); labelledControls($body,$path); }
    [$status]=http('/budget-extensions/' . $e . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $ae=(int)R::extension($e)['approval_id']; check($status===302 && R::limits(R::line($line))['amount']==='1000.00','Pending amendment does not increase limits');
    $other=R::saveExtension($line,$ext); rejects(fn()=>R::submitExtension($other),409,'One pending amendment per line');
    [$status]=http('/budget-extensions/' . $e,$sid,$ext+['_token'=>$token]); check($status===409,'Pending amendment immutable');
    [$status]=http('/approvals/' . $ae . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw amendment to confirm quantity figures']); check($status===302 && R::extension($e)['status']==='draft','Amendment withdrawal unlocks draft');
    [$status]=http('/budget-extensions/' . $e . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $ae=(int)R::extension($e)['approval_id'];
    [$status]=http('/approvals/' . $ae . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::limits(R::line($line))===['qty'=>'15.000','amount'=>'1500.01'],'Finance approval adds amendment limits');
    check(R::find($id)['total']==='1000.00' && R::line($line)['amount']==='1000.00' && R::totals($id)['effective_total']==='1500.01','Original budget and line amounts remain immutable');
    rejects(fn()=>R::submitExtension($other),409,'Stale amendment draft must refresh before submit');
    R::saveExtension($line,$ext,$other); $ao=R::submitExtension($other);
    [$status]=http('/approvals/' . $ao . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'No additional allocation has been agreed.']); check($status===302 && R::limits(R::line($line))['amount']==='1500.01','Rejected amendment never increases limits');
    check(!array_filter(R::blockedItems(),fn($i)=>(int)$i['entity_id']===$id) && Alarms::sync($bRule,[])===[0,1],'Approved extension resolves blocked attempt alarm');
    check(!array_filter(R::warningItems(),fn($i)=>(int)$i['entity_id']===$id) && Alarms::sync($rule,[])===[0,1],'Increased capacity resolves old warning');
    R::recordConsumption($line,$blocked); check(R::usage($line)['qty']==='11.000','Approved amendment permits previously blocked allocation');
    $huge=array_replace($proposal,['source_line'=>'money-only','committed_qty'=>'0','committed_amount'=>'500']); rejects(fn()=>R::recordConsumption($line,$huge),409,'Amount guard independent of quantity');
    $huge=array_replace($proposal,['source_line'=>'qty-only','committed_qty'=>'5','committed_amount'=>'0']); rejects(fn()=>R::recordConsumption($line,$huge),409,'Quantity guard independent of amount');
    R::clearBlockedAttempts($line,$huge,'Cancelled the rejected quantity request after client review.');
    check(!DB::value('SELECT id FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL AND proposal_json LIKE ?',[$line,'%qty-only%']),'Cancelling unposted source resolves its blocked attempts');
    R::releaseConsumption($c,'Cancelled source allocation after client instruction.'); check(R::usage($line)['qty']==='3.000','Cancellation releases consumption with audit');
    $draftProject=P::save(array_replace($projectBase,['code'=>'BD-DRAFT-' . $stamp])); $projects[]=$draftProject; $draft=R::create(['project_id'=>$draftProject]);
    $def=Importer::definition('budget_lines'); $row=$base+['project_code'=>'BD-DRAFT-' . $stamp];
    check(Importer::validate($def,[2=>$row])===[] && Importer::commit($def,[2=>$row])['created']===1,'Budget line import resolves draft project');
    $count=count(R::lines($draft)); rejects(fn()=>Importer::commit($def,[2=>$row,3=>array_replace($row,['amount'=>'-1'])]),422,'Budget import fails atomically'); check(count(R::lines($draft))===$count,'No partial imported budget lines');
    check(Importer::validate($def,[2=>array_replace($row,['project_code'=>$projectBase['code']])])!==[],'Import cannot overwrite approved limits');
    [$status,$body]=http('/import/budget_lines/template',$sid); check($status===200 && str_starts_with($body,'PK'),'Budget import XLSX template');
    $csv=tempnam('/tmp','bd-import-'); $uploads[]=$csv; file_put_contents($csv,"Project code,Budget category,Description,Original quantity,Unit,Original amount\nBD-DRAFT-$stamp,glass,Imported glass,5,piece,100\n");
    [$status,$body]=http('/import/budget_lines/preview',$sid,['_token'=>$token,'file'=>new CURLFile($csv,'text/csv','budget.csv')],true); preg_match('/name="token" value="([a-f0-9]+)"/',$body,$m); check($status===200 && isset($m[1]) && str_contains($body,'Ready'),'HTTP budget import preview');
    [$status]=http('/import/budget_lines/commit',$sid,['_token'=>$token,'token'=>$m[1]]); check($status===302 && count(R::lines($draft))===$count+1,'HTTP budget import commit');
    foreach (['budgets','budget_lines','budget_extensions','budget_consumption'] as $list) {
        [$status,$body]=http('/lists/' . $list . '/data?draw=1&start=0&length=20',$actors['other'][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'Scoped budget list: ' . $list);
        foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/' . $list . '/export?format=' . $format,$sid); check($status===200 && strlen($body)>50,'Budget export: ' . $list . ' ' . $format); }
    }
    [$status,$body]=http('/budgets/' . $id . '/pdf',$actors['pm'][0]); check($status===200 && str_starts_with($body,'%PDF-'),'Scoped budget PDF');
    [$status]=http('/budgets/' . $id . '/pdf',$actors['viewer'][0]); check($status===403,'PDF needs independent export permission');
    [$status,$body]=http('/budgets',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('budgets.index') . '"'),'Budget-only sidebar fallback');
    $menu=array_merge(...array_column(Menu::build(),'items')); check(!array_filter($menu,fn($i)=>$i['route']==='budgets.index'),'Budgets use accessible Projects instead of duplicate sidebar link');
    [$status,$body]=http('/projects',$sid); check($status===200 && str_contains($body,route('budgets.index')),'Project list links to budgets');
    P::save(array_replace($projectBase,['project_manager_id'=>$actors['other'][2]]),$project); [$status]=http('/budgets/' . $id,$actors['pm'][0]); check($status===404,'Live reassignment revokes budget access'); P::save($projectBase,$project);
    // Competing independent processes start from the same 10-unit budget; only one 6-unit posting can fit.
    $raceLine=R::saveLine($draft,array_replace($base,['description'=>'Race guard ' . $stamp]));
    DB::update('project_budgets',['status'=>'approved'],'id=?',[$draft]);
    rejects(fn()=>R::recordConsumption($raceLine,$proposal,'Attempt to move allocation to another line.'),409,'Source allocation cannot silently move between budget lines');
    $commands=[]; foreach ([1,2] as $n) { $commands[]=proc_open(['php',__FILE__,'--worker',(string)$admin,(string)$raceLine,(string)($draftProject*10+$n)],[1=>['pipe','w'],2=>['pipe','w']],$pipes); $workerPipes[]=$pipes; }
    $results=[]; foreach ($commands as $n=>$process) { $results[]=stream_get_contents($workerPipes[$n][1]); $errors=stream_get_contents($workerPipes[$n][2]); fclose($workerPipes[$n][1]); fclose($workerPipes[$n][2]); check(proc_close($process)===0 && $errors==='','Concurrency worker completed'); }
    sort($results); check($results===['POSTED','REJECTED:409'] && R::usage($raceLine)['qty']==='6.000','Concurrent postings serialize and cannot overspend');
    $cache=new ReflectionProperty(Settings::class,'values'); $savedSettings=$cache->getValue();
    try {
        $cache->setValue(null,array_replace($savedSettings ?? [],['budget.count_committed'=>'0','budget.block_at_pct'=>'200']));
        check(R::usage($line)['qty']==='0.000','Disabling commitments leaves actual-only consumption');
        $actualOver=array_replace($proposal,['source_line'=>'actual-limit','actual_qty'=>'16','actual_amount'=>'1600']);
        rejects(fn()=>R::recordConsumption($line,$actualOver),409,'Actual limits remain hard at 100% despite disabled commitments and larger setting');
    } finally { $cache->setValue(null,$savedSettings); }
    $outer=array_replace($proposal,['source_id'=>$draftProject*10+3,'source_line'=>'outer-transaction','committed_qty'=>'6','committed_amount'=>'600']);
    $notes=R::find($draft)['notes'];
    rejects(fn()=>DB::transaction(function () use ($draft,$raceLine,$outer) {
        DB::update('project_budgets',['notes'=>'Fixture source change that must roll back'],'id=?',[$draft]);
        R::recordConsumption($raceLine,$outer);
    }),409,'Budget guard rejects posting within a source transaction');
    check(R::find($draft)['notes']===$notes && R::usage($raceLine)['qty']==='6.000','Rejected source transaction rolls back its other writes');
    R::recordBlockedAttempt($raceLine,$outer);
    check(DB::value('SELECT id FROM budget_blocks WHERE budget_line_id=? AND proposal_json LIKE ?',[$raceLine,'%outer-transaction%'])!==null,'Source caller retains blocked attempt after outer rollback');
    check(DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type='project_budget' AND entity_id=?",[$id])>5,'Budget lifecycle changes audited');
    echo "All budget checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($projects as $project) {
        foreach (DB::all('SELECT id FROM project_budgets WHERE project_id=?',[$project]) as $b) {
            foreach (DB::all('SELECT e.id FROM budget_extensions e JOIN budget_lines l ON l.id=e.budget_line_id WHERE l.budget_id=?',[$b['id']]) as $e) {
                DB::update('budget_extensions',['approval_id'=>null],'id=?',[$e['id']]);
                foreach (DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',['budget_extension',$e['id']]) as $a) { DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
                foreach (['attachments','notifications'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['budget_extension',$e['id']]); }
                DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ? AND html LIKE ?',['%Budget extension #' . $e['id'],'%']);
            }
            foreach (['budget_blocks','budget_consumption','budget_extensions'] as $table) { DB::run("DELETE t FROM `$table` t JOIN budget_lines l ON l.id=t.budget_line_id WHERE l.budget_id=?",[$b['id']]); }
            DB::run('DELETE FROM budget_lines WHERE budget_id=?',[$b['id']]); DB::update('project_budgets',['approval_id'=>null],'id=?',[$b['id']]);
            foreach (DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',['project_budget',$b['id']]) as $a) { DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
            DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ? AND html LIKE ?',['%Project budget #' . $b['id'],'%']);
            foreach (['attachments','notifications','alarms','search_index'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['project_budget',$b['id']]); }
            DB::run('DELETE FROM project_budgets WHERE id=?',[$b['id']]);
        }
        DB::run('DELETE FROM user_project_access WHERE project_id=?',[$project]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$project]); DB::run('DELETE FROM projects WHERE id=?',[$project]);
    }
    foreach ($clients as $c) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]); DB::run('DELETE FROM clients WHERE id=?',[$c]); }
    foreach ($users as $u) { DB::run('DELETE FROM notifications WHERE user_id=?',[$u]); DB::run('DELETE FROM users WHERE id=?',[$u]); }
    foreach ($roles as $r) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]); DB::run('DELETE FROM roles WHERE id=?',[$r]); }
    foreach ($sessions as $s) { session_id($s); App::startSession(); session_destroy(); }
    foreach ($paths as [$disk,$path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $p) { if (is_file($p)) { unlink($p); } }
    ob_end_flush();
}
