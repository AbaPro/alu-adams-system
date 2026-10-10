<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/dashboards.php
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
    session_id('dashboard-test-' . bin2hex(random_bytes(12)));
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


use App\Core\{Audit,Auth,ListQuery,Permission};
use App\Modules\Dashboard\{MetricRepository as R,ActivityRepository as A};
Router::load();
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$act($admin);
$values=fn($rows)=>array_column($rows,'value','metric_key');
try{
 DB::pdo()->beginTransaction();$rows=R::rows();check(count($rows)===14,'Admin sees fourteen defined current indicators');
 foreach(R::METRICS as $id=>$m){$def=ListQuery::definition($m[0]);[$q,$p]=ListQuery::baseWhere($def);$expected=(int)DB::value('SELECT COUNT(DISTINCT '.$def['id'].') FROM '.$def['from'].' WHERE ('.$q.') AND ('.$m[3].')',$p);check((int)$values($rows)[$id]===$expected,'Indicator matches authoritative source rows: '.$id);}
 check(count(R::rows(['area'=>'hr']))===3,'Area filter limits indicators');rejects(fn()=>R::rows(['area'=>"hr' OR 1=1"]),422,'Report area rejects injection');rejects(fn()=>R::rows(['area'=>['hr']]),422,'Report area rejects arrays');
 $role=DB::insert('roles',['name'=>'Fictional dashboard verifier','slug'=>'dash-test-'.bin2hex(random_bytes(6)),'is_super'=>0]);$dept=DB::value('SELECT id FROM departments LIMIT 1');
 $make=function(string $name,?int $d=null)use($admin,$role){$u=DB::one('SELECT * FROM users WHERE id=?',[$admin]);unset($u['id']);$u['username']='dash-test-'.bin2hex(random_bytes(6));$u['email']=null;$u['name']=$name;$u['role_id']=$role;$u['department_id']=$d;return DB::insert('users',$u);};
 $reader=$make('Fictional dashboard reader',(int)$dept);$other=$make('Fictional other actor',null);
 $grant=function(string $key,string $scope='all')use($role){$pid=DB::value('SELECT id FROM permissions WHERE `key`=?',[$key]);DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) VALUES(?,?,?) ON DUPLICATE KEY UPDATE scope=VALUES(scope)',[$role,$pid,$scope]);Permission::reset();};
 $grant('dashboard.kpis.view');$grant('dashboard.kpis.export');$act($reader);check(R::rows()===[],'Report permission alone exposes no source counts');
 $act($admin);$grant('hr.employees.view');$grant('hr.employees.export');$act($reader);check(array_keys(R::available())===['employees_active'],'Only source-authorized indicator appears');
 $act($admin);$eid=DB::insert('employees',['code'=>'DASH-TEST-'.bin2hex(random_bytes(6)),'name'=>'Fictional scoped dashboard employee','hire_date'=>date('Y-m-d'),'user_id'=>$reader,'department_id'=>$dept,'created_by'=>$admin]);
 $grant('hr.employees.view','own');$act($reader);check((int)$values(R::rows())['employees_active']===1,'Source own scope excludes other active employees');
 $act($admin);$grant('hr.employees.view');$grant('dashboard.kpis.view','own');$act($reader);check((int)$values(R::rows())['employees_active']===1,'Report own scope independently narrows broad source view');
 $act($admin);$grant('dashboard.kpis.view');$grant('dashboard.kpis.export','own');$act($reader);check((int)$values(R::rows([],true))['employees_active']===1,'Independent report export scope narrows screen totals');
 $act($admin);$grant('dashboard.kpis.export');$grant('hr.employees.export','own');$act($reader);check((int)$values(R::rows([],true))['employees_active']===1,'Source own export scope independently narrows report export');
 $act($admin);DB::run('DELETE FROM role_permissions WHERE role_id=? AND permission_id=(SELECT id FROM permissions WHERE `key`=?)',[$role,'hr.employees.export']);$act($reader);check(R::available(true)===[],'Report export cannot bypass denied source export');
 $act($admin);$grant('finance.reports.view');$grant('finance.bills.view');$act($reader);check(!isset(R::available()['bills_overdue']),'Finance counts require separate balance permission');
 $act($admin);$grant('finance.view_balances');$act($reader);check(isset(R::available()['bills_overdue']),'Finance indicator appears only with source and balance grants');
 $act($admin);$pid=DB::value("SELECT id FROM permissions WHERE `key`='finance.view_balances'");DB::insert('user_permissions',['user_id'=>$reader,'permission_id'=>$pid,'effect'=>'deny','created_by'=>$admin,'reason'=>'Fictional dashboard boundary verification']);$act($reader);check(!isset(R::available()['bills_overdue']),'Explicit balance deny removes Finance indicator');
 $act($admin);$grant('hr.activity.view_all','own');$grant('hr.activity.export','all');$act($reader);Audit::log('employee',$eid,'test_activity',null,['national_id'=>'SECRET-ID','salary'=>'SECRET-SALARY'],'SECRET-REASON');$mine=(int)DB::pdo()->lastInsertId();$act($other);Audit::log('security',null,'test_activity',null,['password_hash'=>'SECRET-HASH'],'SECRET-OTHER');$foreign=(int)DB::pdo()->lastInsertId();
 $act($reader);$def=ListQuery::definition('people_activity');$result=ListQuery::run($def,['f'=>['action'=>'test_activity']]);check(count($result['rows'])===1&&$result['rows'][0]['__id']==$mine,'Activity own scope follows actor and excludes other activity');check(!str_contains(json_encode($result),'SECRET'),'Metadata SELECT cannot expose before/after, reasons or private values');check(!isset(A::actors()[$other]),'Activity actor options do not enumerate out-of-scope actors');
 $act($admin);$grant('hr.activity.view_all','department');$act($reader);$result=ListQuery::run(ListQuery::definition('people_activity'),['f'=>['action'=>'test_activity']]);check(count($result['rows'])===1,'Department activity scope follows actor department');
 $act($admin);$grant('hr.activity.view_all');$grant('hr.activity.export','own');$act($reader);$result=ListQuery::run(ListQuery::definition('people_activity'),['f'=>['action'=>'test_activity']],false);check(count($result['rows'])===1,'Activity export scope intersects broader view');
 check(!can('users.edit')&&!can('hr.employees.edit')&&!can('hr.contracts.view_salary')&&!can('technical.work_orders.view'),'Activity permission grants no mutation, salary or source bypass');
 $act($admin);$def=R::definition(true);$result=ListQuery::run($def,[] ,false);check(count($result['rows'])===14,'Shared export engine handles parameterized aggregate definition');
 DB::pdo()->rollBack();
 [$sid,$token]=sessionFor($admin);foreach(['/','/reports/kpis','/reports/kpis?area=hr','/people-activity'] as $url){[$status,$body]=http($url,$sid);check($status===200&&!str_contains($body,'Fatal error'),'Page renders '.$url);labelledControls($body,$url);}
 foreach(['csv','xlsx','pdf'] as $fmt){[$status,$body]=http('/reports/kpis/export?area=hr&format='.$fmt,$sid);check($status===200&&strlen($body)>100,'KPI export '.$fmt);[$status,$body]=http('/lists/people_activity/export?f[entity]=employee&format='.$fmt,$sid);check($status===200&&strlen($body)>100,'Activity metadata export '.$fmt);}
 [$status]=http('/reports/kpis?area=invalid',$sid);check($status===422,'HTTP report rejects invalid area');[$status]=http('/reports/kpis/export?format=bad',$sid);check($status===400,'HTTP export rejects unsupported format');
 $finance=(int)DB::value("SELECT id FROM users WHERE username='demo.exit.finance'");[$fsid]=sessionFor($finance);[$status]=http('/people-activity',$fsid);check($status===403,'Finance cannot access HR activity without grant');[$status]=http('/lists/people_activity/data',$fsid);check($status===403,'Shared activity endpoint enforces permission');
 $act($admin);$menu=json_encode(Menu::build());check(!str_contains($menu,'People activity')&&!str_contains($menu,'Operational KPI report'),'Secondary reports do not duplicate sidebar');
 echo "All dashboard and activity checks passed.\n";
}catch(Throwable $e){if(DB::pdo()->inTransaction())DB::pdo()->rollBack();throw $e;}
ob_end_flush();
