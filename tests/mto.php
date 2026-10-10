<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/mto.php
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
    session_id('mto-test-' . bin2hex(random_bytes(12)));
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

use App\Modules\Mto\MtoRepository as R;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Outputs\OutputRepository as O;
use App\Core\{Importer,Auth,Permission};
Router::load();$stamp=bin2hex(random_bytes(6));$projects=$clients=$users=$roles=$sessions=$paths=[];
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
try {
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');[$sid,$token]=sessionFor($admin);$sessions[]=$sid;$act($admin);
 foreach(['checker'=>[R::PREFIX.'check'=>'all',R::PREFIX.'approve'=>'all'],'viewer'=>[R::PREFIX.'view'=>'all',R::PREFIX.'export'=>'all'],'other'=>[R::PREFIX.'view'=>'assigned',R::PREFIX.'export'=>'assigned'],'editor'=>[R::PREFIX.'view'=>'all',R::PREFIX.'edit'=>'all']] as $kind=>$grants){$role=DB::insert('roles',['name'=>'MTO fixture '.$kind,'slug'=>'mto-'.$kind.'-'.$stamp]);$roles[]=$role;foreach($grants as $key=>$scope)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,$scope,$key]);$u=DB::insert('users',['name'=>'MTO fixture '.$kind,'username'=>'mto-'.$kind.'-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$u;[$s,$t]=sessionFor($u);$sessions[]=$s;$actors[$kind]=[$s,$t,$u];}
 $act($admin);$client=ClientRepository::save(['code'=>'MT-C-'.$stamp,'name'=>'MTO test '.$stamp,'type'=>'contractor']);$clients[]=$client;$base=['code'=>'MT-P-'.$stamp,'name'=>'MTO project '.$stamp,'client_id'=>$client,'project_manager_id'=>$admin,'stage'=>'mto','status'=>'active'];$project=P::save($base);$projects[]=$project;$other=P::save(array_replace($base,['code'=>'MT-O-'.$stamp]));$projects[]=$other;
 $header=['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14','boq_ref'=>'MTO fixture '.$stamp];
 [$status]=http('/material-takeoffs',$sid,$header);check($status===403,'MTO CSRF protection');$id=R::save($header);check(R::find($id)['revision']===0,'Generated first revision and permanent number');rejects(fn()=>R::save($header+['status'=>'approved']),422,'Forged MTO workflow rejected');
 $line=['section'=>'ACC','description'=>'MTO test accessory','unit'=>'pc','qty'=>'3','unit_price'=>'10.01','required_date'=>date('Y-m-d',strtotime('+7 days'))];$l=R::saveLine($id,$line);check(R::lines($id)[0]['total_price']==='34.23','Exact decimal VAT calculated on unrounded line amount');check(R::find($id)['total_amount']==='34.23','Header total follows line total');
 rejects(fn()=>R::saveLine($id,array_replace($line,['qty'=>'0'])),422,'Positive quantity enforced');rejects(fn()=>R::saveLine($id,array_replace($line,['unit_price'=>'1.001'])),422,'Money precision enforced');rejects(fn()=>R::saveLine($id,$line+['price_per_kg'=>'1','total_weight_kg'=>'5']),422,'Ambiguous price basis rejected');rejects(fn()=>R::submit($id),422,'Required MTO documents enforced');
 rejects(fn()=>R::saveLine($id,array_replace($line,['qty_with_spare'=>'2'])),422,'Quantity with spare cannot be below required quantity');$paper=R::saveLine($id,array_replace($line,['section'=>'GASKET','unit_price'=>null,'qty_with_spare'=>'3.5','alloy'=>'6063-T6','drawing_ref'=>'SD-101','weight_per_m'=>'0.875']));$pl=R::line($id,$paper);check($pl['section']==='GASKET' && $pl['qty_with_spare']==='3.500' && $pl['alloy']==='6063-T6' && $pl['drawing_ref']==='SD-101' && $pl['weight_per_m']==='0.875','Paper-form line fields and gasket section stored');R::deleteLine($id,$paper,'Remove paper-form field fixture line');
 $weight=R::saveLine($id,array_replace($line,['section'=>'ALU','qty'=>'2','unit_price'=>null,'price_per_kg'=>'5','total_weight_kg'=>'3.125']));check(R::line($id,$weight)['total_price']==='17.81','Weight pricing and VAT use exact decimals');
 $product=(int)DB::value('SELECT product_id FROM product_bom WHERE deleted_at IS NULL LIMIT 1');check($product>0,'BOM fixture available');$output=O::save(['project_id'=>$project,'product_id'=>$product,'item_code'=>'MT-'.$stamp,'description'=>'MTO output fixture','width_mm'=>'1200','height_mm'=>'1500','qty'=>2]);$count=R::fromOutput($id,$output,date('Y-m-d',strtotime('+7 days')),'Review estimate for the MTO fixture');check($count>0,'Output estimates create material snapshots');$source=DB::one('SELECT * FROM mto_items WHERE mto_id=? AND source_snapshot IS NOT NULL LIMIT 1',[$id]);$snapshot=json_decode($source['source_snapshot'],true);check($snapshot['width_mm']==='1200.000' && $snapshot['pieces']===2,'Output/BOM provenance retained');rejects(fn()=>R::fromOutput($id,$output,date('Y-m-d'),'Repeat estimate to test duplicate guards'),409,'Duplicate output BOM addition blocked');
 rejects(fn()=>O::delete($output,'Attempt deleting an output linked to a material takeoff'),409,'MTO source protects output deletion');
 $outside=O::save(['project_id'=>$other,'product_id'=>$product,'item_code'=>'MT-O-'.$stamp,'description'=>'Other output','width_mm'=>'1200','height_mm'=>'1500','qty'=>1]);rejects(fn()=>R::saveLine($id,$line+['project_item_id'=>$outside]),422,'Cross-project output link rejected');
 $budget=\App\Modules\Budgets\BudgetRepository::create(['project_id'=>$project]);$budgetLine=\App\Modules\Budgets\BudgetRepository::saveLine($budget,['category'=>'accessories','description'=>'MTO budget allocation','qty'=>'100','amount'=>'1000','unit'=>'pc','warn_pct'=>'80']);rejects(fn()=>R::saveLine($id,$line+['budget_line_id'=>$budgetLine]),422,'Draft budget links rejected');DB::update('project_budgets',['status'=>'approved'],'id=?',[$budget]);$allocation=R::saveLine($id,$line+['budget_line_id'=>$budgetLine]);check(R::line($id,$allocation)['budget_line_id']===$budgetLine,'Compatible approved budget link accepted');check(!DB::value('SELECT id FROM budget_consumption WHERE budget_line_id=?',[$budgetLine]),'MTO planning does not post budget consumption');
 foreach(['/material-takeoffs','/material-takeoffs/create','/material-takeoffs/'.$id,'/material-takeoffs/'.$id.'/edit','/material-takeoffs/'.$id.'/lines/create','/material-takeoffs/'.$id.'/lines/'.$l.'/edit','/material-takeoffs/'.$id.'/lines/'.$l] as $url){[$status,$body]=http($url,$sid);check($status===200 && !str_contains($body,'Fatal error'),'MTO page '.$url);labelledControls($body,$url);}
 [$status,$body]=http('/material-takeoffs/'.$id,$actors['viewer'][0]);check($status===200 && !str_contains($body,'34.23') && !str_contains($body,'Priced total incl. VAT'),'View-only page hides MTO prices');
 [$status]=http('/material-takeoffs/'.$id,$actors['other'][0]);check($status===404,'Assigned unrelated actor cannot read MTO');[$status]=http('/material-takeoffs/'.$id.'/pdf',$actors['other'][0]);check($status===404,'PDF observes view scope');
 [$status,,$headers]=http('/technical-office',$actors['viewer'][0]);check($status===302 && $headers['location']===route('mto.index'),'MTO-only legacy bookmark redirects to Material takeoffs');
 [$status,$body]=http('/material-takeoffs',$actors['viewer'][0]);check($status===200 && substr_count($body,'href="/material-takeoffs"')===1 && !str_contains($body,'href="/technical-office"'),'MTO-only actor gets a direct Material takeoffs sidebar entry');
 $act($actors['editor'][2]);rejects(fn()=>R::saveLine($id,$line),403,'Non-price editor cannot inject prices');$newLine=array_replace($line,['unit_price'=>null,'qty'=>'4']);R::saveLine($id,$newLine,$l,'Correct quantities without price access');$act($admin);check(R::line($id,$l)['unit_price']==='10.01','Non-price edits preserve stored unit price');
 $def=Importer::definition('mto_items');$row=array_replace($line,['mto_number'=>R::find($id)['number']]);check(Importer::validate($def,[2=>$row])===[] && Importer::commit($def,[2=>$row])['created']===1,'Atomic MTO line import');$before=count(R::lines($id));try{Importer::commit($def,[2=>$row,3=>array_replace($row,['qty'=>'0'])]);throw new RuntimeException('Import should fail');}catch(HttpException $e){}check(count(R::lines($id))===$before,'Failed line import rolls back earlier rows');$numeric=array_replace($row,['art_no'=>42700,'finish'=>7003.0]);check(Importer::validate($def,[2=>$numeric])===[],'Numeric spreadsheet art numbers import as text');
 DB::insert('attachments',['entity_type'=>'mto','entity_id'=>$id,'disk'=>'local','path'=>'mto-test-'.$stamp.'.pdf','original_name'=>'MTO fixture.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('a',64),'uploaded_by'=>$admin]);$linkedDrawing=WorkflowFixtures::drawing($id);check(http('/material-takeoffs/'.$id.'/submittals',$sid,['submittals'=>[$linkedDrawing],'reason'=>'Verify link endpoint CSRF rejection'])[0]===403,'MTO link changes require CSRF');check(http('/material-takeoffs/'.$id.'/submittals',$sid,['_token'=>$token,'submittals'=>[$linkedDrawing],'reason'=>'Verify linked approved drawing through HTTP'])[0]===302,'Approved drawing link form submits through HTTP');$a=R::submit($id);check(R::find($id)['status']==='pending','Internal review freezes MTO');rejects(fn()=>R::saveLine($id,$line),409,'Pending lines lock');rejects(fn()=>R::lockDocuments($id),409,'Pending evidence locks');rejects(fn()=>\App\Core\Approval::decide($a,'approve'),403,'Requester cannot approve MTO');
 $act($actors['checker'][2]);\App\Core\Approval::decide($a,'reject','Correct the attached evidence before final review');$act($admin);check(R::find($id)['status']==='draft','Rejected approval restores draft');$a=R::submit($id);\App\Core\Approval::cancel($a,'Withdraw to check the MTO supporting document');check(R::find($id)['status']==='draft','Withdrawn review restores editable draft');$a=R::submit($id);$act($actors['checker'][2]);\App\Core\Approval::decide($a,'approve');$act($admin);check(R::find($id)['status']==='pending','Technical check alone does not approve MTO');$act($actors['checker'][2]);\App\Core\Approval::decide($a,'approve');$act($admin);$r=R::find($id);check($r['status']==='approved' && $r['checked_by']===$actors['checker'][2] && $r['approved_by']===$actors['checker'][2],'Two signoffs finalize immutable MTO');rejects(fn()=>R::saveLine($id,$line),409,'Approved lines cannot change');
 $rev=R::revise($id,'Update scope after the technical review meeting');check(R::find($rev)['revision']===1 && count(R::lines($rev))===count(R::lines($id)),'Revision copies frozen quantities and price snapshots');check(!DB::value('SELECT id FROM attachments WHERE entity_type=? AND entity_id=?',['mto',$rev]),'New revision requires fresh documents');rejects(fn()=>R::revise($id,'Try branching an earlier approved material takeoff'),409,'Old version cannot branch');R::delete($rev,'Discard unused draft and restore approved original');check(R::find($id)['is_current']==1,'Deleting unused draft restores predecessor');$rev=R::revise($id,'Prepare another revision with corrected requirements');check(R::find($rev)['revision']===2,'Deleted revision numbers are not reused');
 foreach(['mtos','mto_items'] as $list){[$status,$body]=http('/lists/'.$list.'/data?draw=1&start=0&length=20',$actors['other'][0]);check($status===200 && json_decode($body,true)['recordsFiltered']===0,'List scope '.$list);foreach(['csv','xlsx','pdf'] as $format){[$status,$body]=http('/lists/'.$list.'/export?format='.$format.'&f['.($list==='mtos'?'project_id':'mto_id').']='.$id,$sid);check($status===200 && strlen($body)>70,'Export '.$list.' '.$format);}}
 [$status,$body]=http('/material-takeoffs/'.$id.'/pdf',$sid);check($status===200 && str_starts_with($body,'%PDF'),'Sectioned MTO PDF');[$status,$body]=http('/material-takeoffs/'.$id.'/pdf?priced=1',$sid);check($status===200 && str_starts_with($body,'%PDF'),'Priced Material Allocation PDF');[$status,$body]=http('/lists/mto_items/export?format=csv&f[mto_id]='.$id,$actors['viewer'][0]);check($status===200 && !str_contains($body,'Unit price') && !str_contains($body,'34.23'),'Non-price exports hide financial fields');
 rejects(fn()=>P::delete($project,'Try deleting the project used by material takeoffs'),409,'MTO project reference protects deletion');
 $pr=P::find($project);P::save(array_replace($pr,['status'=>'on_hold']),$project);rejects(fn()=>R::saveLine($rev,$line),409,'Paused project blocks MTO changes');P::save(array_replace($pr,['project_manager_id'=>$actors['other'][2]]),$project);[$status]=http('/material-takeoffs/'.$id,$actors['other'][0]);check($status===200,'Live manager assignment grants scoped MTO access');
 echo "All MTO checks passed.\n";
} finally {
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();
 foreach($projects as $p){WorkflowFixtures::cleanProject((int)$p);foreach(DB::all('SELECT id FROM mtos WHERE project_id=?',[$p]) as $m){DB::update('mtos',['approval_id'=>null,'supersedes_mto_id'=>null],'id=?',[$m['id']]);foreach(DB::all('SELECT id,title FROM approvals WHERE entity_type=? AND entity_id=?',['mto',$m['id']]) as $a){DB::run('DELETE FROM mail_queue WHERE sent_at IS NULL AND subject LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM notifications WHERE title LIKE ?',['%'.$a['title'].'%']);DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a['id']]);DB::run('DELETE FROM approvals WHERE id=?',[$a['id']]);}foreach(['attachments','notifications','search_index'] as $t)DB::run("DELETE FROM `$t` WHERE entity_type=? AND entity_id=?",['mto',$m['id']]);DB::run('DELETE FROM mto_items WHERE mto_id=?',[$m['id']]);}DB::run('DELETE FROM mtos WHERE project_id=?',[$p]);DB::run('DELETE FROM mto_series WHERE project_id=?',[$p]);foreach(DB::all('SELECT id FROM project_budgets WHERE project_id=?',[$p]) as $b){DB::run('DELETE FROM budget_lines WHERE budget_id=?',[$b['id']]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_budget',$b['id']]);}DB::run('DELETE FROM project_budgets WHERE project_id=?',[$p]);foreach(DB::all('SELECT id FROM project_items WHERE project_id=?',[$p]) as $o){foreach(DB::all('SELECT id FROM project_item_units WHERE project_item_id=?',[$o['id']]) as $u)DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item_unit',$u['id']]);DB::run('DELETE FROM project_item_units WHERE project_item_id=?',[$o['id']]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project_item',$o['id']]);}DB::run('DELETE FROM project_items WHERE project_id=?',[$p]);DB::run('DELETE FROM user_project_access WHERE project_id=?',[$p]);DB::run('DELETE FROM projects WHERE id=?',[$p]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['project',$p]);}
 foreach($clients as $c){DB::run('DELETE FROM clients WHERE id=?',[$c]);DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?',['client',$c]);}foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}DB::run('DELETE FROM number_sequences WHERE seq_key=? AND scope LIKE ?',['mto','%'.$stamp.'%']);foreach($sessions as $s){session_id($s);App::startSession();session_destroy();}ob_end_flush();
}
