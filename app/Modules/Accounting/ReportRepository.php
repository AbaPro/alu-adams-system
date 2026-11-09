<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{DB,HttpException};
use App\Modules\Accounting\GlAccountRepository as G;
/**
 * Financial statements from posted journal lines only. Every report returns
 * ['columns'=>[key=>label], 'rows'=>[[...values, '_style'=>heading|total|null]]] so the screen and the
 * CSV/XLSX/PDF exports always show the same figures.
 */
final class ReportRepository
{
 public const REPORTS=['trial-balance'=>['Trial balance','Opening balance, period debits and credits, and closing balance for every account.'],'profit-loss'=>['Profit and loss','Income and expenses for a period; filter by project or department to see project profitability or cost-centre spending.'],'balance-sheet'=>['Balance sheet','Assets, liabilities and equity at a date, including this year\'s unclosed result.'],'partner-ledger'=>['Partner ledger','Balances of vendors, clients and employees on lines that name a partner.'],'account'=>['Account statement','All posted lines of one account with a running balance.']];
 private const PL_TYPES=['income','expense'];

 public static function date(?string $v,string $default): string {$v=trim((string)$v);if($v==='')return $default;$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d || $d->format('Y-m-d')!==$v)throw new HttpException(422,'Use valid dates in YYYY-MM-DD format.');return $v;}
 public static function fiscalStart(string $date): string {$md=(string)setting('gl.fiscal_year_start','01-01');if(!preg_match('/^(\d{2})-(\d{2})$/',$md))$md='01-01';$y=(int)substr($date,0,4);$start="$y-$md";return $start>$date?($y-1).'-'.$md:$start;}
 public static function params(array $in,string $kind): array {
  $to=self::date($in['to']??null,date('Y-m-d'));$from=self::date($in['from']??null,self::fiscalStart($to));if($from>$to)throw new HttpException(422,'The start date must precede the end date.');
  $p=['from'=>$from,'to'=>$to,'project_id'=>(int)($in['project_id']??0)?:null,'department_id'=>(int)($in['department_id']??0)?:null,'partner_type'=>isset(JournalRepository::PARTNERS[$in['partner_type']??''])?$in['partner_type']:null,'account_id'=>(int)($in['account_id']??0)?:null];
  if($kind==='account' && !$p['account_id'])throw new HttpException(422,'Choose an account.');return $p;
 }
 /** [sql, params] limiting posted lines to optional project/department filters. */
 private static function filters(array $p,string $alias='l'): array {$q='';$v=[];if($p['project_id']){$q.=" AND $alias.project_id=?";$v[]=$p['project_id'];}if($p['department_id']){$q.=" AND $alias.department_id=?";$v[]=$p['department_id'];}return [$q,$v];}
 private static function sums(?string $from,?string $to,array $p,string $group='l.gl_account_id'): array {
  [$fq,$fv]=self::filters($p);$q='';$v=[];if($from!==null){$q.=' AND j.date>=?';$v[]=$from;}if($to!==null){$q.=' AND j.date<=?';$v[]=$to;}
  $out=[];foreach(DB::all("SELECT $group AS k,SUM(l.debit) AS debit,SUM(l.credit) AS credit FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id WHERE j.status='posted' AND j.deleted_at IS NULL$q$fq GROUP BY $group",[...$v,...$fv]) as $r)$out[$r['k']]=[bcadd((string)$r['debit'],'0',2),bcadd((string)$r['credit'],'0',2)];return $out;
 }
 private static function accounts(): array {return DB::all('SELECT id,code,name,type,subtype FROM gl_accounts WHERE deleted_at IS NULL ORDER BY code');}
 private static function net(array $s): string {return bcsub($s[0],$s[1],2);}
 private static function dayBefore(string $d): string {return date('Y-m-d',strtotime($d.' -1 day'));}

 public static function report(string $kind,array $in): array {
  if(!isset(self::REPORTS[$kind]))throw new HttpException(404,'Report unavailable.');$p=self::params($in,$kind);
  return ['kind'=>$kind,'title'=>self::REPORTS[$kind][0],'params'=>$p]+match($kind){'trial-balance'=>self::trialBalance($p),'profit-loss'=>self::profitLoss($p),'balance-sheet'=>self::balanceSheet($p),'partner-ledger'=>self::partnerLedger($p),'account'=>self::account($p)};
 }
 private static function trialBalance(array $p): array {
  $fy=self::fiscalStart($p['from']);$before=self::dayBefore($p['from']);
  $bs=self::sums(null,$before,$p);$pl=$fy<=$before?self::sums($fy,$before,$p):[];$prior=self::sums(null,self::dayBefore($fy),$p);$period=self::sums($p['from'],$p['to'],$p);
  $rows=[];$t=['opening'=>'0.00','debit'=>'0.00','credit'=>'0.00','closing'=>'0.00'];$undistributed='0.00';
  foreach(self::accounts() as $a){$isPl=in_array($a['type'],self::PL_TYPES,true);$open=self::net(($isPl?$pl:$bs)[$a['id']]??['0.00','0.00']);if($isPl)$undistributed=bcadd($undistributed,self::net($prior[$a['id']]??['0.00','0.00']),2);[$d,$c]=$period[$a['id']]??['0.00','0.00'];if(bccomp($open,'0',2)===0 && bccomp($d,'0',2)===0 && bccomp($c,'0',2)===0)continue;$close=bcadd($open,bcsub($d,$c,2),2);$rows[]=['code'=>$a['code'],'name'=>$a['name'],'type'=>G::SUBTYPES[$a['subtype']][1]??$a['subtype'],'opening'=>$open,'debit'=>$d,'credit'=>$c,'closing'=>$close,'_account'=>(int)$a['id']];foreach(['opening'=>$open,'debit'=>$d,'credit'=>$c,'closing'=>$close] as $k=>$v)$t[$k]=bcadd($t[$k],$v,2);}
  if(bccomp($undistributed,'0',2)!==0){$rows[]=['code'=>'','name'=>t('Prior years\' undistributed result'),'type'=>t('Equity'),'opening'=>$undistributed,'debit'=>'0.00','credit'=>'0.00','closing'=>$undistributed];$t['opening']=bcadd($t['opening'],$undistributed,2);$t['closing']=bcadd($t['closing'],$undistributed,2);}
  $rows[]=['code'=>'','name'=>t('Total'),'type'=>'']+$t+['_style'=>'total'];
  return ['columns'=>['code'=>'Account code','name'=>'Account name','type'=>'Account type','opening'=>'Opening (debit − credit)','debit'=>'Period debit','credit'=>'Period credit','closing'=>'Closing (debit − credit)'],'money'=>['opening','debit','credit','closing'],'rows'=>$rows,'note'=>'Income and expense openings start at the fiscal year start; earlier results appear as prior years\' undistributed result. Totals of opening and closing are zero when the ledger is balanced.'];
 }
 /** Income/expense grouped; amounts shown with natural sign (income credit-positive, expenses debit-positive). */
 private static function plSections(array $sums): array {
  $sec=['income'=>[],'cost_of_revenue'=>[],'other_income'=>[],'expenses'=>[]];
  foreach(self::accounts() as $a){if(!in_array($a['type'],self::PL_TYPES,true))continue;$s=$sums[$a['id']]??null;if(!$s)continue;$amount=$a['type']==='income'?bcsub($s[1],$s[0],2):bcsub($s[0],$s[1],2);if(bccomp($amount,'0',2)===0)continue;$key=match($a['subtype']){'income'=>'income','other_income'=>'other_income','cost_of_revenue'=>'cost_of_revenue',default=>'expenses'};$sec[$key][]=['code'=>$a['code'],'name'=>$a['name'],'amount'=>$amount,'_account'=>(int)$a['id']];}
  return $sec;
 }
 private static function total(array $rows): string {$t='0.00';foreach($rows as $r)$t=bcadd($t,$r['amount'],2);return $t;}
 public static function netResult(?string $from,string $to,array $p=['project_id'=>null,'department_id'=>null]): string {$sec=self::plSections(self::sums($from,$to,$p));return bcsub(bcadd(self::total($sec['income']),self::total($sec['other_income']),2),bcadd(self::total($sec['cost_of_revenue']),self::total($sec['expenses']),2),2);}
 private static function profitLoss(array $p): array {
  $sec=self::plSections(self::sums($p['from'],$p['to'],$p));$rows=[];$add=function(string $title,array $items)use(&$rows):string{$rows[]=['code'=>'','name'=>t($title),'amount'=>'','_style'=>'heading'];foreach($items as $i)$rows[]=$i;$t=self::total($items);$rows[]=['code'=>'','name'=>t('Total').' '.mb_strtolower(t($title)),'amount'=>$t,'_style'=>'subtotal'];return $t;};
  $rev=$add('Revenue',$sec['income']);$cost=$add('Cost of revenue',$sec['cost_of_revenue']);$gross=bcsub($rev,$cost,2);$rows[]=['code'=>'','name'=>t('Gross profit'),'amount'=>$gross,'_style'=>'total'];
  $other=$add('Other income',$sec['other_income']);$exp=$add('Expenses',$sec['expenses']);$rows[]=['code'=>'','name'=>t('Net profit (loss)'),'amount'=>bcsub(bcadd($gross,$other,2),$exp,2),'_style'=>'total'];
  return ['columns'=>['code'=>'Account code','name'=>'Account','amount'=>'Amount'],'money'=>['amount'],'rows'=>$rows,'note'=>'Project and department filters use the cost centre recorded on each journal line.'];
 }
 private static function balanceSheet(array $p): array {
  $as=$p['to'];$fy=self::fiscalStart($as);$sums=self::sums(null,$as,$p);$rows=[];$totals=[];
  foreach(['asset'=>'Assets','liability'=>'Liabilities','equity'=>'Equity'] as $type=>$title){$rows[]=['code'=>'','name'=>t($title),'amount'=>'','_style'=>'heading'];$t='0.00';
   foreach(self::accounts() as $a){if($a['type']!==$type)continue;$s=$sums[$a['id']]??null;if(!$s)continue;$amount=$type==='asset'?bcsub($s[0],$s[1],2):bcsub($s[1],$s[0],2);if(bccomp($amount,'0',2)===0)continue;$rows[]=['code'=>$a['code'],'name'=>$a['name'],'amount'=>$amount,'_account'=>(int)$a['id']];$t=bcadd($t,$amount,2);}
   if($type==='equity'){$prior=self::netResult(null,self::dayBefore($fy),$p);$current=self::netResult($fy,$as,$p);foreach([['Prior years\' undistributed result',$prior],['Current year result',$current]] as [$label,$v])if(bccomp($v,'0',2)!==0){$rows[]=['code'=>'','name'=>t($label),'amount'=>$v];$t=bcadd($t,$v,2);}}
   $rows[]=['code'=>'','name'=>t('Total').' '.mb_strtolower(t($title)),'amount'=>$t,'_style'=>'subtotal'];$totals[$type]=$t;}
  $le=bcadd($totals['liability'],$totals['equity'],2);$rows[]=['code'=>'','name'=>t('Total liabilities and equity'),'amount'=>$le,'_style'=>'total'];
  return ['columns'=>['code'=>'Account code','name'=>'Account','amount'=>'Amount'],'money'=>['amount'],'rows'=>$rows,'balanced'=>bccomp($totals['asset'],$le,2)===0,'note'=>'Shown at the end date. The start date is not used. Total assets equal total liabilities and equity when the ledger is balanced.'];
 }
 private static function partnerLedger(array $p): array {
  [$fq,$fv]=self::filters($p);$tq=$p['partner_type']?' AND l.partner_type=?':'';$tv=$p['partner_type']?[$p['partner_type']]:[];
  $data=DB::all("SELECT l.partner_type,l.partner_id,g.code,g.name AS account,SUM(CASE WHEN j.date<? THEN l.debit-l.credit ELSE 0 END) AS opening,SUM(CASE WHEN j.date>=? THEN l.debit ELSE 0 END) AS debit,SUM(CASE WHEN j.date>=? THEN l.credit ELSE 0 END) AS credit,CASE l.partner_type WHEN 'vendor' THEN v.name WHEN 'client' THEN c.name ELSE u.name END AS partner FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id JOIN gl_accounts g ON g.id=l.gl_account_id LEFT JOIN vendors v ON l.partner_type='vendor' AND v.id=l.partner_id LEFT JOIN clients c ON l.partner_type='client' AND c.id=l.partner_id LEFT JOIN users u ON l.partner_type='employee' AND u.id=l.partner_id WHERE j.status='posted' AND j.deleted_at IS NULL AND l.partner_type IS NOT NULL AND j.date<=?$tq$fq GROUP BY l.partner_type,l.partner_id,g.code,g.name,partner ORDER BY l.partner_type,partner,g.code",[$p['from'],$p['from'],$p['from'],$p['to'],...$tv,...$fv]);
  $rows=[];foreach($data as $r){$open=bcadd((string)$r['opening'],'0',2);$d=bcadd((string)$r['debit'],'0',2);$c=bcadd((string)$r['credit'],'0',2);if(bccomp($open,'0',2)===0 && bccomp($d,'0',2)===0 && bccomp($c,'0',2)===0)continue;$rows[]=['partner_type'=>t(JournalRepository::PARTNERS[$r['partner_type']]??$r['partner_type']),'partner'=>$r['partner']??'#'.$r['partner_id'],'account'=>$r['code'].' · '.$r['account'],'opening'=>$open,'debit'=>$d,'credit'=>$c,'closing'=>bcadd($open,bcsub($d,$c,2),2)];}
  return ['columns'=>['partner_type'=>'Partner type','partner'=>'Partner','account'=>'Account','opening'=>'Opening (debit − credit)','debit'=>'Period debit','credit'=>'Period credit','closing'=>'Closing (debit − credit)'],'money'=>['opening','debit','credit','closing'],'rows'=>$rows,'note'=>'A positive closing balance on a receivable or advance account is owed to the company; a negative balance on a payable account is owed by the company.'];
 }
 private static function account(array $p): array {
  $a=G::find($p['account_id'])??throw new HttpException(404,'Account unavailable.');[$fq,$fv]=self::filters($p);
  $open=bcadd((string)DB::value("SELECT COALESCE(SUM(l.debit-l.credit),0) FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id WHERE j.status='posted' AND j.deleted_at IS NULL AND l.gl_account_id=? AND j.date<?$fq",[$a['id'],$p['from'],...$fv]),'0',2);
  $rows=[['date'=>'','number'=>'','description'=>t('Opening balance'),'partner'=>'','debit'=>'','credit'=>'','balance'=>$open,'_style'=>'subtotal']];$bal=$open;
  foreach(DB::all("SELECT j.id AS entry_id,j.date,j.number,COALESCE(l.description,j.description) AS description,l.debit,l.credit,CASE l.partner_type WHEN 'vendor' THEN v.name WHEN 'client' THEN c.name WHEN 'employee' THEN u.name END AS partner FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id LEFT JOIN vendors v ON l.partner_type='vendor' AND v.id=l.partner_id LEFT JOIN clients c ON l.partner_type='client' AND c.id=l.partner_id LEFT JOIN users u ON l.partner_type='employee' AND u.id=l.partner_id WHERE j.status='posted' AND j.deleted_at IS NULL AND l.gl_account_id=? AND j.date BETWEEN ? AND ?$fq ORDER BY j.date,j.id,l.line_no",[$a['id'],$p['from'],$p['to'],...$fv]) as $r){$bal=bcadd($bal,bcsub($r['debit'],$r['credit'],2),2);$rows[]=['date'=>$r['date'],'number'=>$r['number'],'description'=>$r['description'],'partner'=>$r['partner']??'','debit'=>$r['debit'],'credit'=>$r['credit'],'balance'=>$bal,'_entry'=>(int)$r['entry_id']];}
  $rows[]=['date'=>'','number'=>'','description'=>t('Closing balance'),'partner'=>'','debit'=>'','credit'=>'','balance'=>$bal,'_style'=>'total'];
  return ['subtitle'=>$a['code'].' · '.$a['name'],'columns'=>['date'=>'Date','number'=>'Entry','description'=>'Description','partner'=>'Partner','debit'=>'Debit','credit'=>'Credit','balance'=>'Balance (debit − credit)'],'money'=>['debit','credit','balance'],'rows'=>$rows];
 }
 /** Accounting home figures: draft/pending counts and open exceptions. */
 public static function summary(): array {return ['draft'=>(int)DB::value("SELECT COUNT(*) FROM journal_entries WHERE status='draft' AND deleted_at IS NULL"),'pending'=>(int)DB::value("SELECT COUNT(*) FROM journal_entries WHERE status='pending' AND deleted_at IS NULL"),'exceptions'=>(int)DB::value('SELECT COUNT(*) FROM gl_exceptions WHERE resolved_at IS NULL'),'last_auto'=>DB::value("SELECT MAX(posted_at) FROM journal_entries WHERE origin='auto'")];}
}
