<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/commercial.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Importer, Menu, Modules, Router, Storage};
use App\Modules\Materials\MaterialRepository;
use App\Modules\Commercial\{LeadRepository, QuotationRepository};
use App\Core\Approval;
use App\Modules\Clients\ClientRepository;
use App\Modules\Assets\{AssetImport, AssetRepository};
use App\Core\{Alarms, Audit, Form, ListQuery, View};
use App\Modules\Lookups\LookupRepository;
use App\Modules\Vendors\VendorRepository;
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
    session_id('commercial-test-' . bin2hex(random_bytes(12)));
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
Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = $clients = $uploads = $paths = [];
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin); $sessions[] = $adminSid;
    foreach (['estimator' => ['leads.view'=>'assigned','leads.edit'=>'assigned','quotations.view'=>'assigned','quotations.create'=>'assigned','quotations.edit'=>'assigned','quotations.submit'=>'all','quotations.send'=>'assigned','quotations.export'=>'assigned','quotations.import'=>'all'],
        'sales'=>['leads.assign_estimator'=>'own','leads.view'=>'own','leads.create'=>'own','leads.edit'=>'own','leads.export'=>'own','quotations.view'=>'own','quotations.export'=>'own'],
        'viewer'=>['quotations.view'=>'all'], 'approver'=>['quotations.approve'=>'all','quotations.view'=>'all'],
        'own'=>['quotations.view'=>'own','quotations.edit'=>'own','quotations.export'=>'own'],
        'export_own'=>['quotations.view'=>'all','quotations.export'=>'own'], 'denied'=>[]] as $kind=>$grants) {
        $role = DB::insert('roles',['name'=>'Commercial test ' . $kind,'slug'=>'comm-test-' . $kind . '-' . $stamp]); $roles[]=$role;
        foreach ($grants as $key=>$scope) { DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]); }
        $user = DB::insert('users',['name'=>'Commercial test ' . $kind,'username'=>'comm-test-' . $kind . '-' . $stamp,'password_hash'=>password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]); $users[]=$user;
        [$sid,$csrf]=sessionFor($user); $sessions[]=$sid; $actors[$kind]=[$sid,$csrf,$user];
    }
    $_SESSION=['user_id'=>$admin];
    $clientBase=['code'=>'COMM-C-' . $stamp,'name'=>'Commercial client ' . $stamp,'type'=>'contractor'];
    $client=ClientRepository::save($clientBase); $clients[]=$client;
    $base=['code'=>'COMM-L-' . $stamp,'name'=>'Commercial project ' . $stamp,'client_id'=>$client,'sales_user_id'=>$actors['sales'][2],'estimator_user_id'=>$actors['estimator'][2],'expected_value'=>'12345.67'];
    [$status]=http('/leads',$adminSid,$base+['_token'=>$token]); $lead=LeadRepository::resolve($base['code']); check($status===302 && $lead,'HTTP lead created');
    check(LeadRepository::find($lead)['status']==='estimating','Estimator assignment starts estimation');
    [$status]=http('/leads',$adminSid,$base); check($status===403,'Lead CSRF enforced');
    [$status]=http('/leads',$adminSid,$base+['_token'=>$token]); check($status===422,'Duplicate lead rejected');
    [$status]=http('/leads',$actors['sales'][0],['name'=>'Prospect ' . $stamp,'client_snapshot'=>'Prospect company','sales_user_id'=>$actors['sales'][2],'_token'=>$actors['sales'][1]]);
    $prospect=(int) DB::value('SELECT id FROM leads WHERE name=?',['Prospect ' . $stamp]); check($status===302 && $prospect,'Sales creates own prospect without client record');
    [$status]=http('/leads',$actors['sales'][0],['name'=>'Forbidden ' . $stamp,'client_snapshot'=>'Prospect','sales_user_id'=>$actors['own'][2],'_token'=>$actors['sales'][1]]); check($status===422,'Sales cannot forge assignment to another owner');
    $handoff=['code'=>'COMM-HANDOFF-'.$stamp,'name'=>'Sales handoff '.$stamp,'client_snapshot'=>'Prospect company','sales_user_id'=>$actors['sales'][2],'estimator_user_id'=>$actors['estimator'][2]];
    [$status]=http('/leads',$actors['sales'][0],$handoff+['_token'=>$actors['sales'][1]]);
    $handoffId=(int)DB::value('SELECT id FROM leads WHERE code=?',[$handoff['code']]);
    check($status===302 && $handoffId && DB::value('SELECT status FROM leads WHERE id=?',[$handoffId])==='estimating','Sales can create own lead and hand off to a qualified estimator');
    [$status]=http('/leads/'.$handoffId,$actors['estimator'][0]); check($status===200,'Selected estimator can open the Sales handoff');
    $prospectData=['name'=>'Prospect '.$stamp,'client_snapshot'=>'Prospect company','sales_user_id'=>$actors['sales'][2],'estimator_user_id'=>$actors['estimator'][2]];
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],$prospectData+['_token'=>$actors['sales'][1]]); check($status===302 && (int)DB::value('SELECT estimator_user_id FROM leads WHERE id=?',[$prospect])===$actors['estimator'][2],'Sales can assign an estimator after saving its own prospect');
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],array_replace($prospectData,['sales_user_id'=>$actors['own'][2],'_token'=>$actors['sales'][1]])); check($status===422,'Estimator handoff does not permit changing Sales ownership');
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],array_replace($prospectData,['estimator_user_id'=>$actors['viewer'][2],'_token'=>$actors['sales'][1]])); check($status===422,'Sales cannot assign a user without quotation preparation access');
    [$status]=http('/leads/'.$handoffId,$actors['estimator'][0],array_replace($handoff,['estimator_user_id'=>null,'_token'=>$actors['estimator'][1]])); check($status===422,'Assigned estimator cannot reassign without handoff permission');
    DB::run('DELETE FROM role_permissions WHERE role_id=? AND permission_id=(SELECT id FROM permissions WHERE `key`=?)',[$roles[1],'leads.assign_estimator']);
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],array_replace($prospectData,['estimator_user_id'=>null,'_token'=>$actors['sales'][1]])); check($status===422,'Removing the handoff permission prevents reassignment');
    DB::run('INSERT INTO role_permissions (role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$roles[1],'own','leads.assign_estimator']);
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],array_replace($prospectData,['estimator_user_id'=>null,'_token'=>$actors['sales'][1]])); check($status===302,'Sales can clear an estimator within its own lead scope');
    $foreign=array_replace($handoff,['code'=>'COMM-FOREIGN-'.$stamp,'sales_user_id'=>$actors['own'][2]]);
    [$status]=http('/leads',$adminSid,$foreign+['_token'=>$token]); $foreignId=(int)DB::value('SELECT id FROM leads WHERE code=?',[$foreign['code']]); check($status===302 && $foreignId,'Unrelated lead fixture created');
    [$status]=http('/leads/'.$foreignId,$actors['sales'][0],array_replace($foreign,['estimator_user_id'=>null,'_token'=>$actors['sales'][1]])); check($status===404,'Estimator handoff permission does not expose another Sales owner’s lead');
    DB::update('users',['is_active'=>0],'id=?',[$actors['estimator'][2]]);
    [$status]=http('/leads/'.$prospect,$actors['sales'][0],$prospectData+['_token'=>$actors['sales'][1]]); check($status===422,'Sales cannot assign an inactive estimator');
    DB::update('users',['is_active'=>1],'id=?',[$actors['estimator'][2]]);
    [$status]=http('/leads/' . $lead,$actors['estimator'][0],$base+['status'=>'won','_token'=>$actors['estimator'][1]]); check($status===422,'Lead workflow status cannot be forged');
    [$status]=http('/leads/' . $lead,$actors['sales'][0]); check($status===200,'Sales sees owned lead');
    [$status]=http('/leads/' . $lead,$actors['estimator'][0]); check($status===200,'Estimator sees assigned lead');
    [$status]=http('/leads/' . $prospect,$actors['estimator'][0]); check($status===404,'Estimator cannot see unrelated prospect');
    $header=['date'=>date('Y-m-d'),'valid_until'=>date('Y-m-d',strtotime('+7 days')),'discount'=>'0.00','vat_rate'=>'14.00'];
    [$status]=http('/leads/' . $lead . '/quotations',$actors['estimator'][0],$header+['_token'=>$actors['estimator'][1]]);
    $quote=(int) DB::value('SELECT id FROM quotations WHERE lead_id=?',[$lead]); check($status===302 && $quote,'HTTP draft quotation created');
    [$status]=http('/leads/' . $lead . '/quotations',$actors['estimator'][0],$header+['_token'=>$actors['estimator'][1]]); check($status===409,'Duplicate series requires revision');
    [$status]=http('/quotations/' . $quote . '/submit',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); check($status===422,'Empty quotation cannot submit');
    $item=['description'=>'Window ' . $stamp,'unit'=>'piece','qty'=>'3.125','unit_price'=>'12.34','width_mm'=>'1500','height_mm'=>'1200'];
    [$status]=http('/quotations/' . $quote . '/items',$actors['estimator'][0],$item+['_token'=>$actors['estimator'][1]]);
    $line=(int) DB::value('SELECT id FROM quotation_items WHERE quotation_id=?',[$quote]); check($status===302 && $line,'HTTP quotation item added');
    $q=QuotationRepository::find($quote); check($q['subtotal']==='38.56' && $q['vat_amount']==='5.40' && $q['total']==='43.96','Decimal totals round half up correctly');
    check(DB::value('SELECT area_m2 FROM quotation_items WHERE id=?',[$line])==='1.800','Dimensions calculate area per piece');
    check(DB::value('SELECT pricing_basis FROM quotation_items WHERE id=?',[$line])==='manual','Line without a basis keeps its typed quantity');
    // Pricing bases: billable quantity is calculated from pieces and exact sizes, rounded once.
    $calc=fn(array $in)=>QuotationRepository::validateItem($in+['description'=>'Basis check','unit_price'=>'100']);
    [$d,$e]=$calc(['pricing_basis'=>'area','pieces'=>'4','width_mm'=>'1500','height_mm'=>'1200']);
    check(!$e && $d['qty']==='7.200' && $d['calculated_qty']==='7.200' && $d['unit']==='m²' && $d['total']==='720.00','Area basis: W×H×pieces in m² with default unit');
    [$d,$e]=$calc(['pricing_basis'=>'area','pieces'=>'3','width_mm'=>'333','height_mm'=>'333']);
    check(!$e && $d['qty']==='0.333','Area basis uses exact per-piece area before rounding');
    [$d,$e]=$calc(['pricing_basis'=>'area','pieces'=>'2','width_mm'=>'500','height_mm'=>'600','min_area_m2'=>'1']);
    check(!$e && $d['qty']==='2.000' && $d['area_m2']==='0.300','Minimum billable area per piece applies');
    [$d,$e]=$calc(['pricing_basis'=>'length','pieces'=>'5','length_mm'=>'6500','width_mm'=>'900','height_mm'=>'900']);
    check(!$e && $d['qty']==='32.500' && $d['unit']==='m' && $d['width_mm']===null,'Length basis: length×pieces in m, stale sizes cleared');
    [$d,$e]=$calc(['pricing_basis'=>'perimeter','pieces'=>'2','width_mm'=>'1200','height_mm'=>'1500']);
    check(!$e && $d['qty']==='10.800','Perimeter basis: 2(W+H)×pieces in m');
    [$d,$e]=$calc(['pricing_basis'=>'piece','pieces'=>'7','width_mm'=>'1000','height_mm'=>'2000']);
    check(!$e && $d['qty']==='7.000' && $d['unit']==='pcs' && $d['area_m2']==='2.000','Piece basis: pieces, sizes informational');
    [$d,$e]=$calc(['pricing_basis'=>'area','pieces'=>'4','width_mm'=>'1500','height_mm'=>'1200','qty_override'=>'8']);
    check(isset($e['override_reason']),'Adjusted quantity requires a reason');
    [$d,$e]=$calc(['pricing_basis'=>'area','pieces'=>'4','width_mm'=>'1500','height_mm'=>'1200','qty_override'=>'8','override_reason'=>'Round up for site waste']);
    check(!$e && bccomp((string) $d['qty'],'8',3)===0 && $d['calculated_qty']==='7.200' && $d['total']==='800.00','Adjusted quantity is billed and calculated quantity kept');
    [$d,$e]=$calc(['pricing_basis'=>'manual','qty'=>'5','qty_override'=>'9','override_reason'=>'Ignored on manual lines']);
    check(isset($e['unit']) && $d['qty_override']===null,'Manual basis needs a unit and ignores adjustments');
    foreach ([['pricing_basis'=>'area','pieces'=>'2'],['pricing_basis'=>'length','pieces'=>'2'],['pricing_basis'=>'piece'],['pricing_basis'=>'bogus','pieces'=>'1']] as $bad) { [,$e]=$calc($bad); check((bool) $e,'Incomplete or unknown basis rejected: ' . json_encode($bad)); }
    [$status]=http('/quotations/' . $quote . '/items/' . $line,$actors['estimator'][0],array_replace($item,['calculated_qty'=>'1','_token'=>$actors['estimator'][1]])); check($status===422,'Calculated quantity cannot be forged');
    foreach (['qty'=>'1.0001','unit_price'=>'1.001','width_mm'=>'','total'=>'0','area_m2'=>'0'] as $key=>$value) { [$status]=http('/quotations/' . $quote . '/items/' . $line,$actors['estimator'][0],array_replace($item,[$key=>$value,'_token'=>$actors['estimator'][1]])); check($status===422,'Invalid or forged line field: ' . $key); }
    [$status]=http('/quotations/' . $quote . '/items',$actors['estimator'][0],array_replace($item,['qty'=>'99999999999.999','unit_price'=>'9999999999999.99','_token'=>$actors['estimator'][1]])); check($status===422,'Decimal multiplication overflow rejected before persistence');
    [$status]=http('/quotations/' . $quote,$actors['estimator'][0],array_replace($header,['discount'=>'5.00','_token'=>$actors['estimator'][1]]));
    check($status===302 && QuotationRepository::find($quote)['total']==='38.26','Discount applied before VAT');
    [$status]=http('/quotations/' . $quote,$actors['estimator'][0],array_replace($header,['discount'=>'99.00','_token'=>$actors['estimator'][1]])); check($status===422,'Discount cannot exceed subtotal');
    [$status]=http('/quotations/' . $quote . '/items/' . $line . '/delete',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'_reason'=>'Remove last line with a discount']); check($status===422 && DB::value('SELECT deleted_at FROM quotation_items WHERE id=?',[$line])===null,'Removing line cannot invalidate discount; rollback preserves item');
    foreach (['status'=>'approved','total'=>'0','number'=>'FORGED','revision'=>'2'] as $key=>$value) { [$status]=http('/quotations/' . $quote,$actors['estimator'][0],$header+[$key=>$value,'_token'=>$actors['estimator'][1]]); check($status===422,'Workflow header cannot be forged: ' . $key); }
    foreach (['/leads','/quotations','/lists/leads/data','/lists/quotations/data','/lists/quotation_items/data'] as $path) { [$status]=http($path,$actors['denied'][0]); check($status===403,'Denied: ' . $path); }
    [$status]=http('/quotations/' . $quote,$actors['own'][0]); check($status===404,'Quote own scope excludes foreign series');
    [$status]=http('/quotations/' . $quote,$actors['sales'][0]); check($status===200,'Sales owner can view quotation');
    [$status]=http('/quotations/' . $quote . '/edit',$actors['sales'][0]); check($status===403,'Sales cannot edit quotation prices');
    [$status,$body]=http('/lists/quotations/export?format=csv&q=' . QuotationRepository::find($quote)['number'],$actors['export_own'][0]); check($status===200 && !str_contains($body,QuotationRepository::find($quote)['number']),'Quotation export scope intersects view');
    [$status]=http('/quotations/' . $quote . '/send',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); check($status===409,'Cannot send before approval');
    [$status]=http('/quotations/' . $quote . '/submit',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]);
    $approval=(int) QuotationRepository::find($quote)['approval_id']; check($status===302 && $approval && QuotationRepository::find($quote)['status']==='pending','Submit creates approval and locks draft');
    [$status]=http('/quotations/' . $quote . '/items',$actors['estimator'][0],$item+['_token'=>$actors['estimator'][1]]); check($status===409,'Pending quote rejects item changes');
    [$status]=http('/approvals/' . $approval . '/decide',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'decision'=>'approve']); check($status===403,'Requester cannot approve own quotation');
    [$status]=http('/approvals/' . $approval . '/cancel',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'reason'=>'Withdraw temporary quotation request']);
    check($status===302 && QuotationRepository::find($quote)['status']==='draft','Withdrawal atomically unlocks draft');
    [$status]=http('/quotations/' . $quote . '/submit',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); $approval=(int) QuotationRepository::find($quote)['approval_id']; check($status===302,'Withdrawn quote can resubmit');
    [$status]=http('/approvals/' . $approval . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302 && QuotationRepository::find($quote)['status']==='approved','Commercial approver authorizes sending');
    [$status]=http('/quotations/' . $quote,$actors['estimator'][0],$header+['_token'=>$actors['estimator'][1]]); check($status===409,'Approved revision is immutable');
    [$status]=http('/quotations/' . $quote . '/send',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); check($status===302 && QuotationRepository::find($quote)['status']==='sent' && LeadRepository::find($lead)['status']==='quoted','Sending quotation advances lead');
    [$status]=http('/quotations/' . $quote . '/revise',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'revision_reason'=>'Client requested new commercial offer']);
    $revision=(int) DB::value('SELECT id FROM quotations WHERE lead_id=? AND revision=2',[$lead]); check($status===302 && $revision && QuotationRepository::find($revision)['total']==='38.26' && count(QuotationRepository::items($revision))===1,'Revision copies lines and recalculates totals');
    check(QuotationRepository::find($quote)['status']==='sent','Previous sent offer remains while revised draft is prepared');
    [$status]=http('/quotations/' . $quote . '/revise',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'revision_reason'=>'Duplicate revision is not allowed']); check($status===409,'Cannot revise an older revision');
    [$status]=http('/quotations/' . $revision . '/submit',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); $revApproval=(int) QuotationRepository::find($revision)['approval_id']; check($status===302,'Revision submits for its own approval');
    [$status]=http('/approvals/' . $revApproval . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'reject','note'=>'Pricing must be revised for client']); check($status===302 && QuotationRepository::find($revision)['status']==='rejected','Rejection preserves immutable revision with reason');
    [$status]=http('/quotations/' . $revision . '/revise',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'revision_reason'=>'Address the commercial review comments']);
    $third=(int) DB::value('SELECT id FROM quotations WHERE lead_id=? AND revision=3',[$lead]); check($status===302 && $third,'Rejected quotation can be revised');
    [$status]=http('/quotations/' . $third . '/submit',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); $thirdApproval=(int) QuotationRepository::find($third)['approval_id'];
    [$status]=http('/approvals/' . $thirdApproval . '/decide',$actors['approver'][0],['_token'=>$actors['approver'][1],'decision'=>'approve']); check($status===302,'Third revision approved');
    [$status]=http('/quotations/' . $third . '/send',$actors['estimator'][0],['_token'=>$actors['estimator'][1]]); check($status===302 && QuotationRepository::find($quote)['status']==='superseded','Sending replacement supersedes prior active offer');
    [$status]=http('/quotations/' . $quote . '/decide',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'decision'=>'accepted','reason'=>'Client accepted obsolete commercial offer']); check($status===409,'Superseded offer cannot be accepted');
    [$status]=http('/quotations/' . $third . '/decide',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'decision'=>'accepted','reason'=>'Client confirmed acceptance of this revision']); check($status===302 && QuotationRepository::find($third)['status']==='accepted','Client acceptance recorded separately from internal approval');
    [$status]=http('/quotations/' . $third . '/revise',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'revision_reason'=>'Attempt to alter accepted offer']); check($status===409,'Accepted offer cannot be revised');
    rejects(fn()=>LeadRepository::delete($lead,'Delete lead linked to commercial offer'),409,'Quotation reference guards lead deletion');
    [$status]=http('/leads/' . $lead . '/lost',$adminSid,['_token'=>$token,'loss_reason'=>'Attempt to close accepted offer as lost']); check($status===409,'Accepted offer prevents closing lead as lost');
    foreach (['leads','quotations','quotation_items'] as $list) { foreach (['csv','xlsx','pdf'] as $format) { [$status,$body]=http('/lists/' . $list . '/export?format=' . $format,$adminSid); check($status===200 && ($format==='csv' || str_starts_with($body,$format==='pdf' ? '%PDF' : 'PK')),$list . ' export ' . $format); } }
    [$status,$body]=http('/quotations/' . $third . '/pdf',$actors['estimator'][0]); check($status===200 && str_starts_with($body,'%PDF'),'Quotation document PDF');
    [$status]=http('/quotations/' . $third . '/pdf',$actors['own'][0]); check($status===404,'Quotation PDF obeys record scope');
    foreach (['/leads/create','/leads/' . $lead,'/leads/' . $lead . '/edit','/quotations','/quotations/' . $third,'/quotations/' . $revision] as $path) { [$status,$body]=http($path,$adminSid); check($status===200 && !str_contains($body,'Warning:'),'Rendered commercial page: ' . $path); labelledControls($body,$path); }
    $draftLead=LeadRepository::save(array_replace($base,['code'=>'COMM-DRAFT-' . $stamp,'name'=>'Draft project ' . $stamp]));
    $draft=QuotationRepository::create($draftLead,$header);
    $draftLine=QuotationRepository::saveItem($draft,$item);
    foreach (['/quotations/' . $draft . '/edit','/quotations/' . $draft . '/items/create','/quotations/' . $draft . '/items/' . $draftLine . '/edit','/leads/' . $draftLead . '/quotations/create'] as $path) { [$status,$body]=http($path,$adminSid); check($status===200 && !str_contains($body,'Warning:'),'Rendered draft form: ' . $path); labelledControls($body,$path); }
    [$status]=http('/quotations/' . $draft . '/items/' . $line . '/edit',$adminSid); check($status===404,'Quotation item cannot cross parent');
    $pdf=tempnam('/tmp','comm-doc-'); $uploads[]=$pdf;
    $mpdf=new \Mpdf\Mpdf(['tempDir'=>BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Quotation specification</p>'); file_put_contents($pdf,$mpdf->Output('','S'));
    [$status]=http('/files/upload',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'entity_type'=>'quotation','entity_id'=>$draft,'files[0]'=>new CURLFile($pdf,'application/pdf','specification.pdf')],true);
    $attachment=DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=? ORDER BY id DESC LIMIT 1',['quotation',$draft]); if ($attachment) { $paths[]=[$attachment['disk'],$attachment['path']]; } check($status===302 && $attachment,'Draft quotation document upload');
    [$status]=http('/files/' . $attachment['id'],$actors['viewer'][0]); check($status===200,'Quotation-only viewer can read document');
    [$status]=http('/files/' . $attachment['id'],$actors['own'][0]); check($status===404,'Quotation document obeys scope');
    [$status]=http('/files/upload',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'entity_type'=>'quotation','entity_id'=>$third]); check($status===403,'Accepted quotation documents are locked');
    $defs=[]; foreach (['leads','quotation_items'] as $type) { $defs[$type]=Importer::definition($type); [$status,$body]=http('/import/' . $type . '/template',$adminSid); check($status===200 && str_starts_with($body,'PK'),$type . ' import template'); }
    $leadImport=['code'=>'COMM-IMP-' . $stamp,'name'=>'Imported lead ' . $stamp,'client_snapshot'=>'Imported prospect','sales_user_id'=>'comm-test-sales-' . $stamp,'estimator_user_id'=>'comm-test-estimator-' . $stamp];
    check(Importer::validate($defs['leads'],[2=>$leadImport])===[] && Importer::commit($defs['leads'],[2=>$leadImport])['created']===1,'Lead import resolves user assignments');
    $atomicLead=array_replace($leadImport,['code'=>'COMM-ATOMIC-' . $stamp]);
    rejects(fn()=>Importer::commit($defs['leads'],[2=>$atomicLead,3=>array_replace($atomicLead,['code'=>'COMM-BAD-' . $stamp,'sales_user_id'=>'Missing user'])]),422,'Lead import fails atomically'); check(!LeadRepository::resolve($atomicLead['code']),'No partial imported leads');
    $dq=QuotationRepository::find($draft); $itemImport=$item+['number'=>$dq['number'],'revision'=>'1'];
    check(Importer::validate($defs['quotation_items'],[2=>$itemImport])===[] && Importer::commit($defs['quotation_items'],[2=>$itemImport])['created']===1,'Quotation item import calculates totals');
    $count=(int)DB::value('SELECT COUNT(*) FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL',[$draft]);
    rejects(fn()=>Importer::commit($defs['quotation_items'],[2=>$itemImport,3=>array_replace($itemImport,['qty'=>'-1'])]),422,'Quotation item import rejects invalid quantity atomically'); check((int)DB::value('SELECT COUNT(*) FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL',[$draft])===$count,'No partial imported quotation items');
    check(Importer::validate($defs['quotation_items'],[2=>array_replace($itemImport,['number'=>QuotationRepository::find($third)['number'],'revision'=>'3'])])!==[],'Accepted revision rejects item import');
    $csv=tempnam('/tmp','comm-import-'); $uploads[]=$csv;
    file_put_contents($csv,"Lead code,Project name,Prospective client name,Sales owner\nCOMM-HTTP-$stamp,HTTP enquiry $stamp,HTTP prospect,comm-test-sales-$stamp\n");
    [$status,$body]=http('/import/leads/preview',$adminSid,['_token'=>$token,'file'=>new CURLFile($csv,'text/csv','leads.csv')],true); preg_match('/name="token" value="([a-f0-9]+)"/',$body,$match); check($status===200 && isset($match[1]) && str_contains($body,'Ready'),'HTTP lead import preview');
    [$status]=http('/import/leads/commit',$adminSid,['_token'=>$token,'token'=>$match[1]]); check($status===302 && LeadRepository::resolve('COMM-HTTP-' . $stamp),'HTTP lead import commit');
    [$status,$body]=http('/quotations',$actors['viewer'][0]); check($status===200 && str_contains($body,'href="' . route('quotations.index') . '"'),'Quotation-only user has accessible fallback navigation');
    // Private fixture rule only: never scan all application alarms or send queued mail.
    DB::update('quotations',['status'=>'sent','valid_until'=>date('Y-m-d',strtotime('+1 day'))],'id=?',[$draft]);
    $alarmItems=array_values(array_filter(QuotationRepository::alarmItems(),fn($i)=>(int)$i['entity_id']===$draft));
    // Restrict recipients to fixture users for the notification check.
    foreach ($alarmItems as &$alarmItem) { $alarmItem['recipients']=array_values(array_intersect($alarmItem['recipients'],$users)); } unset($alarmItem);
    $rule='test_quotation_' . $stamp;
    check(count($alarmItems)===1 && in_array($actors['sales'][2],$alarmItems[0]['recipients'],true) && in_array($actors['estimator'][2],$alarmItems[0]['recipients'],true),'Expiry reminder includes authorized sales and estimator');
    check(Alarms::sync($rule,$alarmItems)===[1,0] && Alarms::sync($rule,$alarmItems)===[0,0],'Quotation expiry reminders deduplicate');
    DB::update('quotations',['valid_until'=>date('Y-m-d',strtotime('-1 day'))],'id=?',[$draft]);
    [$status]=http('/quotations/' . $draft . '/decide',$actors['estimator'][0],['_token'=>$actors['estimator'][1],'decision'=>'accepted','reason'=>'Attempt to accept expired commercial offer']); check($status===409,'Expired sent quote cannot be accepted');
    check(QuotationRepository::expireDue($draft)>=1 && QuotationRepository::find($draft)['status']==='expired','Expiry job marks overdue sent offers expired');
    check(!array_filter(QuotationRepository::alarmItems(),fn($i)=>(int)$i['entity_id']===$draft) && Alarms::sync($rule,[])===[0,1],'Expired offer resolves reminder');
    // An accepted older offer must also block a prepared replacement.
    $raceLead=LeadRepository::save(array_replace($base,['code'=>'COMM-RACE-' . $stamp,'name'=>'Race project ' . $stamp]));
    $race=QuotationRepository::create($raceLead,$header); QuotationRepository::saveItem($race,$item);
    DB::update('quotations',['status'=>'sent'],'id=?',[$race]); $replacement=QuotationRepository::revise($race,'Prepare new offer while client is reviewing');
    QuotationRepository::customerDecision($race,'accepted','Client accepted the earlier sent revision');
    rejects(fn()=>QuotationRepository::saveItem($replacement,$item),409,'Acceptance freezes unfinished replacements');
    DB::update('quotations',['status'=>'approved'],'id=?',[$replacement]); rejects(fn()=>QuotationRepository::send($replacement),409,'Cannot send replacement after another revision accepted');
    $menus=array_merge(...array_column(Menu::build(),'items')); check(count(array_filter($menus,fn($i)=>$i['route']==='leads.index'))===1 && !array_filter($menus,fn($i)=>$i['route']==='quotations.index'),'Quotations uses owning Leads navigation');
    echo "All commercial checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach (DB::all('SELECT id FROM leads WHERE code LIKE ? OR name LIKE ?',['%' . $stamp . '%','%' . $stamp . '%']) as $l) {
        foreach (DB::all('SELECT id, approval_id, number FROM quotations WHERE lead_id=?',[$l['id']]) as $q) {
            DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ? AND html LIKE ?', ['%' . $q['number'] . '%', '%/approvals/%']);
            DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['quotation',$q['id']]); DB::run('DELETE FROM quotation_items WHERE quotation_id=?',[$q['id']]);
            DB::update('quotations',['approval_id'=>null,'supersedes_id'=>null],'id=?',[$q['id']]);
            foreach (DB::all('SELECT id FROM approvals WHERE entity_type=? AND entity_id=?',['quotation',$q['id']]) as $a) { DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]); DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]); }
            DB::run('DELETE FROM notifications WHERE entity_type=? AND entity_id=?',['quotation',$q['id']]); DB::run('DELETE FROM alarms WHERE entity_type=? AND entity_id=?',['quotation',$q['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['quotation',$q['id']]);
        }
        DB::run('DELETE FROM quotations WHERE lead_id=?',[$l['id']]); DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?',['lead',$l['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['lead',$l['id']]); DB::run('DELETE FROM leads WHERE id=?',[$l['id']]);
    }
    foreach ($clients as $id) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$id]); DB::run('DELETE FROM clients WHERE id=?',[$id]); }
    foreach ($users as $id) { DB::run('DELETE FROM notifications WHERE user_id=?',[$id]); DB::run('DELETE FROM user_permissions WHERE user_id=?',[$id]); DB::run('DELETE FROM users WHERE id=?',[$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id=?',[$id]); DB::run('DELETE FROM roles WHERE id=?',[$id]); }
    foreach ($sessions as $sid) { session_id($sid); App::startSession(); session_destroy(); }
    foreach ($paths as [$disk,$path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $path) { if (is_file($path)) { unlink($path); } }
    ob_end_flush();
}
