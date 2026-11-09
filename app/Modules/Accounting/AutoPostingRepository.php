<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Audit,DB,HttpException};
use App\Modules\Accounting\GlAccountRepository as G;
use App\Modules\Accounting\JournalRepository as J;
/**
 * Phase 7.2: turns approved business postings into journal entries, once each. It reads only finished
 * records (cash ledger rows, approved bills/invoices, posted/reversed vouchers, receipts and advance
 * settlements, valued stock movements) and never changes them. Money moves through clearing accounts:
 * a cash/bank row posts against Outstanding payments/receipts and the paying document clears it, so
 * transfers and cheques shared by several documents are never counted twice.
 * Sources that cannot be posted (unknown stock cost, missing account map, foreign currency) stay in
 * gl_exceptions and are retried on every run.
 */
final class AutoPostingRepository
{
 public const SOURCES=['ledger_entry'=>'Safe and bank movement','vendor_bill'=>'Vendor bill','payment_voucher'=>'Payment voucher','client_invoice'=>'Client invoice','receipt'=>'Client collection','custody_settlement'=>'Advance settlement','stock_movement'=>'Stock movement'];

 private static function map(string $role): array {return G::mapped($role)??throw new HttpException(409,'Posting map "'.(G::MAPS[$role][0]??$role).'" has no active account; fix it in Settings → Accounting.');}
 /** A document's chosen account; must still be active at posting time. */
 private static function account(int $id): array {$a=G::find($id);if(!$a || !$a['is_active'])throw new HttpException(409,'The expense account chosen on the document is inactive; reactivate it or record the document manually.');return $a;}
 private static function line(array $account,string $debit,string $credit,array $extra=[]): array {return ['gl_account_id'=>(int)$account['id'],'debit'=>$debit,'credit'=>$credit]+$extra;}
 private static function from(): string {$d=trim((string)setting('gl.auto_post_from',''));return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)?$d:'1000-01-01';}
 private static function base(string $currency): void {if($currency!==G::currency())throw new HttpException(409,'Only base-currency ('.G::currency().') documents are journaled; record this one with a manual entry.');}
 private static function posted(string $type,string $idSql,string $line='0'): string {return "EXISTS(SELECT 1 FROM journal_entries je WHERE je.source_key=CONCAT('$type:',$idSql,':',$line))";}
 private static function missing(string $type,string $idSql,string $line='0'): string {return 'NOT '.self::posted($type,$idSql,$line);}

 /** Post everything pending. Returns counts per source plus failures. */
 public static function sync(int $limit=2000): array {
  if(!(bool)setting('gl.auto_post',true))return ['disabled'=>true];
  $out=['posted'=>0,'failed'=>0];$from=self::from();
  foreach(self::candidates($from,$limit) as [$type,$id,$line,$build]){
   try{DB::transaction(function()use($type,$id,$line,$build){[$h,$lines]=$build();J::postAuto($h+['source_type'=>$type,'source_id'=>$id,'source_line'=>$line],$lines);DB::run('UPDATE gl_exceptions SET resolved_at=NOW() WHERE source_type=? AND source_id=? AND source_line=? AND resolved_at IS NULL',[$type,$id,$line]);});$out['posted']++;}
   catch(\Throwable $e){if(!$e instanceof HttpException && !$e instanceof \PDOException)throw $e;$out['failed']++;$reason=mb_substr($e instanceof HttpException?$e->getMessage():'Database error: '.$e->getMessage(),0,500);DB::run('INSERT INTO gl_exceptions (source_type,source_id,source_line,reason) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),last_seen_at=NOW(),resolved_at=NULL',[$type,$id,$line,$reason]);}
  }
  if($out['posted'] || $out['failed'])Audit::log('journal_entry',null,'auto_post',null,$out);
  return $out;
 }
 /** @return list<array{0:string,1:int,2:int,3:callable}> */
 private static function candidates(string $from,int $limit): array {
  $c=[];$add=function(string $type,array $rows,int $line,callable $fn)use(&$c){foreach($rows as $r)$c[]=[$type,(int)$r['id'],$line,fn()=>$fn($r)];};
  $add('ledger_entry',DB::all("SELECT l.*,a.currency,a.kind FROM ledger_entries l JOIN finance_accounts a ON a.id=l.account_id WHERE l.date>=? AND ".self::missing('ledger_entry','l.id')." ORDER BY l.id LIMIT $limit",[$from]),0,fn($r)=>self::ledger($r));
  $add('vendor_bill',DB::all("SELECT b.* FROM vendor_bills b WHERE b.approved_at IS NOT NULL AND b.deleted_at IS NULL AND b.date>=? AND ".self::missing('vendor_bill','b.id')." ORDER BY b.id LIMIT $limit",[$from]),0,fn($r)=>self::bill($r));
  $add('payment_voucher',DB::all("SELECT v.* FROM payment_vouchers v WHERE v.posted_at IS NOT NULL AND v.date>=? AND ".self::missing('payment_voucher','v.id')." ORDER BY v.id LIMIT $limit",[$from]),0,fn($r)=>self::voucher($r,false));
  $add('payment_voucher',DB::all("SELECT v.* FROM payment_vouchers v WHERE v.reversed_at IS NOT NULL AND v.date>=? AND ".self::missing('payment_voucher','v.id','1')." AND ".self::posted('payment_voucher','v.id')." ORDER BY v.id LIMIT $limit",[$from]),1,fn($r)=>self::voucher($r,true));
  $add('client_invoice',DB::all("SELECT i.* FROM client_invoices i WHERE i.approved_at IS NOT NULL AND i.deleted_at IS NULL AND i.date>=? AND ".self::missing('client_invoice','i.id')." ORDER BY i.id LIMIT $limit",[$from]),0,fn($r)=>self::invoice($r));
  $add('receipt',DB::all("SELECT r.* FROM receipts r WHERE r.posted_at IS NOT NULL AND r.date>=? AND ".self::missing('receipt','r.id')." ORDER BY r.id LIMIT $limit",[$from]),0,fn($r)=>self::receipt($r,false));
  $add('receipt',DB::all("SELECT r.* FROM receipts r WHERE r.reversed_at IS NOT NULL AND r.date>=? AND ".self::missing('receipt','r.id','1')." AND ".self::posted('receipt','r.id')." ORDER BY r.id LIMIT $limit",[$from]),1,fn($r)=>self::receipt($r,true));
  $add('custody_settlement',DB::all("SELECT s.*,c.user_id,c.project_id,c.currency,c.number AS custody_number FROM custody_settlements s JOIN custodies c ON c.id=s.custody_id WHERE s.kind='expense' AND s.posted_at IS NOT NULL AND s.date>=? AND ".self::missing('custody_settlement','s.id')." ORDER BY s.id LIMIT $limit",[$from]),0,fn($r)=>self::expense($r,false));
  $add('custody_settlement',DB::all("SELECT s.*,c.user_id,c.project_id,c.currency,c.number AS custody_number FROM custody_settlements s JOIN custodies c ON c.id=s.custody_id WHERE s.kind='expense' AND s.reversed_at IS NOT NULL AND s.date>=? AND ".self::missing('custody_settlement','s.id','1')." AND ".self::posted('custody_settlement','s.id')." ORDER BY s.id LIMIT $limit",[$from]),1,fn($r)=>self::expense($r,true));
  $add('stock_movement',DB::all("SELECT m.*,w.name AS warehouse,t.code AS material FROM stock_movements m JOIN warehouses w ON w.id=m.warehouse_id JOIN materials t ON t.id=m.material_id WHERE m.qty<>0 AND (m.unit_cost IS NULL OR m.unit_cost<>0) AND m.moved_at>=? AND ".self::missing('stock_movement','m.id')." ORDER BY m.id LIMIT $limit",[$from.' 00:00:00']),0,fn($r)=>self::stock($r));
  return $c;
 }

 /** Safe/bank movement against its clearing or counter account. */
 private static function ledger(array $r): array {
  self::base($r['currency']);$cash=G::forFinanceAccount((int)$r['account_id'])??throw new HttpException(409,'The safe or bank has no active ledger account.');$amount=$r['amount'];$in=$r['direction']==='credit';
  $cashLine=self::line($cash,$in?$amount:'0',$in?'0':$amount);$journal='cash';$lines=[$cashLine];$partner=[];
  switch($r['source_type']){
   case 'account_opening':$lines[]=self::line(self::map('opening_equity'),'0',$amount);$journal='opening';break;
   case 'account_adjustment':$lines[]=self::line(self::map('cash_differences'),$in?'0':$amount,$in?$amount:'0');break;
   case 'transfer_out':$t=DB::one('SELECT * FROM transfers WHERE id=?',[$r['source_id']])??throw new HttpException(409,'Transfer unavailable.');$fees=$t['fees'];$principal=bcsub($amount,$fees,2);$lines[]=self::line(self::map($t['to_account_id']?'internal_transfer':'outgoing'),$principal,'0',['project_id'=>$t['project_id']]);if(bccomp($fees,'0',2)>0)$lines[]=self::line(self::map('bank_fees'),$fees,'0',['project_id'=>$t['project_id']]);break;
   case 'transfer_in':$lines[]=self::line(self::map('internal_transfer'),'0',$amount);break;
   case 'cheque_clearance':case 'cheque_bounce':$ch=DB::one('SELECT direction,project_id FROM cheques WHERE id=?',[$r['source_id']])??throw new HttpException(409,'Cheque unavailable.');$lines[]=self::line(self::map($ch['direction']==='issued'?'outgoing':'incoming'),$in?'0':$amount,$in?$amount:'0',['project_id'=>$ch['project_id']]);break;
   case 'cash_voucher':case 'voucher_reversal':$lines[]=self::line(self::map('outgoing'),$in?'0':$amount,$in?$amount:'0');break;
   case 'client_receipt':case 'receipt_reversal':$lines[]=self::line(self::map('incoming'),$in?'0':$amount,$in?$amount:'0');break;
   case 'custody_advance':$c=DB::one('SELECT user_id,project_id FROM custodies WHERE id=?',[$r['source_id']])??throw new HttpException(409,'Advance unavailable.');$partner=['partner_type'=>'employee','partner_id'=>$c['user_id'],'project_id'=>$c['project_id']];$lines[]=self::line(self::map('employee_advances'),$in?'0':$amount,$in?$amount:'0',$partner);break;
   case 'custody_return':case 'custody_return_reversal':$c=DB::one('SELECT c.user_id,c.project_id FROM custody_settlements s JOIN custodies c ON c.id=s.custody_id WHERE s.id=?',[$r['source_id']])??throw new HttpException(409,'Advance settlement unavailable.');$partner=['partner_type'=>'employee','partner_id'=>$c['user_id'],'project_id'=>$c['project_id']];$lines[]=self::line(self::map('employee_advances'),$in?'0':$amount,$in?$amount:'0',$partner);break;
   case 'lg_margin':case 'lg_margin_release':$g=DB::one('SELECT project_id,client_id FROM letters_of_guarantee WHERE id=?',[$r['source_id']]);$lines[]=self::line(self::map('lg_margins'),$in?'0':$amount,$in?$amount:'0',['project_id'=>$g['project_id']??null]);break;
   case 'lg_commission':$g=DB::one('SELECT project_id FROM letters_of_guarantee WHERE id=?',[$r['source_id']]);$lines[]=self::line(self::map('bank_fees'),$amount,'0',['project_id'=>$g['project_id']??null]);break;
   default:throw new HttpException(409,'No posting rule for cash source "'.$r['source_type'].'".');
  }
  return [['journal'=>$journal,'date'=>$r['date'],'reference'=>$r['source_type'].' #'.$r['source_id'],'description'=>$r['description']],$lines];
 }
 private static function bill(array $b): array {
  self::base($b['currency']);$p=['partner_type'=>'vendor','partner_id'=>$b['vendor_id'],'project_id'=>$b['project_id']];
  $debit=$b['po_id']?self::map('grni'):($b['gl_account_id']?self::account((int)$b['gl_account_id']):self::map('purchases'));$lines=[self::line($debit,$b['subtotal'],'0',['project_id'=>$b['project_id'],'department_id'=>$b['department_id']]),self::line(self::map('input_vat'),$b['vat'],'0'),self::line(self::map('payable'),'0',$b['total'],$p)];
  return [['journal'=>'purchases','date'=>$b['date'],'reference'=>$b['number'].' · '.$b['bill_no'],'description'=>$b['purpose']],$lines];
 }
 /** Voucher clears Outstanding payments against the bill payable, a supplier advance (order without bill) or an expense. */
 private static function voucher(array $v,bool $reverse): array {
  self::base($v['currency']);$bill=$v['vendor_bill_id']?DB::one('SELECT vendor_id FROM vendor_bills WHERE id=?',[$v['vendor_bill_id']]):null;$extra=['project_id'=>$v['project_id'],'department_id'=>$v['department_id']];
  if($bill){$debit=self::map('payable');$extra+=['partner_type'=>'vendor','partner_id'=>$bill['vendor_id']];}
  elseif($v['po_id']){$debit=self::map('supplier_advances');$vendor=DB::value('SELECT vendor_id FROM purchase_orders WHERE id=?',[$v['po_id']]);if($vendor)$extra+=['partner_type'=>'vendor','partner_id'=>$vendor];}
  elseif($v['gl_account_id'])$debit=self::account((int)$v['gl_account_id']);
  else $debit=self::map($v['project_id']?'purchases':'voucher_expenses');
  $a=$v['amount'];$lines=[self::line($debit,$reverse?'0':$a,$reverse?$a:'0',$extra),self::line(self::map('outgoing'),$reverse?$a:'0',$reverse?'0':$a,['project_id'=>$v['project_id'],'department_id'=>$v['department_id']])];
  return [['journal'=>'cash','date'=>$reverse?substr((string)$v['reversed_at'],0,10):$v['date'],'reference'=>$v['number'],'description'=>($reverse?t('Reversal').': ':'').$v['payee'].' · '.$v['purpose']],$lines];
 }
 private static function invoice(array $i): array {
  self::base($i['currency']);$p=['partner_type'=>'client','partner_id'=>$i['client_id'],'project_id'=>$i['project_id']];$ded=$i['deductions'];$ret=$ded;$adv='0.00';$other='0.00';
  if($i['progress_billing_id']){$ipc=DB::one('SELECT retention,advance_recovery FROM progress_billings WHERE id=?',[$i['progress_billing_id']]);if($ipc && bccomp(bcadd($ipc['retention'],$ipc['advance_recovery'],2),$ded,2)<=0){$ret=$ipc['retention'];$adv=$ipc['advance_recovery'];$other=bcsub($ded,bcadd($ret,$adv,2),2);}}
  $lines=[self::line(self::map('receivable'),$i['total'],'0',$p),self::line(self::map('retention'),$ret,'0',$p),self::line(self::map('customer_advances'),$adv,'0',$p),self::line(self::map('billing_deductions'),$other,'0',['project_id'=>$i['project_id']]),self::line(self::map('revenue'),'0',$i['subtotal'],['project_id'=>$i['project_id']]),self::line(self::map('output_vat'),'0',$i['vat'])];
  return [['journal'=>'sales','date'=>$i['date'],'reference'=>$i['number'],'description'=>$i['description']],$lines];
 }
 private static function receipt(array $r,bool $reverse): array {
  self::base($r['currency']);$i=DB::one('SELECT client_id,project_id FROM client_invoices WHERE id=?',[$r['client_invoice_id']])??throw new HttpException(409,'Invoice unavailable.');$a=$r['amount'];
  $lines=[self::line(self::map('incoming'),$reverse?'0':$a,$reverse?$a:'0',['project_id'=>$i['project_id']]),self::line(self::map('receivable'),$reverse?$a:'0',$reverse?'0':$a,['partner_type'=>'client','partner_id'=>$i['client_id'],'project_id'=>$i['project_id']])];
  return [['journal'=>'sales','date'=>$reverse?substr((string)$r['reversed_at'],0,10):$r['date'],'reference'=>$r['number'].' · '.$r['reference'],'description'=>($reverse?t('Reversal').': ':'').$r['description']],$lines];
 }
 private static function expense(array $s,bool $reverse): array {
  self::base($s['currency']);$a=$s['amount'];$exp=$s['gl_account_id']?self::account((int)$s['gl_account_id']):self::map($s['project_id']?'purchases':'general_expenses');
  $lines=[self::line($exp,$reverse?'0':$a,$reverse?$a:'0',['project_id'=>$s['project_id'],'department_id'=>$s['department_id'],'description'=>$s['expense_category']]),self::line(self::map('employee_advances'),$reverse?$a:'0',$reverse?'0':$a,['partner_type'=>'employee','partner_id'=>$s['user_id'],'project_id'=>$s['project_id']])];
  return [['journal'=>'cash','date'=>$reverse?substr((string)$s['reversed_at'],0,10):$s['date'],'reference'=>$s['number'].' · '.$s['custody_number'],'description'=>($reverse?t('Reversal').': ':'').$s['description']],$lines];
 }
 /** Perpetual inventory: value = |qty| × movement unit cost. Unknown cost waits as an exception. */
 private static function stock(array $m): array {
  if($m['unit_cost']===null)throw new HttpException(409,'Unknown unit cost; the movement is excluded from inventory value until Finance records it manually.');
  $value=bcadd(bcmul(ltrim($m['qty'],'-'),$m['unit_cost'],4),'0.005',2);if(bccomp($value,'0',2)===0)throw new HttpException(409,'The movement value rounds to zero; nothing to journal.');
  $department=null;if(in_array($m['type'],['issue','issue_return'],true))$department=DB::value('SELECT department_id FROM store_documents WHERE id=?',[$m['source_id']]);
  $counter=match($m['type']){'opening'=>'opening_equity','grn','vendor_return'=>'grni','issue','issue_return','return'=>$m['project_id']?'material_cost':'overhead_consumption','processing_out','processing_in'=>'processing_stock','adjustment'=>'inventory_differences',default=>throw new HttpException(409,'No posting rule for stock movement type "'.$m['type'].'".')};
  $up=bccomp($m['qty'],'0',3)>0;$extra=['project_id'=>$m['project_id'],'department_id'=>$department?:null];
  $lines=[self::line(self::map('inventory'),$up?$value:'0',$up?'0':$value,$extra),self::line(self::map($counter),$up?'0':$value,$up?$value:'0',$extra)];
  return [['journal'=>$m['type']==='opening'?'opening':'stock','date'=>substr($m['moved_at'],0,10),'reference'=>$m['source_type'].' #'.$m['source_id'],'description'=>$m['material'].' · '.$m['warehouse'].' · '.$m['qty'].' × '.$m['unit_cost']],$lines];
 }
 public static function exceptionCount(): int {return (int)DB::value('SELECT COUNT(*) FROM gl_exceptions WHERE resolved_at IS NULL');}
}
