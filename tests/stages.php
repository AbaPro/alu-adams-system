<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/stages.php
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
    session_id('stages-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Stages\StageRepository as R;
use App\Core\Importer;
use App\Modules\Projects\ProjectRepository as P;
Router::load();
$stamp=bin2hex(random_bytes(6)); $users=$roles=$sessions=$projects=$clients=[];
try {
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$sid,$token]=sessionFor($admin); $sessions[]=$sid;
    foreach (['pm'=>['projects.stages.view'=>'assigned','projects.stages.plan'=>'assigned','projects.stages.complete'=>'assigned','projects.stages.complete_late'=>'assigned','projects.stages.export'=>'assigned','projects.stages.import'=>'assigned','projects.view'=>'assigned','projects.edit'=>'assigned'], 'tech'=>['projects.stages.view'=>'assigned','projects.stages.complete'=>'assigned','projects.view'=>'assigned'], 'other'=>['projects.stages.view'=>'assigned','projects.stages.export'=>'assigned'], 'viewer'=>['projects.stages.view'=>'all'], 'approver'=>['approvals.late_action.approve'=>'all'], 'denied'=>[]] as $kind=>$grants) {
        $role=DB::insert('roles',['name'=>'Stages test ' . $kind,'slug'=>'stages-test-' . $kind . '-' . $stamp]); $roles[]=$role;
        foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $user=DB::insert('users',['name'=>'Stages test ' . $kind,'username'=>'stages-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$user;
        [$s,$t]=sessionFor($user); $sessions[]=$s; $actors[$kind]=[$s,$t,$user];
    }
    $_SESSION=['user_id'=>$admin];
    $client=ClientRepository::save(['code'=>'SG-C-' . $stamp,'name'=>'Stage client ' . $stamp,'type'=>'contractor']); $clients[]=$client;
    $base=['code'=>'SG-P-' . $stamp,'name'=>'Stage project ' . $stamp,'client_id'=>$client,'project_manager_id'=>$actors['pm'][2],'status'=>'active','stage'=>'estimation'];
    $project=P::save($base); $projects[]=$project;
    $member=P::saveChild($project,'members',['user_id'=>$actors['tech'][2],'role_in_project'=>'Stage owner']);
    $plan=['project_id'=>$project,'stage_key'=>'estimation','owner_user_id'=>$actors['pm'][2],'planned_start'=>date('Y-m-d',strtotime('-10 days')),'due_at'=>date('Y-m-d',strtotime('-1 day')),'notes'=>'Stage plan ' . $stamp];
    [$status]=http('/project-stages',$actors['pm'][0],$plan); check($status===403,'Stage CSRF protection');
    [$status]=http('/project-stages',$actors['pm'][0],$plan+['_token'=>$actors['pm'][1]]); $late=(int)DB::value('SELECT id FROM project_stages WHERE project_id=? AND stage_key=?',[$project,'estimation']); check($status===302 && $late,'PM creates stage plan');
    [$status]=http('/project-stages',$sid,$plan+['_token'=>$token]); check($status===422,'Duplicate stage plan rejected');
    [$status]=http('/project-stages',$sid,array_replace($plan,['stage_key'=>'contract','owner_user_id'=>$actors['other'][2],'_token'=>$token])); check($status===422,'Stage owner must be active project member');
    [$status]=http('/project-stages',$sid,array_replace($plan,['stage_key'=>'contract','planned_start'=>date('Y-m-d'),'_token'=>$token])); check($status===422,'Due date cannot precede planned start');
    [$status]=http('/project-stages',$sid,array_replace($plan,['stage_key'=>'contract','status'=>'completed','_token'=>$token])); check($status===422,'Actual workflow fields cannot be forged');
    $future=array_replace($plan,['stage_key'=>'contract','owner_user_id'=>$actors['tech'][2],'planned_start'=>date('Y-m-d'),'due_at'=>date('Y-m-d',strtotime('+7 days'))]); $onTime=R::save($future);
    foreach (['/project-stages/' . $late,'/project-stages/' . $onTime,'/project-stages/' . $onTime . '/edit','/project-stages/create?project_id=' . $project,'/projects/' . $project] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:'),'Stage form/timeline rendered: ' . $path); labelledControls($body,$path); }
    [$status]=http('/project-stages/' . $late,$actors['other'][0]); check($status===404,'Unassigned actor cannot view stage');
    [$status]=http('/project-stages/' . $late . '/start',$actors['viewer'][0],['_token'=>$actors['viewer'][1]]); check($status===403,'Read-only actor cannot start stage');
    [$status]=http('/project-stages/' . $late,$sid,array_replace($plan,['due_at'=>date('Y-m-d',strtotime('+30 days')),'reason'=>'Attempt postponing an overdue deadline','_token'=>$token])); check($status===409,'Overdue deadline cannot be moved to bypass late approval');
    [$status]=http('/project-stages/' . $late . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt removing an overdue obligation']); check($status===409,'Overdue plan cannot be silently removed');
    [$status]=http('/projects/' . $project,$sid,array_replace($base,['stage'=>'closing','_token'=>$token])); check($status===422,'Project stage cannot bypass its stage plan');
    [$status]=http('/projects/' . $project,$sid,array_replace($base,['status'=>'closed','_token'=>$token])); check($status===422,'Project cannot close with unfinished stages');
    [$status]=http('/project-stages/' . $onTime . '/start',$actors['tech'][0],['_token'=>$actors['tech'][1],'started_at'=>'2000-01-01']); check($status===302 && substr(R::find($onTime)['started_at'],0,10)===date('Y-m-d'),'Starting records server time');
    [$status]=http('/project-stages/' . $onTime,$sid,$future+['_token'=>$token,'reason'=>'Attempt editing a started deadline']); check($status===409,'Started plans lock dates and identity');
    [$status]=http('/project-stages/' . $onTime . '/complete',$actors['tech'][0],['_token'=>$actors['tech'][1],'completed_at'=>'2000-01-01']); check($status===302 && R::find($onTime)['status']==='completed' && !R::find($onTime)['completed_late'],'On-time completion uses server time without approval');
    [$status]=http('/project-stages/' . $late . '/start',$actors['tech'][0],['_token'=>$actors['tech'][1]]); check($status===302,'Stage can start after due date but remains overdue');
    [$status]=http('/project-stages/' . $late . '/complete',$actors['tech'][0],['_token'=>$actors['tech'][1],'completion_reason'=>'Late work completed after client clarification']); check($status===403,'Late completion needs its separate scoped permission');
    [$status]=http('/project-stages/' . $late . '/complete',$actors['pm'][0],['_token'=>$actors['pm'][1],'completion_reason'=>'short']); check($status===422,'Late completion requires meaningful justification');
    $rule='test_stage_' . $stamp; $items=array_values(array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$late)); check(count($items)===1 && $items[0]['severity']==='critical' && in_array($actors['pm'][2],$items[0]['recipients'],true),'A11 overdue alarm includes authorized manager');
    foreach ($items as &$item) { $item['recipients']=array_values(array_intersect($item['recipients'],$users)); } unset($item); check(Alarms::sync($rule,$items)===[1,0] && Alarms::sync($rule,$items)===[0,0],'A11 alarms deduplicate');
    [$status,$body]=http('/',$actors['pm'][0]); if ($status!==200) { throw new RuntimeException('Dashboard HTTP ' . $status . ': ' . strip_tags($body)); } check(str_contains($body,route('stages.show',['id'=>$late])) && !str_contains($body,route('stages.show',['id'=>$onTime])) && str_contains($body,'Calendar view'),'Dashboard includes scoped open deadlines and calendar');
    [$status,$body]=http('/',$actors['other'][0]); check($status===200 && !str_contains($body,route('stages.show',['id'=>$late])),'Dashboard excludes inaccessible project stages');
    [$status]=http('/project-stages/' . $late . '/complete',$actors['pm'][0],['_token'=>$actors['pm'][1],'completion_reason'=>'Work finished after resolving site access issues.']); $a=(int)R::find($late)['late_approval_id']; check($status===302 && $a && R::find($late)['status']==='pending_late' && R::find($late)['completed_at']===null,'Late completion waits for Operations approval');
    [$status]=http('/approvals/' . $a . '/decide',$actors['pm'][0],['_token'=>$actors['pm'][1],'decision'=>'approve']); check($status===403,'Requester cannot approve own late completion');
    [$status,$body]=http('/',$actors['approver'][0]); check($status===200 && str_contains($body,route('approvals.show',['id'=>$a])),'Approver dashboard includes authorized approval due date');
    DB::run('INSERT INTO user_permissions (user_id,permission_id,effect,scope) SELECT ?,id,?,? FROM permissions WHERE `key`=?',[$actors['approver'][2],'deny','all','approvals.late_action.approve']);
    [$status,$body]=http('/',$actors['approver'][0]); check($status===200 && !str_contains($body,route('approvals.show',['id'=>$a])),'Explicit deny removes approval deadline and inbox visibility');
    DB::run('DELETE FROM user_permissions WHERE user_id=?',[$actors['approver'][2]]);
    [$status]=http('/approvals/' . $a . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw completion to confirm site readiness']); check($status===302 && R::find($late)['status']==='in_progress','Withdrawal returns stage to progress');
    [$status]=http('/project-stages/' . $late . '/complete',$actors['pm'][0],['_token'=>$actors['pm'][1],'completion_reason'=>'Site work completion submitted with additional evidence']); $a=(int)R::find($late)['late_approval_id'];
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'Please confirm final site inspection before completion']); check($status===302 && R::find($late)['status']==='in_progress' && R::find($late)['completed_at']===null,'Rejection preserves incomplete stage');
    [$status]=http('/project-stages/' . $late . '/complete',$actors['pm'][0],['_token'=>$actors['pm'][1],'completion_reason'=>'Final site inspection now confirms completion']); $a=(int)R::find($late)['late_approval_id']; $requested=R::find($late)['completion_requested_at'];
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::find($late)['status']==='completed' && R::find($late)['completed_late'] && R::find($late)['completed_at']===$requested,'Approval completes late stage using its original requested time');
    check(!array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$late) && Alarms::sync($rule,[])===[0,1],'Completed stage resolves overdue reminder');
    check(P::find($project)['stage']==='contract','Project stage reflects ordered plan progress');
    $new=R::save(array_replace($future,['stage_key'=>'shop_drawings','owner_user_id'=>$actors['pm'][2]]));
    $defs=Importer::definition('project_stages'); $row=array_replace($future,['project_id'=>$base['code'],'stage_key'=>'mto','owner_user_id'=>'stages-test-pm-' . $stamp]);
    check(Importer::validate($defs,[2=>$row])===[] && Importer::commit($defs,[2=>$row])['created']===1,'Stage import resolves project and active owner');
    $bad=array_replace($row,['stage_key'=>'procurement']); rejects(fn()=>Importer::commit($defs,[2=>$bad,3=>array_replace($bad,['stage_key'=>'production','owner_user_id'=>'missing'])]),422,'Stage import fails atomically'); check(!array_filter(R::forProject($project),fn($s)=>$s['stage_key']==='procurement'),'No partial stage import remains');
    [$status,$body]=http('/import/project_stages/template',$sid); check($status===200 && str_starts_with($body,'PK'),'Stage plan import template');
    [$status,$body]=http('/lists/project_stages/data?draw=1&start=0&length=20',$actors['other'][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'Stage list uses live assignment scope');
    foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/project_stages/export?format=' . $format,$sid); check($status===200 && strlen($body)>50,'Stage export ' . $format); }
    [$status,$body]=http('/lists/project_stages/data?draw=1&start=0&length=20&f[deadline]=overdue',$sid); check($status===200 && !str_contains($body,'SG-P-' . $stamp),'Completed stages excluded from overdue quick filter');
    [$status,$body]=http('/project-stages',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('stages.index') . '"'),'Stage-only sidebar fallback');
    $menus=array_merge(...array_column(Menu::build(),'items')); check(!array_filter($menus,fn($i)=>$i['route']==='stages.index'),'Stages stay inside Projects navigation');
    $p=P::find($project); P::save(array_replace($p,['project_manager_id'=>$actors['other'][2]]),$project);
    [$status]=http('/project-stages/' . $new,$actors['pm'][0]); check($status===404,'Manager reassignment revokes stage access');
    [$status]=http('/project-stages/' . $new,$actors['other'][0]); check($status===200,'New manager gains assigned stage view');
    echo "All stage checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($projects as $project) {
        foreach (DB::all('SELECT id FROM project_stages WHERE project_id=?',[$project]) as $s) {
            DB::update('project_stages',['late_approval_id'=>null],'id=?',[$s['id']]);
            foreach (DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',['project_stage',$s['id']]) as $a) { DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
            DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%Late stage completion #' . $s['id']]);
            foreach (['notifications','alarms','search_index'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['project_stage',$s['id']]); }
        }
        DB::run('DELETE FROM project_stages WHERE project_id=?',[$project]); DB::run('DELETE FROM project_members WHERE project_id=?',[$project]); DB::run('DELETE FROM user_project_access WHERE project_id=?',[$project]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$project]); DB::run('DELETE FROM projects WHERE id=?',[$project]);
    }
    foreach ($clients as $c) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]); DB::run('DELETE FROM clients WHERE id=?',[$c]); }
    foreach ($users as $u) { DB::run('DELETE FROM notifications WHERE user_id=?',[$u]); DB::run('DELETE FROM user_permissions WHERE user_id=?',[$u]); DB::run('DELETE FROM users WHERE id=?',[$u]); }
    foreach ($roles as $r) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]); DB::run('DELETE FROM roles WHERE id=?',[$r]); }
    foreach ($sessions as $s) { session_id($s); App::startSession(); session_destroy(); }
    ob_end_flush();
}
