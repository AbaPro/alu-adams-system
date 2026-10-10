<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/technical.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
require __DIR__.'/workflow_fixtures.php';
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
    session_id('technical-test-' . bin2hex(random_bytes(12)));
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
use App\Modules\Technical\{VisitRepository as V, SubmittalRepository as S};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Outputs\OutputRepository as O;
use App\Modules\Products\ProductRepository;
use App\Modules\Lookups\LookupRepository;
use App\Core\{Alarms, Importer};
Router::load(); $stamp=bin2hex(random_bytes(6)); $users=$roles=$sessions=$projects=$clients=$products=$lookups=$paths=$uploads=[];
try {
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1'); [$sid,$token]=sessionFor($admin); $sessions[]=$sid;
    $pm=['projects.view'=>'assigned','projects.items.view'=>'assigned','projects.items.edit'=>'assigned'];
    foreach (['view','create','edit','delete','export','import'] as $verb) { $pm[V::PREFIX . $verb]='assigned'; }
    foreach (['view','create','edit','delete','submit','respond','respond_late','revise','export','import'] as $verb) { $pm[S::PREFIX . $verb]='assigned'; }
    foreach (['pm'=>$pm,'other'=>[S::PREFIX . 'view'=>'assigned',S::PREFIX . 'export'=>'assigned',V::PREFIX . 'view'=>'assigned',V::PREFIX . 'export'=>'assigned'],'viewer'=>[S::PREFIX . 'view'=>'all',V::PREFIX . 'view'=>'all'],'checker'=>[S::PREFIX . 'check'=>'all'],'approver'=>[S::PREFIX . 'approve'=>'all','approvals.late_action.approve'=>'all'],'no_late'=>[S::PREFIX . 'view'=>'assigned',S::PREFIX . 'respond'=>'assigned'],'denied'=>[]] as $kind=>$grants) {
        $role=DB::insert('roles',['name'=>'Technical test ' . $kind,'slug'=>'technical-test-' . $kind . '-' . $stamp]); $roles[]=$role; foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $u=DB::insert('users',['name'=>'Technical test ' . $kind,'username'=>'technical-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$u; [$s,$t]=sessionFor($u); $sessions[]=$s; $actors[$kind]=[$s,$t,$u];
    }
    $_SESSION=['user_id'=>$admin]; $client=ClientRepository::save(['code'=>'TE-C-' . $stamp,'name'=>'Technical client ' . $stamp,'type'=>'contractor']); $clients[]=$client;
    $base=['code'=>'TE-P-' . $stamp,'name'=>'Technical project ' . $stamp,'client_id'=>$client,'project_manager_id'=>$actors['pm'][2],'stage'=>'estimation','status'=>'active']; $project=P::save($base); $projects[]=$project; WorkflowFixtures::contract($project);
    $other=P::save(array_replace($base,['code'=>'TE-OTHER-' . $stamp,'project_manager_id'=>$admin])); $projects[]=$other; $zone=P::saveChild($project,'zones',['code'=>'B01','name'=>'Building 1']); $otherZone=P::saveChild($other,'zones',['code'=>'B02','name'=>'Other building']); P::saveChild($project,'members',['user_id'=>$actors['no_late'][2],'role_in_project'=>'Consultant recorder']);
    $system=LookupRepository::save('systems',['name'=>'Technical system ' . $stamp]); $lookups[]=['systems',$system]; $product=ProductRepository::save(['code'=>'TE-T-' . $stamp,'name'=>'Technical test product','category'=>'window','system_id'=>$system]); $products[]=$product;
    $outputBase=['project_id'=>$project,'zone_id'=>$zone,'product_id'=>$product,'item_code'=>'TYPE 101','description'=>'Measured output fixture','width_mm'=>'1200','height_mm'=>'1500','qty'=>2]; $output=O::save($outputBase); $otherOutput=O::save(array_replace($outputBase,['project_id'=>$other,'zone_id'=>$otherZone]));
    $visitBase=['project_id'=>$project,'zone_id'=>$zone,'date'=>date('Y-m-d'),'visited_by'=>$actors['pm'][2],'findings'=>'Survey findings ' . $stamp];
    [$status]=http('/technical-visits',$actors['pm'][0],$visitBase); check($status===403,'Visit CSRF protection'); [$status]=http('/technical-visits',$actors['pm'][0],$visitBase+['_token'=>$actors['pm'][1]]); $visit=(int)DB::value('SELECT id FROM site_visits WHERE project_id=?',[$project]); check($status===302 && $visit,'Assigned manager records site visit');
    foreach (['zone_id'=>$otherZone,'visited_by'=>$actors['other'][2],'date'=>date('Y-m-d',strtotime('+1 day')),'measurements_ok'=>1] as $k=>$bad) { [$status]=http('/technical-visits',$sid,array_replace($visitBase,[$k=>$bad,'_token'=>$token])); check($status===422,'Visit rejects invalid ' . $k); }
    $measure=['project_item_id'=>$output,'location'=>'B01-F01-W01','width_mm'=>'1210.125','height_mm'=>'1500','qty'=>2,'notes'=>'Check opening before fabrication.'];
    [$status]=http('/technical-visits/' . $visit . '/measurements',$actors['pm'][0],$measure+['_token'=>$actors['pm'][1]]); $measurement=(int)DB::value('SELECT id FROM site_measurements WHERE site_visit_id=?',[$visit]); check($status===302 && $measurement,'Measured opening recorded'); check(V::measurements($visit)[0]['expected_width_mm']==='1200.000' && O::find($output)['width_mm']==='1200.000','Expected dimensions snapshot without automatic output changes');
    [$status]=http('/technical-visits/' . $visit . '/measurements',$sid,array_replace($measure,['location'=>'OTHER','project_item_id'=>$otherOutput,'_token'=>$token])); check($status===422,'Cross-project measured output rejected');
    [$status]=http('/technical-visits/' . $visit . '/measurements',$sid,$measure+['_token'=>$token]); check($status===422,'Duplicate opening on visit rejected');
    V::save($visitBase+['measurements_ok'=>1],$visit,'Confirm measurements after checking openings.'); check(V::find($visit)['measurements_ok']==1,'Recorded measurements can be confirmed'); V::saveMeasurement($visit,array_replace($measure,['width_mm'=>'1211.125']),$measurement,'Correct measured width after second survey.'); check(V::find($visit)['measurements_ok']==0,'Measurement change clears confirmation');
    O::save(array_replace($outputBase,['width_mm'=>'1211.125']),$output,'Apply reviewed survey width to output.'); check(V::measurements($visit)[0]['expected_width_mm']==='1200.000','Manual output correction retains observation snapshot');
    rejects(fn()=>O::delete($output,'Attempt removing referenced survey output.'),409,'Measurement reference protects output deletion');
    $pdf=tempnam('/tmp','technical-evidence-'); $uploads[]=$pdf; $mpdf=new \Mpdf\Mpdf(['tempDir'=>BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Fictional technical evidence</p>'); file_put_contents($pdf,$mpdf->Output('','S'));
    $upload=function ($entity,$id,$category,$actor = null) use ($pdf,$sid,$token,&$paths) { [$s,$t]=$actor ?? [$sid,$token]; [$status]=http('/files/upload',$s,['_token'=>$t,'entity_type'=>$entity,'entity_id'=>$id,'category'=>$category,'files[0]'=>new CURLFile($pdf,'application/pdf','technical-evidence.pdf')],true); $f=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=? AND category=? ORDER BY id DESC LIMIT 1',[$entity,$id,$category]); if ($f) { $paths[]=[$f['disk'],$f['path']]; } check($status===302 && $f,'Scoped evidence upload: ' . $entity); return $f; };
    $vf=$upload('site_visit',$visit,'document'); [$status]=http('/files/' . $vf['id'],$actors['other'][0]); check($status===404,'Unassigned actor cannot read visit evidence');
    $subBase=['project_id'=>$project,'type'=>'shop_drawing','title'=>'Facade shop drawings ' . $stamp,'consultant'=>'Fictional engineering consultant','response_due_at'=>date('Y-m-d',strtotime('+7 days')),'notes'=>'Technical package ' . $stamp];
    [$status]=http('/technical-submittals',$actors['pm'][0],$subBase+['_token'=>$actors['pm'][1]]); $sub=(int)DB::value('SELECT id FROM submittals WHERE project_id=?',[$project]); check($status===302 && $sub && S::find($sub)['revision']===0,'Submittal series and server revision created');
    [$status]=http('/technical-submittals',$sid,$subBase+['status'=>'approved','_token'=>$token]); check($status===422,'Forged submittal workflow rejected');
    [$status]=http('/technical-submittals/' . $sub . '/review',$actors['pm'][0],['_token'=>$actors['pm'][1]]); check($status===422,'Drawing evidence required before internal review');
    $sf=$upload('submittal',$sub,'drawing',$actors['pm']);
    foreach (['/technical-visits','/technical-submittals','/technical-visits/' . $visit,'/technical-visits/' . $visit . '/edit','/technical-visits/create?project_id=' . $project,'/technical-visits/' . $visit . '/measurements/' . $measurement . '/edit','/technical-submittals/' . $sub,'/technical-submittals/' . $sub . '/edit','/projects/' . $project] as $path) { [$status,$body]=http($path,$sid); check($status===200 && !str_contains($body,'Warning:'),'Technical view: ' . $path); labelledControls($body,$path); }
    [$status]=http('/technical-office',$actors['denied'][0]); check($status===403,'Technical hub requires an accessible module'); [$status]=http('/technical-submittals/' . $sub,$actors['other'][0]); check($status===404,'Submittal view uses live assigned scope'); [$status]=http('/technical-visits/' . $visit,$actors['other'][0]); check($status===404,'Visit view uses live assigned scope');
    [$status]=http('/technical-submittals/' . $sub . '/review',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $a=(int)S::find($sub)['approval_id']; check($status===302 && S::find($sub)['status']==='pending_review','Review locks draft package');
    [$status]=http('/technical-submittals/' . $sub,$sid,array_replace($subBase,['title'=>'Forged edit','_token'=>$token,'reason'=>'Attempt modifying pending package'])); check($status===409,'Pending header edits blocked'); [$status]=http('/files/' . $sf['id'] . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt removing pending technical package']); check($status===403,'Pending drawings cannot be removed');
    [$status]=http('/approvals/' . $a . '/decide',$actors['pm'][0],['_token'=>$actors['pm'][1],'decision'=>'approve']); check($status===403,'Requester cannot approve own submittal');
    [$status]=http('/approvals/' . $a . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw to verify updated facade details']); check($status===302 && S::find($sub)['status']==='draft','Withdrawal restores editable draft');
    $a=S::review($sub); [$status]=http('/approvals/' . $a . '/decide',$actors['checker'][0],['_token'=>$actors['checker'][1],'decision'=>'reject','note'=>'Please correct dimensions before approving package']); check($status===302 && S::find($sub)['status']==='draft','Internal rejection returns package to draft');
    $approve=function ($id) use ($actors) { $a=(int)S::find($id)['approval_id']; [$status]=http('/approvals/' . $a . '/decide',$actors['checker'][0],['_token'=>$actors['checker'][1],'decision'=>'approve']); check($status===302 && S::find($id)['status']==='pending_review','Technical check alone does not approve submission'); [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && S::find($id)['status']==='ready','Operations sign-off makes package ready'); };
    [$status]=http('/technical-submittals/' . $sub . '/send',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Attempt sending before internal approval']); check($status===409,'Unapproved package cannot be sent');
    // Create a review request as the PM, not the CLI admin.
    [$status]=http('/technical-submittals/' . $sub . '/review',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $approve($sub);
    S::reopen($sub,'Return to draft to check the response deadline.'); check(S::find($sub)['status']==='draft','Unsent internal approval can reopen with reason'); [$status]=http('/technical-submittals/' . $sub . '/review',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $approve($sub);
    [$status]=http('/technical-submittals/' . $sub . '/send',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Delivered package via consultant portal reference 001']); check($status===302 && S::find($sub)['status']==='submitted' && substr(S::find($sub)['submitted_at'],0,10)===date('Y-m-d'),'Consultant submission records server time separately');
    $response=['outcome'=>'approved_as_noted','consultant_response_date'=>date('Y-m-d'),'consultant_comments'=>'Revise anchor details as marked on the response paper.'];
    [$status]=http('/technical-submittals/' . $sub . '/respond',$actors['pm'][0],$response+['_token'=>$actors['pm'][1]]); check($status===422,'Consultant response requires evidence'); $rf=$upload('submittal_response',$sub,'document',$actors['pm']);
    [$status,$body]=http('/technical-submittals/' . $sub,$sid); check($status===200 && str_contains($body,'Record consultant response'),'Submitted response form rendered'); labelledControls($body,'submitted response form');
    [$status]=http('/technical-submittals/' . $sub . '/respond',$actors['pm'][0],array_replace($response,['consultant_comments'=>'short','_token'=>$actors['pm'][1]])); check($status===422,'Notes/rejection require meaningful consultant comments');
    [$status]=http('/technical-submittals/' . $sub . '/respond',$actors['pm'][0],$response+['_token'=>$actors['pm'][1]]); check($status===302 && S::find($sub)['status']==='approved_as_noted' && !S::find($sub)['responded_late'],'On-time consultant decision recorded immediately');
    [$status]=http('/files/' . $rf['id'] . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt removing final consultant response']); check($status===403,'Final response evidence locks');
    [$status]=http('/technical-submittals/' . $sub . '/revise',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Prepare updated anchors requested by consultant']); $new=(int)DB::value('SELECT id FROM submittals WHERE project_id=? AND is_current=1',[$project]); check($status===302 && $new!==$sub && S::find($new)['revision']===1 && S::find($sub)['status']==='approved_as_noted','Revision retains previous consultant outcome');
    check(!DB::value('SELECT id FROM attachments WHERE entity_type=? AND entity_id=?',['submittal',$new]),'Revisions require a new evidence package'); rejects(fn()=>S::revise($sub,'Try creating a parallel obsolete revision.'),409,'Old revision cannot branch');
    S::delete($new,'Discard unused draft while preserving original approval.'); check(S::find($sub)['is_current']==1,'Discarding draft restores previous answered revision'); $new=S::revise($sub,'Prepare revised details after reviewing consultant notes.'); check(S::find($new)['revision']===2,'Retired revision numbers are never reused');
    $upload('submittal',$new,'drawing',$actors['pm']); [$status]=http('/technical-submittals/' . $new . '/review',$actors['pm'][0],['_token'=>$actors['pm'][1]]); $approve($new); S::send($new,'Sent revised consultant package with portal receipt.');
    DB::update('submittals',['submitted_at'=>date('Y-m-d H:i:s',strtotime('-3 days')),'response_due_at'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$new]); $lateFile=$upload('submittal_response',$new,'document',$actors['pm']);
    $late=['outcome'=>'resubmit','consultant_response_date'=>date('Y-m-d',strtotime('-2 days')),'consultant_comments'=>'Recheck the revised calculations before proceeding.'];
    [$status]=http('/technical-submittals/' . $new . '/respond',$actors['no_late'][0],$late+['_token'=>$actors['no_late'][1],'late_reason'=>'Late recording of consultant paper response']); check($status===403,'Late response requires separate scoped permission');
    [$status]=http('/technical-submittals/' . $new . '/respond',$actors['pm'][0],$late+['_token'=>$actors['pm'][1]]); check($status===422,'Backdated paper cannot bypass late justification');
    $rule='test_technical_' . $stamp; $items=array_values(array_filter(S::alarmItems(),fn($i)=>(int)$i['entity_id']===$new)); check(count($items)===1 && in_array($actors['pm'][2],$items[0]['recipients'],true),'A15 overdue response has authorized recipients'); foreach ($items as &$item) { $item['recipients']=array_values(array_intersect($item['recipients'],$users)); } unset($item); check(Alarms::sync($rule,$items)===[1,0] && Alarms::sync($rule,$items)===[0,0],'A15 reminders deduplicate');
    [$status,$body]=http('/',$actors['pm'][0]); check($status===200 && str_contains($body,route('technical.submittals.show',['id'=>$new])),'Consultant response deadline appears on scoped dashboard');
    [$status]=http('/technical-submittals/' . $new . '/respond',$actors['pm'][0],$late+['_token'=>$actors['pm'][1],'late_reason'=>'Consultant response was recorded late after portal access delay']); $a=(int)S::find($new)['late_approval_id']; check($status===302 && S::find($new)['status']==='pending_late_response' && S::find($new)['responded_at']===null,'Late response awaits Operations approval despite early paper date');
    [$status]=http('/files/' . $lateFile['id'] . '/delete',$sid,['_token'=>$token,'reason'=>'Attempt changing pending response evidence']); check($status===403,'Pending late evidence is frozen');
    [$status]=http('/approvals/' . $a . '/cancel',$actors['pm'][0],['_token'=>$actors['pm'][1],'reason'=>'Withdraw to confirm signed response authenticity']); check($status===302 && S::find($new)['status']==='submitted','Withdraw late response restores consultant-waiting state');
    [$status]=http('/technical-submittals/' . $new . '/respond',$actors['pm'][0],$late+['_token'=>$actors['pm'][1],'late_reason'=>'Signed consultant response verified and recorded after deadline']); $a=(int)S::find($new)['late_approval_id']; [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'Please confirm the missing consultant stamp first']); check($status===302 && S::find($new)['status']==='submitted','Late rejection retains unresolved consultant response');
    [$status]=http('/technical-submittals/' . $new . '/respond',$actors['pm'][0],$late+['_token'=>$actors['pm'][1],'late_reason'=>'Stamped paper now verified; late recording confirmed']); $a=(int)S::find($new)['late_approval_id']; $requested=S::find($new)['response_requested_at']; [$status]=http('/approvals/' . $a . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && S::find($new)['status']==='resubmit' && S::find($new)['responded_at']===$requested && S::find($new)['consultant_response_date']===$late['consultant_response_date'] && S::find($new)['responded_late']==1,'Late approval preserves recording time and separate paper date');
    check(!array_filter(S::alarmItems(),fn($i)=>(int)$i['entity_id']===$new) && Alarms::sync($rule,[])===[0,1],'Final consultant outcome resolves reminder');
    $defs=Importer::definition('submittals'); $importRow=array_replace($subBase,['project_id'=>$base['code'],'type'=>'calc']); check(Importer::validate($defs,[2=>$importRow])===[] && Importer::commit($defs,[2=>$importRow])['created']===1,'Submittal imports create numbered draft series'); rejects(fn()=>Importer::commit($defs,[2=>$importRow,3=>array_replace($importRow,['type'=>'invalid'])]),422,'Submittal import is atomic');
    $defs=Importer::definition('site_visits'); $visitRow=array_replace($visitBase,['project_id'=>$base['code'],'zone_id'=>'B01','visited_by'=>'technical-test-pm-' . $stamp]); check(Importer::validate($defs,[2=>$visitRow])===[] && Importer::commit($defs,[2=>$visitRow])['created']===1,'Visit imports resolve project/zone/team');
    foreach (['site_visits','site_measurements','submittals'] as $list) { [$status,$body]=http('/lists/' . $list . '/data?draw=1&start=0&length=20',$actors['other'][0]); check($status===200 && json_decode($body,true)['recordsFiltered']===0,'Technical list scope: ' . $list); foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/' . $list . '/export?format=' . $format . '&f[project_id]=' . $project,$sid); check($status===200 && strlen($body)>70,'Technical export ' . $list . ' ' . $format); } }
    [$status,,$headers]=http('/technical-office',$actors['viewer'][0]); check($status===302 && $headers['location']===route('technical.visits.index'),'Old technical hub redirects to an accessible register');
    [$status,$body]=http('/technical-visits',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('technical.visits.index') . '"') && str_contains($body,'href="' . route('technical.submittals.index') . '"') && !str_contains($body,'href="' . route('technical.index') . '"'),'Technical-only users see both direct registers without a hub link');
    $menus=array_merge(...array_column(Menu::build(),'items')); check(!array_filter($menus,fn($i)=>$i['route']==='technical.index') && count(array_filter($menus,fn($i)=>in_array($i['route'],['technical.visits.index','technical.submittals.index'],true)))===2,'Both technical registers appear in the sidebar for authorized users');
    rejects(fn()=>S::delete($new,'Attempt deleting a final consultant decision.'),409,'Submitted/responded history cannot be deleted'); rejects(fn()=>P::delete($project,'Attempt deleting referenced technical project.'),409,'Technical records protect project deletion');
    $r=P::find($project); P::save(array_replace($r,['status'=>'on_hold']),$project); rejects(fn()=>S::revise($new,'Attempt revision while project work is on hold.'),409,'On-hold project blocks technical revisions'); P::save(array_replace($r,['project_manager_id'=>$actors['other'][2]]),$project);
    [$status]=http('/technical-submittals/' . $sub,$actors['pm'][0]); check($status===404,'Manager reassignment revokes technical access'); [$status]=http('/technical-visits/' . $visit,$actors['other'][0]); check($status===200,'New manager gains assigned site visit access');
    echo "All technical checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($projects as $p) { WorkflowFixtures::cleanProject((int)$p);
        foreach (DB::all('SELECT id FROM submittals WHERE project_id=?',[$p]) as $s) {
            DB::update('submittals',['approval_id'=>null,'late_approval_id'=>null,'supersedes_id'=>null],'id=?',[$s['id']]);
            foreach (DB::all('SELECT id,title FROM approvals WHERE entity_type=? AND entity_id=?',['submittal',$s['id']]) as $a) { DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%' . $a['title'] . '%']); DB::run('DELETE FROM notifications WHERE title LIKE ?',['%' . $a['title'] . '%']); DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
            foreach (['attachments','alarms','notifications','search_index'] as $table) { DB::run("DELETE FROM `$table` WHERE entity_type=? AND entity_id=?",['submittal',$s['id']]); }
            DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['submittal_response',$s['id']]);
        }
        DB::run('DELETE FROM submittals WHERE project_id=?',[$p]); DB::run('DELETE FROM submittal_series WHERE project_id=?',[$p]);
        foreach (DB::all('SELECT id FROM site_visits WHERE project_id=?',[$p]) as $v) { DB::run('DELETE FROM site_measurements WHERE site_visit_id=?',[$v['id']]); DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['site_visit',$v['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['site_visit',$v['id']]); }
        DB::run('DELETE FROM site_visits WHERE project_id=?',[$p]);
        foreach (DB::all('SELECT id FROM project_items WHERE project_id=?',[$p]) as $o) { foreach (DB::all('SELECT id FROM project_item_units WHERE project_item_id=?',[$o['id']]) as $u) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item_unit',$u['id']]); } DB::run('DELETE FROM project_item_units WHERE project_item_id=?',[$o['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item',$o['id']]); }
        DB::run('DELETE FROM project_items WHERE project_id=?',[$p]); DB::run('DELETE FROM project_zones WHERE project_id=?',[$p]); DB::run('DELETE FROM project_members WHERE project_id=?',[$p]); DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$p]); DB::run('DELETE FROM projects WHERE id=?',[$p]); DB::run('DELETE FROM number_sequences WHERE seq_key=? AND scope LIKE ?',['submittal','%' . $stamp . '%']);
    }
    foreach ($products as $p) { DB::run('DELETE FROM products WHERE id=?',[$p]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['product',$p]); }
    foreach ($lookups as [$table,$id]) { DB::run("DELETE FROM `$table` WHERE id=?",[$id]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',[\App\Modules\Lookups\LookupDefinition::entity($table),$id]); }
    foreach ($clients as $c) { DB::run('DELETE FROM clients WHERE id=?',[$c]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]); }
    foreach ($users as $u) { DB::run('DELETE FROM notifications WHERE user_id=?',[$u]); DB::run('DELETE FROM users WHERE id=?',[$u]); } foreach ($roles as $r) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]); DB::run('DELETE FROM roles WHERE id=?',[$r]); }
    foreach ($paths as [$disk,$path]) { Storage::disk($disk)->delete($path); } foreach ($uploads as $path) { if (is_file($path)) { unlink($path); } }
    foreach ($sessions as $s) { session_id($s); App::startSession(); session_destroy(); } ob_end_flush();
}
