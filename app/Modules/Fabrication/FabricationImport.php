<?php
declare(strict_types=1);
namespace App\Modules\Fabrication;
use App\Core\HttpException;
final class FabricationImport
{
 public static function columns(): array {$c=['document_number'=>['label'=>'Document number','required'=>true],'revision'=>['label'=>'Revision','required'=>true]];foreach(FabricationRepository::lineFields(['kind'=>'cutting','work_order_id'=>0],false)+FabricationRepository::lineFields(['kind'=>'glass','work_order_id'=>0],false) as $key=>$f)$c[$key]=['label'=>$f['label']];$c['material_id']['label']='Material code / art no. (cutting only)';$c['work_order_item_id']['help']='Existing work-order output record; required for glass orders.';$c['reason']=['label'=>'Reason for change','required'=>true];return $c;}
 public static function validate(array $row,array &$ctx): array {try{[$id,$in]=FabricationRepository::importInput($row);$r=FabricationRepository::find($id);[, $errors]=\App\Core\Validator::make($in,array_map(fn($f)=>$f['rules'],FabricationRepository::lineFields($r,false)));if($errors)return $errors;$tag=$id.'/'.($in['tag']??'');if(isset($ctx['pieces'][$tag]))throw new HttpException(422,'Duplicate piece tag in file.');$ctx['pieces'][$tag]=true;return [];}catch(HttpException $e){return ['row'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$in,$reason]=FabricationRepository::importInput($row);FabricationRepository::saveLine($id,$in,$reason);}
}
