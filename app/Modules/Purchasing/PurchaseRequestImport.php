<?php
declare(strict_types=1);
namespace App\Modules\Purchasing;
use App\Core\{HttpException,Validator};
final class PurchaseRequestImport
{
 public static function columns(): array { return ['request_number'=>['label'=>'Request number','required'=>true],'line_no'=>['label'=>'MTO line number','required'=>true],'requested_qty'=>['label'=>'Requested quantity','required'=>true],'budget_line_id'=>['label'=>'Approved budget line record number'],'estimated_unit_cost'=>['label'=>'Estimated cost per stock unit'],'reason'=>['label'=>'Reason for change','required'=>true]]; }
 private static function input(array $row): array {
  $id=PurchaseRequestRepository::resolve((string)($row['request_number']??'')) ?? throw new HttpException(422,'Editable request number required.');
  $r=PurchaseRequestRepository::editable($id) ?? throw new HttpException(422,'Request is locked.');
  $line=array_values(array_filter(PurchaseRequestRepository::lines($id),fn($l)=>(string)$l['line_no']===(string)($row['line_no']??'')))[0] ?? throw new HttpException(422,'MTO line number does not belong to this request.');
  $input=array_intersect_key($row,PurchaseRequestRepository::lineFields(null,null,true));
  return [$id,$line,$input,(string)($row['reason']??'')];
 }
 public static function validate(array $row,array &$ctx): array {
  try {[$id,$line,$in,$reason]=self::input($row);PurchaseRequestRepository::previewLine($id,(int)$line['id'],$in,$reason);\App\Modules\Inventory\StockRepository::reason($reason);[$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],PurchaseRequestRepository::lineFields(null,null,true)));if($e)return $e;
   $qty=\App\Modules\Inventory\StockRepository::qty($d['requested_qty'],true);if(bccomp($qty,$line['mto_qty'],3)>0)return ['requested_qty'=>'Quantity exceeds approved MTO demand.'];
   if(!can(PurchaseRequestRepository::PREFIX.'view_costs') && isset($in['estimated_unit_cost']) && $in['estimated_unit_cost']!=='')return ['estimated_unit_cost'=>'Cost permission required.'];\App\Modules\Inventory\StockRepository::cost($in['estimated_unit_cost']??null);
   $key=$id.':'.$line['id'];if(isset($ctx['request_lines'][$key]))return ['line_no'=>'Duplicate request line in this file.'];$ctx['request_lines'][$key]=true;return [];
  }catch(HttpException $e){return ['request_number'=>$e->getMessage()];}
 }
 public static function save(array $row,array &$ctx): array {[$id,$l,$in,$reason]=self::input($row);PurchaseRequestRepository::updateLine($id,(int)$l['id'],$in,$reason);return ['id'=>$l['id'],'action'=>'updated'];}
}
