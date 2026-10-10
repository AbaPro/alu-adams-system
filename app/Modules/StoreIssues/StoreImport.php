<?php
declare(strict_types=1);
namespace App\Modules\StoreIssues;
use App\Core\HttpException;
final class StoreImport
{
 public static function columns(): array {return ['voucher_number'=>['label'=>'Voucher number','required'=>true],'line_id'=>['label'=>'Material line record','required'=>true],'qty'=>['label'=>'Quantity in stock units','required'=>true],'reason'=>['label'=>'Reason for change','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{[$id,$line]=StoreRepository::importInput($row);if(isset($ctx['store_lines'][$line]))throw new HttpException(422,'Duplicate material line in file.');$ctx['store_lines'][$line]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$line,$input,$reason]=StoreRepository::importInput($row);StoreRepository::saveLine($id,$input,$line,$reason);}
}
