<?php
declare(strict_types=1);
namespace App\Modules\Orders;
use App\Core\HttpException;
final class PurchaseOrderImport
{
 public static function columns(): array {return ['order_number'=>['label'=>'Order number','required'=>true],'warehouse_name'=>['label'=>'Receiving warehouse name','required'=>true],'date'=>['label'=>'Order date','required'=>true],'expected_delivery_at'=>['label'=>'Expected delivery date','required'=>true],'notes'=>['label'=>'Order notes'],'reason'=>['label'=>'Reason for change','required'=>true]];}
 private static function input(array $r): array {return PurchaseOrderRepository::importInput($r);}
 public static function validate(array $r,array &$ctx): array {try{[$id,$in,$reason]=self::input($r);PurchaseOrderRepository::previewUpdate($id,$in,$reason);if(isset($ctx['order_headers'][$id]))return ['order_number'=>'Duplicate order in this file.'];$ctx['order_headers'][$id]=true;return [];}catch(HttpException $e){return ['order_number'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): void {[$id,$in,$reason]=self::input($r);PurchaseOrderRepository::update($id,$in,$reason);}
}
