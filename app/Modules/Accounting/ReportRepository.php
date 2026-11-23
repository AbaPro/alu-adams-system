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
 public const REPORTS=['journal-summary'=>['Journal summary','Entry counts and debit turnover grouped by journal and workflow status. Turnover is not a cash balance.'],'trial-balance'=>['Trial balance','Opening balance, period debits and credits, and closing balance for every account.'],'profit-loss'=>['Profit and loss','Income and expenses for a period; filter by project or department to see project profitability or cost-centre spending.'],'balance-sheet'=>['Balance sheet','Assets, liabilities and equity at a date, including this year\'s unclosed result.'],'partner-ledger'=>['Partner ledger','Balances of vendors, clients and employees on lines that name a partner.'],'analytic-ledger'=>['Analytic statement','Transactions and running balance for one analytic account.'],'partner-statement'=>['Partner statement','Detailed transactions and running balance for one party.'],'account'=>['Account statement','All posted lines of one account with a running balance.']];
 private const PL_TYPES=['income','expense'];

 public static function date(?string $v,string $default): string {$v=trim((string)$v);if($v==='')return $default;$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v);if(!$d || $d->format('Y-m-d')!==$v)throw new HttpException(422,'Use valid dates in YYYY-MM-DD format.');return $v;}
 public static function fiscalStart(string $date): string {$md=(string)setting('gl.fiscal_year_start','01-01');if(!preg_match('/^(\d{2})-(\d{2})$/',$md))$md='01-01';$y=(int)substr($date,0,4);$start="$y-$md";return $start>$date?($y-1).'-'.$md:$start;}
 public static function params(array $in,string $kind): array {
  $to=self::date($in['to']??null,date('Y-m-d'));$from=self::date($in['from']??null,self::fiscalStart($to));if($from>$to)throw new HttpException(422,'The start date must precede the end date.');
  $p=['from'=>$from,'to'=>$to,'project_id'=>(int)($in['project_id']??0)?:null,'department_id'=>(int)($in['department_id']??0)?:null,'partner_type'=>isset(JournalRepository::PARTNERS[$in['partner_type']??''])?$in['partner_type']:null,'account_id'=>(int)($in['account_id']??0)?:null];
  $p['cost_group']=in_array($in['cost_group']??'',['operating','management'],true)?$in['cost_group']:null;$p['analytic_account_id']=(int)($in['analytic_account_id']??0)?:null;$p['partner']=trim((string)($in['partner']??''));if($kind==='analytic-ledger' && !$p['analytic_account_id'])throw new HttpException(422,'Choose an analytic account.');if($kind==='partner-statement' && $p['partner']==='')throw new HttpException(422,'Choose a partner.');
  if($kind==='account' && !$p['account_id'])throw new HttpException(422,'Choose an account.');return $p;
 }
 /** [sql, params] limiting posted lines to optional project/department filters. */
 private static function filters(array $p,string $alias='l'): array {$q='';$v=[];if($p['project_id']){$q.=" AND $alias.project_id=?";$v[]=$p['project_id'];}if($p['department_id']){$q.=" AND $alias.department_id=?";$v[]=$p['department_id'];}if(!empty($p['analytic_account_id'])){$q.=" AND $alias.analytic_account_id=?";$v[]=$p['analytic_account_id'];}if(!empty($p['cost_group'])){$q.=" AND EXISTS(SELECT 1 FROM analytic_accounts ag WHERE ag.id=$alias.analytic_account_id AND ag.cost_group=?)";$v[]=$p['cost_group'];}return [$q,$v];}
 private static function sums(?string $from,?string $to,array $p,string $group='l.gl_account_id'): array {
  [$fq,$fv]=self::filters($p);$q='';$v=[];if($from!==null){$q.=' AND j.date>=?';$v[]=$from;}if($to!==null){$q.=' AND j.date<=?';$v[]=$to;}
  $out=[];foreach(DB::all("SELECT $group AS k,SUM(l.debit) AS debit,SUM(l.credit) AS credit FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id WHERE j.status='posted' AND j.deleted_at IS NULL$q$fq GROUP BY $group",[...$v,...$fv]) as $r)$out[$r['k']]=[bcadd((string)$r['debit'],'0',2),bcadd((string)$r['credit'],'0',2)];return $out;
 }
 private static function accounts(): array {return DB::all('SELECT id,code,name,type,subtype,report_group FROM gl_accounts WHERE deleted_at IS NULL ORDER BY code');}
 private static function net(array $s): string {return bcsub($s[0],$s[1],2);}
 private static function dayBefore(string $d): string {return date('Y-m-d',strtotime($d.' -1 day'));}

 public static function report(string $kind,array $in): array {
  if(!isset(self::REPORTS[$kind]))throw new HttpException(404,'Report unavailable.');$p=self::params($in,$kind);
  return ['kind'=>$kind,'title'=>self::REPORTS[$kind][0],'params'=>$p]+match($kind){'journal-summary'=>self::journalSummary($p),'trial-balance'=>self::trialBalance($p),'profit-loss'=>self::profitLoss($p),'balance-sheet'=>self::balanceSheet($p),'partner-ledger'=>self::partnerLedger($p),'account'=>self::statement($p,'account'),'analytic-ledger'=>self::statement($p,'analytic-ledger'),'partner-statement'=>self::statement($p,'partner-statement')};
 }
 private static function journalSummary(array $p): array {
  [$fq,$fv]=self::filters($p);$extra=$fq?' AND EXISTS(SELECT 1 FROM journal_lines l WHERE l.entry_id=j.id'.$fq.')':'';$rows=[];$names=JournalRepository::journals();
  foreach(DB::all("SELECT journal,status,COUNT(*) AS entries,SUM(total) AS amount FROM journal_entries j WHERE j.deleted_at IS NULL AND j.date BETWEEN ? AND ?$extra GROUP BY journal,status ORDER BY journal,status",[$p['from'],$p['to'],...$fv]) as $r)$rows[]=['journal'=>$names[$r['journal']]??$r['journal'],'status'=>t(JournalRepository::STATES[$r['status']]??$r['status']),'entries'=>(int)$r['entries'],'amount'=>$r['amount']];
  return ['columns'=>['journal'=>'Journal','status'=>'Status','entries'=>'Entries','amount'=>'Debit turnover'],'money'=>['amount'],'rows'=>$rows,'note'=>'Each entry is counted once. Turnover sums entry debits, not closing cash or profit. Draft and pending entries are shown separately.'];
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
  $sums=self::sums($p['from'],$p['to'],$p);$groups=['revenue'=>[],'other_income'=>[],'material_cost'=>[],'manufacturing_overhead'=>[],'administration'=>[],'depreciation'=>[],'finance'=>[],'finance_income'=>[],'tax'=>[]];
  foreach(self::accounts() as $a){if(!in_array($a['type'],self::PL_TYPES,true) || !isset($sums[$a['id']]))continue;[$d,$c]=$sums[$a['id']];$amount=$a['type']==='income'?bcsub($c,$d,2):bcsub($d,$c,2);if(bccomp($amount,'0',2)===0)continue;
   $key=$a['type']==='income'?($a['report_group']==='finance_income'?'finance_income':($a['subtype']==='other_income'?'other_income':'revenue')):($a['report_group']?:($a['subtype']==='cost_of_revenue'?'material_cost':($a['subtype']==='depreciation'?'depreciation':'administration')));if(!isset($groups[$key]))$key='administration';$groups[$key][]=['code'=>$a['code'],'name'=>$a['name'],'amount'=>$amount,'_account'=>(int)$a['id']];
  }
  $rows=[];$add=function(string $key,string $label)use(&$rows,$groups){$rows[]=['name'=>t($label),'_style'=>'heading'];foreach($groups[$key] as $r)$rows[]=$r;$v=self::total($groups[$key]);$rows[]=['name'=>t('Total').' '.t($label),'amount'=>$v,'_style'=>'subtotal'];return $v;};
  $total=function(string $label,string $v)use(&$rows){$rows[]=['name'=>t($label),'amount'=>$v,'_style'=>'total'];return $v;};
  $revenue=$add('revenue','Operating revenue');$other=$add('other_income','Other income');$material=$add('material_cost','COGS - Material');$moh=$add('manufacturing_overhead','COGS - Manufacturing overhead');$gross=$total('Gross profit',bcsub(bcadd($revenue,$other,2),bcadd($material,$moh,2),2));
  $admin=$add('administration','General and administrative expenses');$ebitda=$total('EBITDA',bcsub($gross,$admin,2));$dep=$add('depreciation','Depreciation and amortisation');$ebit=$total('EBIT',bcsub($ebitda,$dep,2));$finance=$add('finance','Finance expenses');$interest=$add('finance_income','Finance income / credit interest');$ebt=$total('EBT',bcadd(bcsub($ebit,$finance,2),$interest,2));$tax=$add('tax','Income tax');$total('Net profit (loss)',bcsub($ebt,$tax,2));
  return ['columns'=>['code'=>'Account code','name'=>'Account','amount'=>'Amount'],'money'=>['amount'],'rows'=>$rows,'note'=>'Posted journal lines only. Account statement groups determine material, manufacturing, administrative, depreciation, finance and tax subtotals.'];
 }
 private static function balanceSheet(array $p): array {
  $as=$p['to'];$fy=self::fiscalStart($as);$sums=self::sums(null,$as,$p);$groups=['fixed_assets'=>[],'construction'=>[],'other_long_term'=>[],'debtors'=>[],'inventory'=>[],'receivables'=>[],'cash'=>[],'creditors'=>[],'payables'=>[],'short_loans'=>[],'long_loans'=>[],'capital'=>[],'retained'=>[],'shareholders'=>[]];
  foreach(self::accounts() as $a){if(!in_array($a['type'],['asset','liability','equity'],true) || !isset($sums[$a['id']]))continue;[$d,$c]=$sums[$a['id']];$v=$a['type']==='asset'?bcsub($d,$c,2):bcsub($c,$d,2);if(bccomp($v,'0',2)===0)continue;
   $allowed=$a['type']==='asset'?['fixed_assets','construction','other_long_term','debtors','inventory','receivables','cash']:($a['type']==='liability'?['creditors','payables','short_loans','long_loans']:['capital','retained','shareholders']);
   $key=in_array($a['report_group'],$allowed,true)?$a['report_group']:match($a['subtype']){'fixed_assets'=>'fixed_assets','non_current_assets'=>'other_long_term','receivable'=>'receivables','bank_cash'=>'cash','payable'=>'payables','non_current_liabilities'=>'long_loans',default=>match($a['type']){'asset'=>'debtors','liability'=>'creditors',default=>'capital'}};
   $groups[$key][]=['code'=>$a['code'],'name'=>$a['name'],'amount'=>$v,'_account'=>(int)$a['id']];
  }
  foreach([["Prior years' undistributed result",self::netResult(null,self::dayBefore($fy),$p)],['Current year result',self::netResult($fy,$as,$p)]] as [$label,$v])if(bccomp($v,'0',2)!==0)$groups['retained'][]=['name'=>t($label),'amount'=>$v];
  $rows=[];$section=function(string $label)use(&$rows){$rows[]=['name'=>t($label),'_style'=>'heading'];};$total=function(string $label,string $amount)use(&$rows){$rows[]=['name'=>t($label),'amount'=>$amount,'_style'=>'total'];};
  $group=function(string $key)use(&$rows,$groups){$rows[]=['name'=>t(G::REPORT_GROUPS[$key]),'_style'=>'heading'];foreach($groups[$key] as $r)$rows[]=$r;$v=self::total($groups[$key]);$rows[]=['name'=>t('Total').' '.t(G::REPORT_GROUPS[$key]),'amount'=>$v,'_style'=>'subtotal'];return $v;};$sum=function(array $keys)use($group){$v='0.00';foreach($keys as $k)$v=bcadd($v,$group($k),2);return $v;};
  $section('Assets');$long=$sum(['fixed_assets','construction','other_long_term']);$total('Total fixed and long-term assets',$long);$current=$sum(['debtors','inventory','receivables','cash']);$total('Total current assets',$current);$assets=bcadd($long,$current,2);$total('Total assets',$assets);
  $section('Liabilities');$cl=$sum(['creditors','payables','short_loans']);$total('Total current liabilities',$cl);$ll=$sum(['long_loans']);$total('Total non-current liabilities',$ll);$liab=bcadd($cl,$ll,2);$total('Total liabilities',$liab);
  $section('Equity');$equity=$sum(['capital','retained','shareholders']);$total('Total equity',$equity);$le=bcadd($liab,$equity,2);$total('Total liabilities and equity',$le);$total('Working capital',bcsub($current,$cl,2));$total('Invested funds',bcsub($assets,$cl,2));$total('Check point (assets − liabilities − equity)',bcsub($assets,$le,2));
  return ['columns'=>['code'=>'Account code','name'=>'Account','amount'=>'Amount'],'money'=>['amount'],'rows'=>$rows,'balanced'=>bccomp($assets,$le,2)===0,'note'=>'At the end date, including undistributed and current-year results. Working capital = current assets less current liabilities; invested funds = total assets less current liabilities.'];
 }
 private static function partnerLedger(array $p): array {
  [$fq,$fv]=self::filters($p);$tq=$p['partner_type']?' AND l.partner_type=?':'';$tv=$p['partner_type']?[$p['partner_type']]:[];
  $data=DB::all("SELECT l.partner_type,l.partner_id,g.code,g.name AS account,SUM(CASE WHEN j.date<? THEN l.debit-l.credit ELSE 0 END) AS opening,SUM(CASE WHEN j.date>=? THEN l.debit ELSE 0 END) AS debit,SUM(CASE WHEN j.date>=? THEN l.credit ELSE 0 END) AS credit,CASE l.partner_type WHEN 'vendor' THEN v.name WHEN 'client' THEN c.name WHEN 'employee' THEN u.name WHEN 'party' THEN fp.name END AS partner FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id JOIN gl_accounts g ON g.id=l.gl_account_id LEFT JOIN vendors v ON l.partner_type='vendor' AND v.id=l.partner_id LEFT JOIN clients c ON l.partner_type='client' AND c.id=l.partner_id LEFT JOIN users u ON l.partner_type='employee' AND u.id=l.partner_id LEFT JOIN finance_parties fp ON l.partner_type='party' AND fp.id=l.partner_id WHERE j.status='posted' AND j.deleted_at IS NULL AND l.partner_type IS NOT NULL AND j.date<=?$tq$fq GROUP BY l.partner_type,l.partner_id,g.code,g.name,partner ORDER BY l.partner_type,partner,g.code",[$p['from'],$p['from'],$p['from'],$p['to'],...$tv,...$fv]);
  $rows=[];foreach($data as $r){$open=bcadd((string)$r['opening'],'0',2);$d=bcadd((string)$r['debit'],'0',2);$c=bcadd((string)$r['credit'],'0',2);if(bccomp($open,'0',2)===0 && bccomp($d,'0',2)===0 && bccomp($c,'0',2)===0)continue;$rows[]=['partner_type'=>t(JournalRepository::PARTNERS[$r['partner_type']]??$r['partner_type']),'partner'=>$r['partner']??'#'.$r['partner_id'],'account'=>$r['code'].' · '.$r['account'],'opening'=>$open,'debit'=>$d,'credit'=>$c,'closing'=>bcadd($open,bcsub($d,$c,2),2)];}
  return ['columns'=>['partner_type'=>'Partner type','partner'=>'Partner','account'=>'Account','opening'=>'Opening (debit − credit)','debit'=>'Period debit','credit'=>'Period credit','closing'=>'Closing (debit − credit)'],'money'=>['opening','debit','credit','closing'],'rows'=>$rows,'note'=>'A positive closing balance on a receivable or advance account is owed to the company; a negative balance on a payable account is owed by the company.'];
 }
 private static function statement(array $p,string $kind): array {
  [$fq,$fv]=self::filters($p);$title='';$sign=$kind==='analytic-ledger'?-1:1;
  if($p['account_id']){$a=G::find($p['account_id'])??throw new HttpException(404,'Account unavailable.');$fq.=' AND l.gl_account_id=?';$fv[]=$a['id'];$title=$a['code'].' · '.$a['name'];}
  if($kind==='analytic-ledger'){$a=FinanceSetupRepository::find('analytics',$p['analytic_account_id'])??throw new HttpException(404,'Analytic account unavailable.');$title=$a['code'].' · '.$a['name'];}
  if($kind==='partner-statement'){
   if(!preg_match('/^(vendor|client|employee|party):([1-9][0-9]*)$/D',$p['partner'],$m))throw new HttpException(422,'Choose a valid partner.');
   $type=$m[1];$id=(int)$m[2];$options=JournalRepository::partnerOptions();$title=$options[$p['partner']]??throw new HttpException(404,'Partner unavailable.');
   $parts=['(l.partner_type=? AND l.partner_id=?)'];$pv=[$type,$id];
   if($type==='party'){$party=FinanceSetupRepository::find('parties',$id);foreach(['client_id'=>'client','vendor_id'=>'vendor'] as $key=>$t)if($party[$key]){$parts[]='(l.partner_type=? AND l.partner_id=?)';$pv[]=$t;$pv[]=$party[$key];}if($party['employee_id']){$uid=DB::value('SELECT user_id FROM employees WHERE id=?',[$party['employee_id']]);if($uid){$parts[]="(l.partner_type='employee' AND l.partner_id=?)";$pv[]=$uid;}}}
   $fq.=' AND ('.implode(' OR ',$parts).')';$fv=[...$fv,...$pv];
  }
  $open=(string)DB::value("SELECT COALESCE(SUM(l.debit-l.credit),0) FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id WHERE j.status='posted' AND j.deleted_at IS NULL AND j.date<?$fq",[$p['from'],...$fv]);$open=bcmul($open,(string)$sign,2);
  $rows=[['description'=>t('Opening balance'),'balance'=>$open,'_style'=>'subtotal']];$bal=$open;$debit=$credit='0.00';
  $sql="SELECT j.id AS entry_id,j.date,j.number,j.journal,g.code AS account,COALESCE(l.description,j.description) AS description,l.debit,l.credit,COALESCE(an.code,pr.code,d.name) AS analytic,CASE l.partner_type WHEN 'vendor' THEN v.name WHEN 'client' THEN c.name WHEN 'employee' THEN u.name WHEN 'party' THEN fp.name END AS partner FROM journal_lines l JOIN journal_entries j ON j.id=l.entry_id JOIN gl_accounts g ON g.id=l.gl_account_id LEFT JOIN analytic_accounts an ON an.id=l.analytic_account_id LEFT JOIN projects pr ON pr.id=l.project_id LEFT JOIN departments d ON d.id=l.department_id LEFT JOIN vendors v ON l.partner_type='vendor' AND v.id=l.partner_id LEFT JOIN clients c ON l.partner_type='client' AND c.id=l.partner_id LEFT JOIN users u ON l.partner_type='employee' AND u.id=l.partner_id LEFT JOIN finance_parties fp ON l.partner_type='party' AND fp.id=l.partner_id WHERE j.status='posted' AND j.deleted_at IS NULL AND j.date BETWEEN ? AND ?$fq ORDER BY j.date,j.id,l.line_no";
  $journals=JournalRepository::journals();foreach(DB::all($sql,[$p['from'],$p['to'],...$fv]) as $r){$bal=bcadd($bal,bcmul(bcsub($r['debit'],$r['credit'],2),(string)$sign,2),2);$debit=bcadd($debit,$r['debit'],2);$credit=bcadd($credit,$r['credit'],2);$rows[]=['date'=>$r['date'],'number'=>$r['number'],'journal'=>$journals[$r['journal']]??$r['journal'],'account'=>$r['account'],'description'=>$r['description'],'partner'=>$r['partner']??'','analytic'=>$r['analytic']??'','debit'=>$r['debit'],'credit'=>$r['credit'],'balance'=>$bal,'_entry'=>(int)$r['entry_id']];}
  $rows[]=['description'=>t('Closing balance'),'debit'=>$debit,'credit'=>$credit,'balance'=>$bal,'_style'=>'total'];
  return ['subtitle'=>$title,'columns'=>['date'=>'Date','number'=>'Entry','journal'=>'Journal','account'=>'Account','partner'=>'Partner','description'=>'Ref / label','analytic'=>'Analytic account','debit'=>'Debit','credit'=>'Credit','balance'=>$sign===1?'Balance (debit − credit)':'Balance (credit − debit)'],'money'=>['debit','credit','balance'],'rows'=>$rows];
 }
 /** Accounting home figures: draft/pending counts and open exceptions. */
 public static function summary(): array {return ['draft'=>(int)DB::value("SELECT COUNT(*) FROM journal_entries WHERE status='draft' AND deleted_at IS NULL"),'pending'=>(int)DB::value("SELECT COUNT(*) FROM journal_entries WHERE status='pending' AND deleted_at IS NULL"),'exceptions'=>(int)DB::value('SELECT COUNT(*) FROM gl_exceptions WHERE resolved_at IS NULL'),'last_auto'=>DB::value("SELECT MAX(posted_at) FROM journal_entries WHERE origin='auto'")];}
}
