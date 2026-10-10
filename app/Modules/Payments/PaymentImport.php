<?php
namespace App\Modules\Payments;
use App\Core\HttpException;
final class PaymentImport
{
 public static function columns(string $kind): array {$labels=$kind==='bills'?['vendor_id'=>'Vendor record number','po_id'=>'Purchase order record number (optional)','grn_id'=>'Posted goods receipt record number (optional)','bill_no'=>'Supplier invoice number','due_date'=>'Payment due date','currency'=>'Currency','subtotal'=>'Subtotal before VAT','vat_rate'=>'VAT rate (%)']:['account_id'=>'Payment account record number','vendor_bill_id'=>'Vendor bill record number (optional)','po_id'=>'Purchase order record number (optional)','budget_line_id'=>'Budget line record number (optional)','payee'=>'Payee name','method'=>'Method (cash/transfer/cheque)','transfer_id'=>'Transfer record number (optional)','cheque_id'=>'Cheque record number (optional)','amount'=>'Payment amount'];$labels+=['date'=>'Document date','project_id'=>'Project record number (optional)','purpose'=>'Purpose'];$out=[];foreach($labels as $k=>$v)$out[$k]=['label'=>$v,'required'=>!str_contains($v,'optional'),'aliases'=>[$k]];return $out;}
 public static function validate(string $kind,array $row,array &$ctx): array {try{PaymentRepository::preview($kind,$row);if($kind==='bills'){$key=$row['vendor_id'].':'.mb_strtolower(trim($row['bill_no']));if(isset($ctx[$key]))return ['bill_no'=>'Invoice repeats in this file.'];$ctx[$key]=true;}return [];}catch(HttpException $e){return ['document'=>$e->getMessage()];}}
 public static function save(string $kind,array $row,array &$ctx): int {PaymentRepository::preview($kind,$row);return PaymentRepository::save($kind,$row);}
}
