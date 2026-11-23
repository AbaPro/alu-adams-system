<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{Audit,Auth,DB,HttpException,Permission,Router};
use App\Modules\Accounting\{FinanceSetupRepository as S,GlAccountRepository as G,JournalRepository as J,ReportRepository as R};
function check(bool $v,string $m):void {if(!$v)throw new RuntimeException($m);echo "ok   $m\n";}
function rejects(callable $f,int $status,string $m):void {try{$f();}catch(HttpException $e){check($e->status===$status,$m);return;}throw new RuntimeException('Expected rejection: '.$m);}
Router::load();$_SESSION=['user_id'=>(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1')];Permission::reset();
$stamp=bin2hex(random_bytes(5));DB::pdo()->beginTransaction();
try {
 $party=S::save('parties',['code'=>'P'.$stamp,'name'=>'Fictional finance party','is_active'=>1]);
 $an=S::save('analytics',['code'=>'A'.$stamp,'name'=>'Fictional operating centre','kind'=>'cost_centre','cost_group'=>'operating','is_active'=>1]);
 $expense=G::save(['code'=>'E'.$stamp,'name'=>'Fictional manufacturing expense','subtype'=>'cost_of_revenue','allow_manual'=>1,'is_active'=>1,'analytic_policy'=>'required','partner_policy'=>'required','report_group'=>'manufacturing_overhead']);
 $cash=G::save(['code'=>'C'.$stamp,'name'=>'Fictional cash','subtype'=>'bank_cash','allow_manual'=>1,'is_active'=>1]);
 rejects(fn()=>J::normalizeLine(['gl_account_id'=>$expense,'debit'=>'10.00'],true),422,'Account partner policy rejects missing partner');
 rejects(fn()=>J::normalizeLine(['gl_account_id'=>$expense,'debit'=>'10.00','partner'=>'party:'.$party],true),422,'Account allocation policy rejects missing analytic');
 $line=J::normalizeLine(['gl_account_id'=>$expense,'debit'=>'10.00','partner'=>'party:'.$party,'analytic_account_id'=>$an],true);check($line['analytic_account_id']===$an && $line['partner_type']==='party','Independent analytic and no-login finance party can be used');
 $e=DB::insert('journal_entries',['number'=>'FX-'.$stamp,'journal'=>'petty_cash','origin'=>'manual','date'=>date('Y-m-d'),'description'=>'Fictional dimension report','currency'=>'EGP','total'=>'10.00','status'=>'posted']);
 DB::insert('journal_lines',$line+['entry_id'=>$e,'line_no'=>1]);DB::insert('journal_lines',['entry_id'=>$e,'line_no'=>2,'gl_account_id'=>$cash,'credit'=>'10.00']);
 $p=['from'=>date('Y-m-d'),'to'=>date('Y-m-d'),'analytic_account_id'=>$an];$r=R::report('analytic-ledger',$p);check(end($r['rows'])['balance']==='-10.00','Analytic report uses credit-minus-debit running balance');
 $r=R::report('partner-statement',['from'=>date('Y-m-d'),'to'=>date('Y-m-d'),'partner'=>'party:'.$party]);check(end($r['rows'])['balance']==='10.00','Individual partner statement uses debit-minus-credit balance');check($r['rows'][1]['journal']==='Petty cash','Statement retains journal and allocation columns');
 $group=R::report('analytic-ledger',$p+['cost_group'=>'management']);check(count($group['rows'])===2 && end($group['rows'])['balance']==='0.00','Management filter excludes operating movements');
 $st=R::report('account',['account_id'=>$expense]+$p);check(end($st['rows'])['balance']==='10.00','Account statement filters analytic allocation without losing running balance');
 rejects(fn()=>S::save('analytics',['code'=>'OTHER'.$stamp,'name'=>'Renamed','kind'=>'cost_centre','cost_group'=>'operating','is_active'=>1],$an,'Attempt identity change with posted accounting history'),409,'Used analytic identity cannot be rewritten');
 S::save('analytics',['code'=>'A'.$stamp,'name'=>'Fictional operating centre','kind'=>'cost_centre','cost_group'=>'operating','is_active'=>0],$an,'Disable centre for future accounting transactions');
 rejects(fn()=>J::normalizeLine(['gl_account_id'=>$expense,'debit'=>'10.00','partner'=>'party:'.$party,'analytic_account_id'=>$an],true),422,'Inactive analytic cannot be used for new journal lines');
 $interest=G::save(['code'=>'I'.$stamp,'name'=>'Fictional credit interest','subtype'=>'other_income','report_group'=>'finance_income','allow_manual'=>1,'is_active'=>1]);
 $ie=DB::insert('journal_entries',['number'=>'FI-'.$stamp,'journal'=>'bank','origin'=>'manual','date'=>date('Y-m-d'),'description'=>'Fictional bank interest','currency'=>'EGP','total'=>'7.00','status'=>'posted']);DB::insert('journal_lines',['entry_id'=>$ie,'line_no'=>1,'gl_account_id'=>$interest,'credit'=>'7.00']);DB::insert('journal_lines',['entry_id'=>$ie,'line_no'=>2,'gl_account_id'=>$cash,'debit'=>'7.00']);
 $pl=R::report('profit-loss',['from'=>date('Y-m-d'),'to'=>date('Y-m-d')]);check(count(array_filter($pl['rows'],fn($r)=>($r['name']??'')==='Total Finance income / credit interest' && ($r['amount']??'')==='7.00'))===1,'Credit interest appears below operating result in finance income');check(count(array_filter($pl['rows'],fn($r)=>($r['name']??'')==='EBITDA'))===1,'P&L supplies EBITDA hierarchy');
 check(count(array_filter($pl['rows'],fn($r)=>($r['_account']??null)===$expense))===1,'Expense is reported exactly once in its chosen group');
 $bs=R::report('balance-sheet',['to'=>date('Y-m-d')]);check($bs['balanced'],'Detailed balance-sheet grouping preserves the accounting equation');
 $diff=Audit::diff(['lines'=>[['debit'=>'1.00']]],['lines'=>[['debit'=>'2.00']]]);check($diff[0]['lines'][0]['debit']==='1.00' && $diff[1]['lines'][0]['debit']==='2.00','Nested journal changes retain old and new audit values');
 $journal=S::save('journals',['code'=>'custom_'.$stamp,'name'=>'Fictional specialist journal','allow_manual'=>1,'is_active'=>1]);check(isset(J::journals(true)['custom_'.$stamp]),'Finance can configure a named manual journal');
 echo "All finance dimension checks passed.\n";
} finally {DB::pdo()->rollBack();}
