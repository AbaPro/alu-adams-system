<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/accounting.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{Approval, Auth, DB, HttpException, Permission, Router, Settings};
use App\Modules\Accounting\{GlAccountRepository as G, JournalRepository as J, ReportRepository as R, AutoPostingRepository as P, AccountingImport as I};
function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } echo "ok   $message\n"; }
function rejects(callable $fn, int $status, string $message): void { try { $fn(); } catch (HttpException $e) { check($e->status === $status, $message . " ($e->status: {$e->getMessage()})"); return; } throw new RuntimeException('Expected rejection: ' . $message); }
Router::load();
$act=function(int $u){$_SESSION=['user_id'=>$u];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$stamp=bin2hex(random_bytes(5));$reason='Fictional accounting fixture checked against papers';$accounts=$entries=$users=$roles=[];$admin=0;$savedLock=Settings::hasValue('gl.lock_date')?setting('gl.lock_date'):null;
try{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$act($admin);
 $role=DB::insert('roles',['name'=>'Accounting fixture approver','slug'=>'gl-approver-'.$stamp]);$roles[]=$role;
 foreach(['gl.journals.view','gl.journals.approve','gl.reports.view'] as $key)DB::run('INSERT INTO role_permissions(role_id,permission_id,scope) SELECT ?,id,? FROM permissions WHERE `key`=?',[$role,'all',$key]);
 $approver=DB::insert('users',['name'=>'Accounting fixture approver','username'=>'gl-approver-'.$stamp,'password_hash'=>password_hash($stamp,PASSWORD_DEFAULT),'role_id'=>$role,'is_active'=>1,'ip_exempt'=>1]);$users[]=$approver;

 // Chart of accounts
 $mk=fn(string $code,string $subtype,array $extra=[])=>G::save(array_replace(['code'=>$code,'name'=>'Fixture '.$code,'subtype'=>$subtype,'parent_id'=>'','finance_account_id'=>'','allow_manual'=>1,'is_active'=>1,'odoo_code'=>'','notes'=>''],$extra));
 $cash=$mk("T$stamp-1",'bank_cash');$exp=$mk("T$stamp-5",'expenses');$inc=$mk("T$stamp-4",'income');$cap=$mk("T$stamp-3",'equity');$accounts=[$cash,$exp,$inc,$cap];
 check(G::find($cash)['type']==='asset' && G::find($exp)['type']==='expense','Subtype sets the main type');
 rejects(fn()=>$mk("T$stamp-1",'expenses'),422,'Account codes are unique');
 rejects(fn()=>$mk("T$stamp-x",'expenses',['parent_id'=>$cash]),422,'Parent must share the main type');
 check(G::subtypeFrom('Bank and Cash')==='bank_cash' && G::subtypeFrom('Current Year Earnings')==='equity' && G::subtypeFrom('cost_of_revenue')==='cost_of_revenue','Odoo type labels map to subtypes');

 // Manual entry: balance, approval, posting
 $line=fn(int $a,string $d,string $c,array $x=[])=>['gl_account_id'=>$a,'debit'=>$d,'credit'=>$c]+$x;
 $head=['journal'=>'general','date'=>date('Y-m-d'),'reference'=>'FX-'.$stamp,'description'=>'Fixture capital and expense'];
 rejects(fn()=>J::save($head,[$line($cash,'100','0'),$line($cap,'0','90')]),422,'Unbalanced entry rejected');
 rejects(fn()=>J::save($head,[$line($cash,'100','0')]),422,'Single-line entry rejected');
 rejects(fn()=>J::save($head,[$line($cash,'100','100'),$line($cap,'0','0')]),422,'A line holds a debit or a credit, not both');
 $e1=J::save($head,[$line($cash,'1000.50','0'),$line($cap,'0','1000.50'),['gl_account_id'=>'','debit'=>'','credit'=>'']]);$entries[]=$e1;
 check(J::find($e1)['total']==='1000.50' && count(J::lines($e1))===2,'Blank rows are dropped and total stored');
 $ap=J::submit($e1);check(J::find($e1)['status']==='pending','Submission waits for approval');
 rejects(fn()=>J::save($head,[$line($cash,'1','0'),$line($cap,'0','1')],$e1),409,'Pending entries are locked');
 rejects(fn()=>Approval::decide($ap,'approve'),403,'Requester cannot approve their own entry');
 $act($approver);Approval::decide($ap,'approve');$act($admin);check(J::find($e1)['status']==='posted','Second-person approval posts the entry');
 rejects(fn()=>J::delete($e1,$reason),409,'Posted entries cannot be deleted');

 // Reversal
 $r1=J::reverse($e1,date('Y-m-d'),$reason);$entries[]=$r1;$rl=J::lines($r1);check($rl[0]['credit']==='1000.50' && $rl[1]['debit']==='1000.50','Reversal swaps debit and credit');
 rejects(fn()=>J::reverse($e1,date('Y-m-d'),$reason),409,'Only one live reversal per entry');
 $ra=J::submit($r1);$act($approver);Approval::decide($ra,'approve');$act($admin);check((int)J::find($e1)['reversed_by_id']===$r1,'Approved reversal links the original');

 // Lock date
 Settings::set('gl.lock_date',date('Y-m-d'),$reason);
 $e2=J::save($head,[$line($exp,'250','0',['description'=>'Fixture rent']),$line($cash,'0','250')]);$entries[]=$e2;
 rejects(fn()=>J::submit($e2),409,'Entries on or before the lock date cannot be submitted');
 $e2=J::save(array_replace($head,['date'=>date('Y-m-d',strtotime('+1 day'))]),[$line($exp,'250','0'),$line($cash,'0','250')],$e2);$a2=J::submit($e2);
 Settings::set('gl.lock_date',date('Y-m-d',strtotime('+1 day')),$reason);$act($approver);rejects(fn()=>Approval::decide($a2,'approve'),409,'Lock date is checked again at approval');$act($admin);
 Settings::set('gl.lock_date','',$reason);$act($approver);Approval::decide($a2,'approve');$act($admin);

 // Income so the statements have a result
 $e3=J::save(array_replace($head,['description'=>'Fixture income']),[$line($cash,'400','0'),$line($inc,'0','400')]);$entries[]=$e3;$a3=J::submit($e3);$act($approver);Approval::decide($a3,'approve');$act($admin);

 // Reports
 $from=date('Y-m-d');$to=date('Y-m-d',strtotime('+1 day'));
 $tb=R::report('trial-balance',['from'=>$from,'to'=>$to]);$tot=end($tb['rows']);check($tot['_style']==='total' && bccomp($tot['debit'],$tot['credit'],2)===0 && bccomp($tot['closing'],'0',2)===0,'Trial balance debits equal credits and closing sums to zero');
 $mine=array_values(array_filter($tb['rows'],fn($r)=>($r['_account']??0)===$cash));check($mine && $mine[0]['closing']==='150.00','Trial balance closing for the fixture cash account is exact');
 $pl=R::report('profit-loss',['from'=>$from,'to'=>$to]);$net=end($pl['rows']);check($net['name']===t('Net profit (loss)'),'Profit and loss ends with the net result');
 check(R::netResult($from,$to)===$net['amount'],'Net result helper matches the statement');
 $bs=R::report('balance-sheet',['to'=>$to]);check($bs['balanced'],'Balance sheet balances');
 $st=R::report('account',['account_id'=>$cash,'from'=>$from,'to'=>$to]);check(end($st['rows'])['balance']==='150.00','Account statement running balance is exact');
 rejects(fn()=>R::report('trial-balance',['from'=>$to,'to'=>$from]),422,'Inverted date range rejected');
 rejects(fn()=>R::report('account',[]),422,'Account statement needs an account');

 // Automatic posting boundary is idempotent and refuses unbalanced input
 $auto=DB::transaction(fn()=>J::postAuto(['journal'=>'general','date'=>$from,'description'=>'Fixture automatic','source_type'=>'fixture_'.$stamp,'source_id'=>1],[$line($exp,'10','0'),$line($cash,'0','10'),$line($cap,'0','0')]));$entries[]=$auto;
 $again=DB::transaction(fn()=>J::postAuto(['journal'=>'general','date'=>$from,'description'=>'Fixture automatic','source_type'=>'fixture_'.$stamp,'source_id'=>1],[$line($exp,'10','0'),$line($cash,'0','10')]));
 check($again===$auto && J::find($auto)['origin']==='auto' && count(J::lines($auto))===2,'Automatic replay returns the same entry and drops zero lines');
 rejects(fn()=>DB::transaction(fn()=>J::postAuto(['journal'=>'general','date'=>$from,'description'=>'x','source_type'=>'fixture_'.$stamp,'source_id'=>2],[$line($exp,'10','0'),$line($cash,'0','9')])),422,'Unbalanced automatic entries are refused');
 rejects(fn()=>J::reverse($auto,$from,$reason),409,'Automatic entries are corrected at their source, not reversed here');
 $s=P::sync(50);check(isset($s['posted']) || isset($s['disabled']),'Sync runs without fatal errors');

 // Opening import into a draft
 $draft=J::save(array_replace($head,['journal'=>'opening','description'=>'Fixture Odoo opening']),[$line($cash,'1','0'),$line($cap,'0','1')]);$entries[]=$draft;$num=J::find($draft)['number'];$ctx=[];
 check(I::validateLine(['entry'=>$num,'account'=>"T$stamp-5",'debit'=>'5','credit'=>''],$ctx)===[],'Import line validates against a manual draft');
 check(I::validateLine(['entry'=>$num,'account'=>'NOPE-'.$stamp,'debit'=>'5'],$ctx)!==[],'Unknown import account rejected');
 DB::transaction(function()use($num,&$ctx,$stamp){I::saveLine(['entry'=>$num,'account'=>"T$stamp-5",'debit'=>'5','credit'=>''],$ctx);I::saveLine(['entry'=>$num,'account'=>"T$stamp-3",'debit'=>'','credit'=>'5'],$ctx);});
 check(count(J::lines($draft))===2 && J::find($draft)['total']==='5.00','Imported lines replace the draft lines');
 rejects(fn()=>G::delete($cash,$reason),409,'Accounts with lines cannot be deleted');
 echo "\nAll accounting checks passed.\n";
}finally{
 if(DB::pdo()->inTransaction())DB::pdo()->rollBack();if($admin)$act($admin);
 if($savedLock!==null)Settings::set('gl.lock_date',$savedLock,$reason);else DB::run("DELETE FROM settings WHERE `key`='gl.lock_date'");
 foreach(array_reverse($entries) as $id){DB::run('UPDATE journal_entries SET reversed_by_id=NULL,reversal_of_id=NULL WHERE id=? OR reversal_of_id=? OR reversed_by_id=?',[$id,$id,$id]);}
 foreach($entries as $id){$aps=array_column(DB::all("SELECT id FROM approvals WHERE entity_type='journal_entry' AND entity_id=?",[$id]),'id');DB::run('UPDATE journal_entries SET approval_id=NULL WHERE id=?',[$id]);foreach($aps as $a){DB::run('DELETE FROM approval_steps WHERE approval_id=?',[$a]);DB::run('DELETE FROM notifications WHERE url LIKE ?',['%/approvals/'.$a]);DB::run('DELETE FROM approvals WHERE id=?',[$a]);}DB::run('DELETE FROM journal_lines WHERE entry_id=?',[$id]);DB::run('DELETE FROM journal_entries WHERE id=?',[$id]);}
 foreach($accounts as $id)DB::run('DELETE FROM gl_accounts WHERE id=?',[$id]);
 foreach($users as $u){DB::run('DELETE FROM notifications WHERE user_id=?',[$u]);DB::run('DELETE FROM users WHERE id=?',[$u]);}foreach($roles as $r){DB::run('DELETE FROM role_permissions WHERE role_id=?',[$r]);DB::run('DELETE FROM roles WHERE id=?',[$r]);}
 ob_end_flush();
}
