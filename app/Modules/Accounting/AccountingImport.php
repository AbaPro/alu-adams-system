<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\HttpException;
use App\Modules\Accounting\GlAccountRepository as G;
use App\Modules\Accounting\JournalRepository as J;
/** Odoo migration imports: chart of accounts and journal lines (opening balances) into a manual draft. */
final class AccountingImport
{
 public static function accountColumns(): array {return ['code'=>['label'=>'Account code','required'=>true,'aliases'=>['code','account code'],'example'=>'110101'],'name'=>['label'=>'Account name','required'=>true,'aliases'=>['name','account name'],'example'=>'Main safe'],'type'=>['label'=>'Account type','required'=>true,'aliases'=>['type','user type','account type','user_type_id'],'example'=>'Bank and Cash','help'=>'Odoo type label (Receivable, Payable, Bank and Cash, Current Assets, Non-current Assets, Prepayments, Fixed Assets, Current Liabilities, Non-current Liabilities, Equity, Current Year Earnings, Income, Other Income, Expenses, Depreciation, Cost of Revenue).'],'parent_code'=>['label'=>'Parent account code','aliases'=>['parent','parent code'],'help'=>'Optional; the parent must already exist or appear in this file.'],'finance_account'=>['label'=>'Linked safe or bank code','aliases'=>['finance account','safe or bank'],'help'=>'Optional finance account code (bank and cash accounts only).'],'allow_manual'=>['label'=>'Allow manual lines','aliases'=>['allow manual','reconcile'],'help'=>'1 or 0; empty means 1.'],'is_active'=>['label'=>'Active','aliases'=>['active','deprecated'],'help'=>'1 or 0; empty means 1.']];}
 private static function accountInput(array $r,array $ctx): array {
  $subtype=G::subtypeFrom((string)($r['type']??''))??throw new HttpException(422,'Unknown account type "'.($r['type']??'').'".');
  $parent=null;$pc=trim((string)($r['parent_code']??''));if($pc!==''){$p=G::byCode($pc);$parent=$p['id']??($ctx['gl_created'][$pc]??null);if(!$parent && !isset($ctx['gl_codes'][$pc]))throw new HttpException(422,'Parent account '.$pc.' is unknown.');}
  $finance=null;$fc=trim((string)($r['finance_account']??''));if($fc!==''){$finance=\App\Core\DB::value('SELECT id FROM finance_accounts WHERE code=? AND deleted_at IS NULL',[$fc])??throw new HttpException(422,'Safe or bank '.$fc.' is unknown.');}
  $flag=fn($k)=>($r[$k]??'')===''?1:(in_array(strtolower((string)$r[$k]),['1','yes','true'],true)?1:0);
  return ['code'=>trim((string)$r['code']),'name'=>trim((string)$r['name']),'subtype'=>$subtype,'parent_id'=>$parent,'finance_account_id'=>$finance,'allow_manual'=>$flag('allow_manual'),'is_active'=>$flag('is_active'),'odoo_code'=>trim((string)$r['code'])];
 }
 public static function prepareAccounts(array $rows): array {$ctx=['gl_codes'=>[]];foreach($rows as $r)$ctx['gl_codes'][trim((string)($r['code']??''))]=true;return $ctx;}
 /** Parents before children: shorter codes first, Odoo hierarchies are prefix based. */
 public static function orderAccounts(array $rows): array {usort($rows,fn($a,$b)=>[strlen(trim((string)($a['parent_code']??''))),trim((string)$a['code'])]<=>[strlen(trim((string)($b['parent_code']??''))),trim((string)$b['code'])]);return $rows;}
 public static function validateAccount(array $r,array &$ctx): array {try{$d=self::accountInput($r,$ctx);if(isset($ctx['gl_seen'][$d['code']]))return ['code'=>'Account code repeats in this file.'];$ctx['gl_seen'][$d['code']]=true;if(G::byCode($d['code']))return ['code'=>'Account code already exists.'];if($d['parent_id']===null && isset($ctx['gl_codes'][trim((string)($r['parent_code']??''))]))return [];G::validate($d);return [];}catch(HttpException $e){return ['account'=>$e->getMessage()];}}
 public static function saveAccount(array $r,array &$ctx): int {$d=self::accountInput($r,$ctx);if($d['parent_id']===null && ($pc=trim((string)($r['parent_code']??'')))!=='')$d['parent_id']=$ctx['gl_created'][$pc]??throw new HttpException(422,'Parent account '.$pc.' must be imported before its children.');$id=G::save($d);$ctx['gl_created'][$d['code']]=$id;return $id;}

 public static function lineColumns(): array {return ['entry'=>['label'=>'Draft journal entry number','required'=>true,'aliases'=>['entry','journal entry','number'],'example'=>'JE-2027-00001','help'=>'An existing manual draft. Its current lines are replaced by the rows of this file.'],'account'=>['label'=>'Account code','required'=>true,'aliases'=>['account','account code'],'example'=>'2101'],'debit'=>['label'=>'Debit','aliases'=>['debit'],'example'=>'0'],'credit'=>['label'=>'Credit','aliases'=>['credit'],'example'=>'125000.00'],'partner_type'=>['label'=>'Partner type','aliases'=>['partner type'],'help'=>'vendor, client or employee; empty for none.'],'partner'=>['label'=>'Partner code','aliases'=>['partner','partner code'],'help'=>'Vendor code, client code or employee username.'],'project'=>['label'=>'Project code','aliases'=>['project','analytic account']],'department'=>['label'=>'Department name','aliases'=>['department','cost centre']],'description'=>['label'=>'Line description','aliases'=>['description','label']]];}
 private static function lineInput(array $r): array {
  $entry=J::draftByNumber(trim((string)$r['entry']))??throw new HttpException(422,'Entry '.$r['entry'].' is not a manual draft.');
  $account=G::byCode((string)$r['account'])??throw new HttpException(422,'Account '.$r['account'].' is unknown.');
  $type=strtolower(trim((string)($r['partner_type']??'')));$pid=null;if($type!==''){if(!isset(J::PARTNERS[$type]))throw new HttpException(422,'Partner type must be vendor, client or employee.');$pid=J::partnerByCode($type,trim((string)($r['partner']??'')))??throw new HttpException(422,'Partner '.($r['partner']??'').' is unknown.');}
  $project=null;if(trim((string)($r['project']??''))!==''){$project=J::projectByCode(trim((string)$r['project']))??throw new HttpException(422,'Project '.$r['project'].' is unknown.');}
  $department=null;if(trim((string)($r['department']??''))!==''){$department=J::departmentByName(trim((string)$r['department']))??throw new HttpException(422,'Department '.$r['department'].' is unknown.');}
  return [(int)$entry['id'],['gl_account_id'=>$account['id'],'debit'=>$r['debit']??'0','credit'=>$r['credit']??'0','partner_type'=>$type?:null,'partner_id'=>$pid,'project_id'=>$project,'department_id'=>$department,'description'=>$r['description']??'']];
 }
 public static function validateLine(array $r,array &$ctx): array {try{[$id,$line]=self::lineInput($r);$ctx['gl_lines'][$id][]=$line;J::normalizeLine($line,true);return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 /** Rows are buffered per entry; each row rewrites that entry's imported lines so far (all-or-nothing transaction). */
 public static function saveLine(array $r,array &$ctx): int {[$id,$line]=self::lineInput($r);$ctx['gl_import'][$id][]=$line;J::replaceImportedLines($id,$ctx['gl_import'][$id]);return $id;}
}
