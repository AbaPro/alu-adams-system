<?php
declare(strict_types=1);
namespace App\Modules\Receiving;
use App\Core\{DB,HttpException};
final class ReceiptImport
{
 public static function columns(): array {return ['receipt_number'=>['label'=>'Receipt number','required'=>true],'line_no'=>['label'=>'Order demand line','required'=>true],'qty_received'=>['label'=>'Accepted quantity','required'=>true],'qty_rejected'=>['label'=>'Rejected quantity'],'reject_reason'=>['label'=>'Reason for rejection'],'reason'=>['label'=>'Reason for change','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{[$id,$line,$in,$reason]=ReceiptRepository::importInput($row);if(isset($ctx['receipt_lines'][$line]))throw new HttpException(422,'Duplicate receipt line in file.');ReceiptRepository::previewLine($id,$line,$in,$reason);$ctx['receipt_lines'][$line]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$line,$in,$reason]=ReceiptRepository::importInput($row);ReceiptRepository::saveLine($id,$line,$in,$reason);}
}
