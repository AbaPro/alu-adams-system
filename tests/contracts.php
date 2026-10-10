<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/contracts.php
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
    session_id('contracts-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Contracts\ContractRepository as R;
use App\Modules\Projects\ProjectRepository as P;
Router::load();
$stamp=bin2hex(random_bytes(6)); $users=$roles=$sessions=$projects=$clients=$paths=$uploads=[];
try {
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$sid,$token]=sessionFor($admin); $sessions[]=$sid;
    foreach (['pm'=>['contracts.view'=>'assigned','contracts.extend'=>'assigned','contracts.export'=>'assigned','projects.view'=>'assigned'], 'other'=>['contracts.view'=>'assigned','contracts.extend'=>'assigned','contracts.export'=>'assigned'], 'viewer'=>['contracts.view'=>'all'], 'approver'=>['contracts.approve_extension'=>'all'], 'denied'=>[]] as $kind=>$grants) {
        $role=DB::insert('roles',['name'=>'Contracts test ' . $kind,'slug'=>'contract-test-' . $kind . '-' . $stamp]); $roles[]=$role;
        foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $user=DB::insert('users',['name'=>'Contracts test ' . $kind,'username'=>'contract-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$user;
        [$s,$t]=sessionFor($user); $sessions[]=$s; $actors[$kind]=[$s,$t,$user];
    }
    $_SESSION=['user_id'=>$admin];
    $client=ClientRepository::save(['code'=>'CT-C-' . $stamp,'name'=>'Contract client ' . $stamp,'type'=>'contractor']); $clients[]=$client;
    $client2=ClientRepository::save(['code'=>'CT-C2-' . $stamp,'name'=>'Other client ' . $stamp,'type'=>'contractor']); $clients[]=$client2;
    $projectBase=['code'=>'CT-P-' . $stamp,'name'=>'Contract project ' . $stamp,'client_id'=>$client,'project_manager_id'=>$actors['pm'][2],'status'=>'active','stage'=>'estimation'];
    $project=P::save($projectBase); $projects[]=$project;
    $lead=LeadRepository::save(['code'=>'CT-L-' . $stamp,'name'=>'Contract enquiry ' . $stamp,'client_id'=>$client,'sales_user_id'=>$admin]);
    $q=QuotationRepository::create($lead,['date'=>date('Y-m-d'),'valid_until'=>date('Y-m-d',strtotime('+30 days')),'discount'=>'0','vat_rate'=>'14']);
    QuotationRepository::saveItem($q,['description'=>'Contract windows','unit'=>'piece','qty'=>'1','unit_price'=>'1000']);
    $base=['project_id'=>$project,'quotation_id'=>$q,'value'=>'1140.00','vat_rate'=>'14.00','advance_payment_pct'=>'10','retention_pct'=>'5','start_date'=>date('Y-m-d'),'end_date'=>date('Y-m-d',strtotime('+7 days')),'scope'=>'Supply and install aluminium windows.'];
    [$status]=http('/contracts',$sid,$base+['_token'=>$token]); check($status===422,'Only accepted quotations can be linked');
    DB::update('quotations',['status'=>'accepted'],'id=?',[$q]);
    [$status]=http('/contracts',$sid,$base); check($status===403,'Contract CSRF protection');
    [$status]=http('/contracts',$sid,$base+['_token'=>$token]); $id=(int)DB::value('SELECT id FROM contracts WHERE project_id=?',[$project]); check($status===302 && $id,'HTTP draft contract created');
    check(R::find($id)['client_id']==$client && str_starts_with(R::find($id)['number'],'CON-'),'Project client snapshot and generated contract number');
    [$status]=http('/contracts',$sid,$base+['_token'=>$token]); check($status===422,'One live contract per project and accepted quotation');
    [$status]=http('/contracts/' . $id,$sid,array_replace($base,['status'=>'signed','_token'=>$token])); check($status===422,'Posted workflow state rejected');
    [$status]=http('/contracts/' . $id,$sid,array_replace($base,['value'=>'1.001','_token'=>$token])); check($status===422,'Money precision validated');
    [$status]=http('/contracts/' . $id,$sid,array_replace($base,['end_date'=>date('Y-m-d',strtotime('-1 day')),'_token'=>$token])); check($status===422,'Contract date chronology');
    [$status]=http('/contracts/' . $id,$actors['pm'][0]); check($status===200,'Assigned project manager sees contract');
    [$status]=http('/contracts/' . $id,$actors['other'][0]); check($status===404,'Unassigned manager cannot see contract');
    [$status]=http('/contracts/' . $id,$actors['denied'][0]); check($status===403,'No contract permission denies page');
    [$status,$body]=http('/contracts',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('contracts.index') . '"'),'Contract-only sidebar fallback');
    $menu=array_merge(...array_column(Menu::build(),'items')); check(!array_filter($menu,fn($i)=>$i['route']==='contracts.index'),'Contracts hidden in sidebar when Projects navigation exists');
    [$status,$body]=http('/projects',$sid); check($status===200 && str_contains($body,route('contracts.index')),'Projects links to contract list');
    [$status]=http('/projects/' . $project,$sid,array_replace($projectBase,['client_id'=>$client2,'_token'=>$token])); check($status===422,'Project client cannot drift from linked contract');
    [$status]=http('/contracts/' . $id . '/sign',$sid,['_token'=>$token,'signed_date'=>date('Y-m-d')]); check($status===422,'Signed document required before signing');
    $pdf=tempnam('/tmp','ct-doc-'); $uploads[]=$pdf;
    $mpdf=new \Mpdf\Mpdf(['tempDir'=>BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Signed contract and scope</p>'); file_put_contents($pdf,$mpdf->Output('','S'));
    [$status]=http('/files/upload',$sid,['_token'=>$token,'entity_type'=>'contract','entity_id'=>$id,'category'=>'contract','files[0]'=>new CURLFile($pdf,'application/pdf','signed.pdf')],true);
    $file=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=?',['contract',$id]); if ($file) { $paths[]=[$file['disk'],$file['path']]; } check($status===302 && $file,'Signed contract scan uploaded through Storage');
    [$status]=http('/files/' . $file['id'],$actors['other'][0]); check($status===404,'Contract documents respect scope');
    [$status]=http('/contracts/' . $id . '/sign',$sid,['_token'=>$token,'signed_date'=>date('Y-m-d',strtotime('+1 day'))]); check($status===422,'Future signing date rejected');
    [$status]=http('/contracts/' . $id . '/sign',$sid,['_token'=>$token,'signed_date'=>date('Y-m-d')]); check($status===302 && R::find($id)['status']==='signed','HTTP contract signed');
    check(R::find($id)['original_value']==='1140.00' && LeadRepository::find($lead)['status']==='won','Signing preserves original terms and marks lead won');
    [$status]=http('/contracts/' . $id,$sid,$base+['_token'=>$token]); check($status===422,'Signed financial terms cannot be edited');
    [$status]=http('/contracts/' . $id . '/delete',$sid,['_token'=>$token,'deletion_reason'=>'Attempt removal of signed contract']); check($status===409,'Signed contract history cannot be deleted');
    [$status]=http('/files/' . $file['id'] . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt removal of signed contract paper']); check($status===403,'Signed contract scan cannot be deleted');
    [$status]=http('/files/upload',$sid,['_token'=>$token,'entity_type'=>'contract','entity_id'=>$id]); check($status===403,'Signed contract documents are locked');
    $extension=['type'=>'value','new_value'=>'1300.01','reason'=>'Additional windows requested by the client.'];
    [$status]=http('/contracts/' . $id . '/extensions',$actors['pm'][0],$extension+['_token'=>$actors['pm'][1]]);
    $e=(int)DB::value('SELECT MAX(id) FROM contract_extensions WHERE contract_id=?',[$id]); check($status===302 && $e,'Assigned manager saves extension proposal');
    [$status]=http('/contracts/' . $id . '/extensions',$actors['other'][0],$extension+['_token'=>$actors['other'][1]]); check($status===404,'Unassigned manager cannot request extensions');
    [$status]=http('/contract-extensions/' . $e,$actors['pm'][0],array_replace($extension,['new_value'=>'1100','_token'=>$actors['pm'][1]])); check($status===422,'Value extension cannot reduce effective value');
    [$status]=http('/contract-extensions/' . $e,$actors['pm'][0],array_replace($extension,['new_end_date'=>date('Y-m-d',strtotime('+9 days')),'_token'=>$actors['pm'][1]])); check($status===422,'Unrelated fields cannot bypass extension type');
    foreach (['/contracts/' . $id,'/contracts/' . $id . '/extensions/create','/contract-extensions/' . $e,'/contract-extensions/' . $e . '/edit'] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:'),'Contract and extension form rendered: ' . $path); labelledControls($body,$path); }
    [$status]=http('/files/upload',$actors['pm'][0],['_token'=>$actors['pm'][1],'entity_type'=>'contract_extension','entity_id'=>$e,'files[0]'=>new CURLFile($pdf,'application/pdf','variation.pdf')],true);
    $ef=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=?',['contract_extension',$e]); if ($ef) { $paths[]=[$ef['disk'],$ef['path']]; } check($status===302 && $ef,'Extension supporting scan upload');
    [$status]=http('/contract-extensions/' . $e . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)DB::value('SELECT approval_id FROM contract_extensions WHERE id=?',[$e]); check($status===302 && $a,'Extension submits to commercial approval');
    check(R::find($id)['value']==='1140.00','Pending extension does not change contract');
    [$status]=http('/contract-extensions/' . $e,$actors['pm'][0],$extension+['_token'=>$actors['pm'][1]]); check($status===409,'Submitted proposal cannot be edited');
    [$status]=http('/files/' . $ef['id'] . '/delete',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Attempt removal after submission']); check($status===403,'Submitted proposal supporting documents lock');
    [$status]=http('/approvals/' . $a . '/decide',$actors['pm'][0],['_token'=>$actors['pm'][1],'decision'=>'approve']); check($status===403,'Requester cannot self-approve');
    [$status]=http('/approvals/' . $a . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw to review client supporting papers']); check($status===302 && R::extension($e)['status']==='draft','Withdrawal unlocks proposal and preserves approval history');
    [$status]=http('/contract-extensions/' . $e . '/submit',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)DB::value('SELECT approval_id FROM contract_extensions WHERE id=?',[$e]); check($status===302,'Withdrawn extension can resubmit');
    [$status]=http('/approvals/' . $a,$actors['approver'][0]); check($status===200,'Approval-only commercial authority reviews workflow');
    DB::update('contracts',['value'=>'1150.00'],'id=?',[$id]);
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']);
    check($status===409 && DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending' && R::extension($e)['status']==='pending','Stale approval rolls back decision and leaves request pending');
    DB::update('contracts',['value'=>'1140.00'],'id=?',[$id]);
    [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::find($id)['value']==='1300.01','Approval applies value extension atomically');
    check(R::find($id)['original_value']==='1140.00' && R::extension($e)['status']==='approved','Original signed value and approved proposal retained');
    $time=['type'=>'time','new_end_date'=>date('Y-m-d',strtotime('+90 days')),'reason'=>'Client site readiness requires additional contract time.'];
    $scope=['type'=>'scope','new_scope'=>'Supply and install aluminium windows and doors.','reason'=>'Client approved adding doors to the contract scope.'];
    $t=R::saveExtension($id,$time); $s=R::saveExtension($id,$scope); $at=R::submitExtension($t);
    rejects(fn()=>R::submitExtension($s),409,'One pending extension per contract');
    [$status]=http('/approvals/' . $at . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::find($id)['end_date']===$time['new_end_date'],'Time approval applies effective end date');
    rejects(fn()=>R::submitExtension($s),409,'Stale proposal cannot apply over changed contract');
    R::saveExtension($id,$scope,$s); $as=R::submitExtension($s);
    [$status]=http('/approvals/' . $as . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'Scope change is awaiting client confirmation.']); check($status===302 && R::extension($s)['status']==='rejected' && R::find($id)['scope']===$base['scope'],'Rejected scope proposal leaves contract unchanged');
    $s2=R::saveExtension($id,$scope); $as2=R::submitExtension($s2);
    [$status]=http('/approvals/' . $as2 . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && R::find($id)['scope']===$scope['new_scope'] && R::find($id)['original_scope']===$base['scope'],'Scope approval updates effective scope and preserves original');
    foreach (['contracts','contract_extensions'] as $list) {
        [$status,$body]=http('/lists/' . $list . '/data?draw=1&start=0&length=20',$actors['other'][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'List scoped: ' . $list);
        foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/' . $list . '/export?format=' . $format,$sid); check($status===200 && strlen($body)>50,'List export ' . $list . ' ' . $format); }
    }
    [$status,$body]=http('/contracts/' . $id . '/pdf',$actors['pm'][0]); check($status===200 && str_starts_with($body,'%PDF-'),'Assigned contract PDF');
    [$status]=http('/contracts/' . $id . '/pdf',$actors['viewer'][0]); check($status===403,'PDF needs separate export permission');
    [$status,$body]=http('/search?q=' . R::find($id)['number'],$actors['other'][0]); check($status===200 && !str_contains($body,route('contracts.show',['id'=>$id])),'Global search respects contract scope');
    P::save(array_replace($projectBase,['project_manager_id'=>$actors['other'][2]]),$project);
    [$status]=http('/contracts/' . $id,$actors['pm'][0]); check($status===404,'Project reassignment revokes contract access immediately');
    [$status]=http('/contracts/' . $id,$actors['other'][0]); check($status===200,'New manager inherits assigned contract access');
    P::save($projectBase,$project);
    DB::update('contracts',['end_date'=>date('Y-m-d',strtotime('+1 day'))],'id=?',[$id]);
    $items=array_values(array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$id)); check(count($items)===1 && in_array($actors['pm'][2],$items[0]['recipients'],true),'A13 contract reminder targets authorized project manager');
    foreach ($items as &$item) { $item['recipients']=array_values(array_intersect($item['recipients'],$users)); } unset($item);
    $rule='test_contract_' . $stamp; check(Alarms::sync($rule,$items)===[1,0] && Alarms::sync($rule,$items)===[0,0],'Contract reminders deduplicate');
    DB::update('contracts',['end_date'=>$time['new_end_date']],'id=?',[$id]); check(!array_filter(R::alarmItems(),fn($i)=>(int)$i['entity_id']===$id) && Alarms::sync($rule,[])===[0,1],'Extended end date resolves old reminder');
    check(DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type='contract' AND entity_id=?",[$id])>5,'Contract writes and workflow changes audited');
    echo "All contract checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($projects as $project) {
        foreach (DB::all('SELECT id,number FROM contracts WHERE project_id=?',[$project]) as $c) {
            foreach (DB::all('SELECT id FROM contract_extensions WHERE contract_id=?',[$c['id']]) as $e) {
                DB::update('contract_extensions',['approval_id'=>null],'id=?',[$e['id']]);
                foreach (DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',['contract_extension',$e['id']]) as $a) { DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
                foreach (['attachments','notifications'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['contract_extension',$e['id']]); }
            }
            DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ? AND html LIKE ?',['%' . $c['number'] . '%','%/approvals/%']);
            DB::run('DELETE FROM contract_extensions WHERE contract_id=?',[$c['id']]);
            foreach (['attachments','notifications','alarms','search_index'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['contract',$c['id']]); }
            DB::run('DELETE FROM contracts WHERE id=?',[$c['id']]);
        }
        DB::run('DELETE FROM user_project_access WHERE project_id=?',[$project]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$project]); DB::run('DELETE FROM projects WHERE id=?',[$project]);
    }
    if (isset($q)) { DB::run('DELETE FROM quotation_items WHERE quotation_id=?',[$q]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['quotation',$q]); DB::run('DELETE FROM quotations WHERE id=?',[$q]); }
    if (isset($lead)) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['lead',$lead]); DB::run('DELETE FROM leads WHERE id=?',[$lead]); }
    foreach ($clients as $c) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]); DB::run('DELETE FROM clients WHERE id=?',[$c]); }
    foreach ($users as $u) { DB::run('DELETE FROM notifications WHERE user_id=?',[$u]); DB::run('DELETE FROM users WHERE id=?',[$u]); }
    foreach ($roles as $r) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]); DB::run('DELETE FROM roles WHERE id=?',[$r]); }
    foreach ($sessions as $s) { session_id($s); App::startSession(); session_destroy(); }
    foreach ($paths as [$disk,$path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $p) { if (is_file($p)) { unlink($p); } }
    ob_end_flush();
}
