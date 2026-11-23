<?php
declare(strict_types=1);
/** HTTP coverage using the idempotent fictional training examples. Run as www-data after seed-demo. */
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{App,DB,Router};
Router::load();
function request(string $path,string $sid,string $method='GET'): array {
 $h=curl_init('http://127.0.0.1'.$path);curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIE=>'aluadams_sid='.$sid,CURLOPT_TIMEOUT=>30]);if($method==='POST')curl_setopt($h,CURLOPT_POST,true);$body=curl_exec($h);$code=curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_close($h);return [$code,$body];
}
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);echo "ok   $message\n";}
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
session_id('finance-pages-'.bin2hex(random_bytes(10)));App::startSession();$_SESSION=['user_id'=>$admin,'last_seen'=>time(),'session_version'=>1,'_csrf'=>bin2hex(random_bytes(32))];$sid=session_id();session_write_close();
$contract=(int)DB::value("SELECT id FROM contracts WHERE number='DEMO-FINANCE-CONTRACT'");
$ipc=(int)DB::value("SELECT id FROM progress_billings WHERE description='Fictional first milestone certificate — training only' AND deleted_at IS NULL");
$advance=(int)DB::value("SELECT id FROM customer_advances WHERE reference='DEMO-FINANCE-ADVANCE'");
$custody=(int)DB::value("SELECT id FROM custodies WHERE purpose='Fictional no-login representative advance — training only' AND deleted_at IS NULL");
$statement=(int)DB::value("SELECT id FROM treasury_statements WHERE description LIKE 'Fictional statement draft — training only.%'");
$project=(int)DB::value("SELECT id FROM projects WHERE code='DEMO-FINANCE-2026'");
$analytic=(int)DB::value("SELECT id FROM analytic_accounts WHERE code='DEMO-FIN-OPERATING'");
$party=(int)DB::value("SELECT id FROM finance_parties WHERE code='DEMO-FIN-CLIENT'");
check($contract && $ipc && $advance && $custody && $statement,'Fictional training examples exist');
$paths=['/finance/customer-advances','/finance/customer-advances/create',"/finance/customer-advances/$advance","/finance/customer-advances/$advance/edit",'/finance/statements','/finance/statements/create',"/finance/statements/$statement","/finance/statements/$statement/edit",'/accounting/setup/analytics','/accounting/setup/analytics/create','/accounting/setup/parties','/accounting/setup/parties/create','/accounting/setup/journals','/accounting/setup/journals/create',"/contracts/$contract","/finance/ipcs/$ipc","/finance/ipcs/create?project=$project&suggest=1","/finance/custodies/$custody",'/accounting/reports/analytic-ledger','/accounting/reports/partner-statement',"/accounting/reports/analytic-ledger?analytic_account_id=$analytic","/accounting/reports/partner-statement?partner=party:$party",'/accounting/reports/journal-summary','/accounting/reports/profit-loss','/accounting/reports/balance-sheet'];
foreach($paths as $path){[$code,$body]=request($path,$sid);check($code===200 && !str_contains($body,'Something went wrong'),'Finance page '.$path);}
foreach(['customer_advances','treasury_statements'] as $list)foreach(['csv','xlsx','pdf'] as $format){[$code,$body]=request("/lists/$list/export?format=$format",$sid);check($code===200 && strlen($body)>100,"Scoped $list $format export");}
foreach(["/finance/customer-advances/$advance/pdf","/finance/statements/$statement/pdf","/finance/ipcs/$ipc/pdf",'/accounting/reports/profit-loss?format=pdf',"/accounting/reports/analytic-ledger?analytic_account_id=$analytic&format=pdf",'/accounting/reports/journal-summary?format=pdf'] as $path){[$code,$body]=request($path,$sid);check($code===200 && str_starts_with($body,'%PDF'),'Finance PDF '.$path);if(getenv('FINANCE_PDF_PREVIEW') && $path==="/finance/ipcs/$ipc/pdf")file_put_contents(dirname(__DIR__).'/storage/exports/finance-ipc-training-preview.pdf',$body);}
foreach(["/finance/customer-advances/$advance/submit","/finance/customer-advances/$advance/apply","/finance/statements/$statement/submit","/finance/statements/$statement/fill"] as $path){[$code]=request($path,$sid,'POST');check($code===403,'CSRF blocks '.$path);}
foreach(['/finance/customer-advances','/finance/statements','/accounting/setup/analytics'] as $path){[$code]=request($path,'anonymous-finance-pages');check(in_array($code,[302,401,403],true),'Anonymous access denied '.$path);}
$role=DB::insert('roles',['name'=>'Fictional restricted finance reader','slug'=>'finance-pages-'.bin2hex(random_bytes(5))]);$reader=null;
try {
 foreach(['finance.client_advances.view','finance.statements.view','finance.client_advances.export','finance.statements.export','projects.view'] as $key)DB::run("INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,'all' FROM permissions WHERE `key`=?",[$role,$key]);
 $reader=DB::insert('users',['name'=>'Fictional restricted finance reader','username'=>'finance-pages-'.bin2hex(random_bytes(5)),'password_hash'=>password_hash(bin2hex(random_bytes(10)),PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);
 $_SESSION=['user_id'=>$reader];$auth=new ReflectionClass(\App\Core\Auth::class);$auth->getProperty('user')->setValue(null,null);$auth->getProperty('loaded')->setValue(null,false);\App\Core\Permission::reset();
 check(\App\Modules\ClientAdvances\AdvanceRepository::find($advance)===null && \App\Modules\TreasuryStatements\StatementRepository::find($statement)===null,'View grants alone cannot expose advance or statement balances');
 foreach(['customer_advances','treasury_statements'] as $list){$data=\App\Core\ListQuery::run(\App\Core\ListQuery::definition($list),[],false);check($data['rows']===[],"Balance restrictions apply to $list exports");}
 $masked=\App\Core\Audit::visibleData('customer_advance',['amount'=>'20000']);check($masked['amount']==='Restricted','Customer advance audit conceals balances without independent grants');
} finally {
 if($reader)DB::run('DELETE FROM users WHERE id=?',[$reader]);DB::run('DELETE FROM role_permissions WHERE role_id=?',[$role]);DB::run('DELETE FROM roles WHERE id=?',[$role]);
}
echo "All finance page checks passed.\n";
