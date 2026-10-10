<?php
declare(strict_types=1);
namespace App\Modules\Delivery;
final class DeliveryImport
{
 public static function columns(): array {return ['delivery_number'=>['label'=>'Delivery note number','required'=>true],'unit_code'=>['label'=>'Permanent physical unit code','required'=>true],'reason'=>['label'=>'Reason','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{DeliveryRepository::importRow($row);$key=(string)($row['unit_code']??'');if(isset($ctx['units'][$key]))return ['unit_code'=>'Duplicate physical unit.'];$ctx['units'][$key]=true;return [];}catch(\App\Core\HttpException $e){return ['unit_code'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$uid]=DeliveryRepository::importRow($row);DeliveryRepository::add($id,[$uid],(string)($row['reason']??''));}
}
