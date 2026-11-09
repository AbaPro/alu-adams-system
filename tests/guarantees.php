<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/guarantees.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{Approval, Auth, DB, HttpException, Permission, Router};
use App\Modules\Finance\{AccountRepository as A, BankRepository as B, AdjustmentRepository as Adj};
use App\Modules\Guarantees\GuaranteeRepository as G;
function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } echo "ok   $message\n"; }
function rejects(callable $fn, int $status, string $message): void { try { $fn(); } catch (HttpException $e) { check($e->status === $status, $message . " ($e->status: {$e->getMessage()})"); return; } throw new RuntimeException('Expected rejection: ' . $message); }
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$stamp=bin2hex(random_bytes(5));$reason='Fictional guarantee fixture checked against bank papers';$users=$roles=[];$bank=$account=$admin=0;$lgs=[];
$paper=function(string $entity,int $id)use($stamp){DB::insert('attachments',['entity_type'=>$entity,'entity_id'=>$id,'disk'=>'local','path'=>'lg-fixture-'.$stamp.'-'.$id.'.pdf','original_name'=>'Fictional bank letter.pdf','mime'=>'application/pdf','size'=>100,'sha256'=>str_repeat('c',64),'uploaded_by'=>Auth::id()]);};
try{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$act($admin);
 $role=DB::insert('roles',['name'=>'Guarantee fixture approver','slug'=>'lg-approver-'.$stamp]);$roles[]=$role;
 foreach(['finance.guarantees.view','finance.guarantees.approve','finance.accounts.view','finance.view_balances','finance.adjustments.view','finance.adjustments.approve'] as $key)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,'all',$key]);
 $approver=DB::insert('users',['name'=>'Guarantee fixture approver','username'=>'lg-approver-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$approver;
 $bank=B::save(['name'=>'Fictional LG bank '.$stamp,'branch'=>'Training','swift'=>'DEMOEGXX','is_active'=>1]);
 $account=A::save(['code'=>'LG-'.$stamp,'kind'=>'bank','name'=>'Fictional LG account','bank_id'=>$bank,'account_no'=>'LG-'.$stamp,'iban'=>'','location'=>'','custodian_user_id'=>$admin,'currency'=>'EGP','min_balance'=>'0','is_active'=>1,'notes'=>'']);
 $o=Adj::save(['account_id'=>$account,'kind'=>'opening','date'=>date('Y-m-d'),'direction'=>'credit','amount'=>'50000','reason'=>$reason]);$paper('account_adjustment',$o);$ap=Adj::submit($o);$act($approver);Approval::decide($ap,'approve');$act($admin);
 $in=['type'=>'performance','bank_id'=>$bank,'account_id'=>$account,'beneficiary'=>'Fictional client authority','client_id'=>'','project_id'=>'','contract_id'=>'','bank_reference'=>'BL-1','amount'=>'100000','margin_pct'=>'10','commission'=>'250','requested_at'=>date('Y-m-d'),'issue_date'=>'','expiry_date'=>date('Y-m-d',strtotime('+60 days')),'purpose'=>'Fictional performance guarantee for training'];
 rejects(fn()=>G::save(array_replace($in,['margin_pct'=>'101'])),422,'Margin above 100% rejected');
 rejects(fn()=>G::save(array_replace($in,['expiry_date'=>date('Y-m-d')])),422,'Expiry must follow the request date');
 $id=G::save($in);$lgs[]=$id;check(G::find($id)['margin_amount']==='10000.00','Margin is amount × margin %');
 rejects(fn()=>G::submit($id),422,'Bank letter required before approval');$paper('letter_of_guarantee',$id);
 $a=G::submit($id);rejects(fn()=>Approval::decide($a,'approve'),403,'Requester cannot approve');
 $act($approver);Approval::decide($a,'approve');$act($admin);
 check(G::find($id)['status']==='active' && A::find($account)['balance']==='39750.00','Approval debits margin and commission from the bank account');
 rejects(fn()=>G::save($in,$id,$reason),409,'Active guarantees change only by approved amendment');
 $c=G::requestChange($id,['kind'=>'amend','date'=>date('Y-m-d'),'new_amount'=>'80000','new_expiry'=>date('Y-m-d',strtotime('+120 days')),'new_margin_pct'=>'','commission'=>'0','bank_reference'=>'','reason'=>$reason]);
 rejects(fn()=>G::requestChange($id,['kind'=>'release','date'=>date('Y-m-d'),'reason'=>$reason]),409,'Only one pending change per guarantee');
 $act($approver);Approval::decide($c,'approve');$act($admin);$g=G::find($id);
 check($g['amount']==='80000.00' && $g['margin_amount']==='8000.00' && A::find($account)['balance']==='41750.00','Amendment returns the margin difference');
 $r=G::requestChange($id,['kind'=>'release','date'=>date('Y-m-d'),'reason'=>$reason]);$act($approver);Approval::decide($r,'approve');$act($admin);
 check(G::find($id)['status']==='released' && A::find($account)['balance']==='49750.00','Release returns the whole margin; commission stays spent');
 check(count(G::changes($id))===2,'Change history keeps every change');
 $id2=G::save(array_replace($in,['expiry_date'=>date('Y-m-d',strtotime('+7 days'))]));$lgs[]=$id2;$paper('letter_of_guarantee',$id2);$a2=G::submit($id2);$act($approver);Approval::decide($a2,'approve');$act($admin);
 check((bool)array_filter(G::alarmItems(),fn($x)=>$x['entity_id']===$id2),'Expiry reminder on a configured day');
 echo "\nAll guarantee checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);
 foreach($lgs as $id){foreach(DB::all('SELECT id,approval_id FROM guarantee_changes WHERE guarantee_id=?',[$id]) as $x){DB::run('UPDATE guarantee_changes SET approval_id=NULL WHERE id=?',[$x['id']]);if($x['approval_id']){DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$x['approval_id']]);DB::run('DELETE FROM approvals WHERE id=?',[$x['approval_id']]);}}DB::run('DELETE FROM guarantee_changes WHERE guarantee_id=?',[$id]);$ap=DB::value('SELECT approval_id FROM letters_of_guarantee WHERE id=?',[$id]);DB::run('UPDATE letters_of_guarantee SET approval_id=NULL WHERE id=?',[$id]);if($ap){DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$ap]);DB::run('DELETE FROM approvals WHERE id=?',[$ap]);}DB::run("DELETE FROM attachments WHERE entity_type='letter_of_guarantee' AND entity_id=?",[$id]);DB::run("DELETE FROM alarms WHERE entity_type='letter_of_guarantee' AND entity_id=?",[$id]);DB::run('DELETE FROM letters_of_guarantee WHERE id=?',[$id]);}
 if($account){foreach(DB::all('SELECT id FROM ledger_entries WHERE account_id=?',[$account]) as $l){foreach(DB::all("SELECT id FROM journal_entries WHERE source_type='ledger_entry' AND source_id=?",[$l['id']]) as $j){DB::run('DELETE FROM journal_lines WHERE entry_id=?',[$j['id']]);DB::run('DELETE FROM journal_entries WHERE id=?',[$j['id']]);}}DB::run('DELETE FROM ledger_entries WHERE account_id=?',[$account]);foreach(DB::all('SELECT id,approval_id FROM account_adjustments WHERE account_id=?',[$account]) as $x){DB::run("DELETE FROM attachments WHERE entity_type='account_adjustment' AND entity_id=?",[$x['id']]);DB::run('DELETE FROM account_adjustments WHERE id=?',[$x['id']]);if($x['approval_id']){DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$x['approval_id']]);DB::run('DELETE FROM approvals WHERE id=?',[$x['approval_id']]);}}DB::run('DELETE FROM finance_accounts WHERE id=?',[$account]);}
 if($bank)DB::run('DELETE FROM banks WHERE id=?',[$bank]);
 foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}
 ob_end_flush();
}
