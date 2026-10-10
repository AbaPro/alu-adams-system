<?php
declare(strict_types=1);
namespace App\Modules\Receivables;
use App\Core\HttpException;
final class ReceivableImport
{
 public static function columns(string $kind): array
 {
  $labels=match($kind){
   'ipcs'=>['project_id'=>'Project record number','currency'=>'Contract currency','period_from'=>'Period from','period_to'=>'Period to','submission_due_at'=>'Submission due date','gross_amount'=>'Cumulative work value before VAT','advance_recovery'=>'Advance recovery for this period','description'=>'Description'],
   'invoices'=>['project_id'=>'Project record number','progress_billing_id'=>'Certified IPC record number (optional)','date'=>'Invoice date','due_date'=>'Collection due date','currency'=>'Currency','subtotal'=>'Subtotal','vat_rate'=>'VAT rate (%)','description'=>'Description'],
   'receipts'=>['client_invoice_id'=>'Client invoice record number','account_id'=>'Receiving account record number','method'=>'Method (cash/bank/cheque)','cheque_id'=>'Cleared received cheque record number (optional)','date'=>'Receipt date','reference'=>'Receipt / bank reference','amount'=>'Amount','description'=>'Description'],
  };$out=[];foreach($labels as $key=>$label)$out[$key]=['label'=>$label,'required'=>!str_contains($label,'optional'),'aliases'=>[$key]];return $out;
 }
 public static function validate(string $kind,array $row): array {try{ReceivableRepository::preview($kind,$row);return [];}catch(HttpException $e){return ['document'=>$e->getMessage()];}}
 public static function save(string $kind,array $row): int {ReceivableRepository::preview($kind,$row);return ReceivableRepository::save($kind,$row);}
}
