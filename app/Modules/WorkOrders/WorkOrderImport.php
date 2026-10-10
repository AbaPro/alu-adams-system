<?php
declare(strict_types=1);
namespace App\Modules\WorkOrders;
use App\Core\HttpException;
final class WorkOrderImport
{
 public static function columns(): array {return ['work_order_number'=>['label'=>'Work order number','required'=>true],'zone_id'=>['label'=>'Output zone record number (blank for general)'],'item_code'=>['label'=>'Output item code','required'=>true],'qty_per_location'=>['label'=>'Quantity per location','required'=>true],'notes'=>['label'=>'Output notes']];}
 public static function validate(array $r,array &$ctx): array {try{[$id,$d]=WorkOrderRepository::importInput($r);$key=$id.':'.$d['project_item_id'];if(isset($ctx['wo'][$key]))throw new HttpException(422,'Duplicate output in file.');$ctx['wo'][$key]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): void {[$id,$d]=WorkOrderRepository::importInput($r);WorkOrderRepository::saveLine($id,$d);}
}
