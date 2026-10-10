<?php
declare(strict_types=1);
namespace App\Modules\Production;
use App\Modules\WorkOrders\WorkOrderRepository as W;
final class ProductionImport
{
 public static function columns(): array {return ['work_order_number'=>['label'=>'Work order number','required'=>true],'unit_code'=>['label'=>'Physical unit code','required'=>true],'reason'=>['label'=>'Reason','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{ProductionRepository::importRow($row);W::reason((string)($row['reason']??''));$key=($row['work_order_number']??'').'|'.($row['unit_code']??'');if(isset($ctx['units'][$key]))return ['unit_code'=>'Duplicate unit in this work order.'];$ctx['units'][$key]=true;return [];}catch(\App\Core\HttpException $e){return ['unit_code'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$wo,$line,$unit]=ProductionRepository::importRow($row);ProductionRepository::assign($wo,$line,[$unit],(string)($row['reason']??''));}
}
