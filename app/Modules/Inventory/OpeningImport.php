<?php
declare(strict_types=1);
namespace App\Modules\Inventory;
use App\Core\HttpException;
use App\Modules\Materials\MaterialRepository as M;
final class OpeningImport
{
 public static function columns(): array {return ['opening_id'=>['label'=>'Opening count record number','required'=>true],'material_id'=>['label'=>'Material code','required'=>true],'qty'=>['label'=>'Counted quantity (stock unit)','required'=>true],'unit_cost'=>['label'=>'Cost per stock unit (optional)'],'notes'=>['label'=>'Line notes']];}
 private static function input(array $r): array {$id=(int)($r['opening_id']??0);if(!OpeningRepository::editable($id))throw new HttpException(422,'Accessible draft opening count required.');$material=M::resolve(trim((string)($r['material_id']??'')))??throw new HttpException(422,'Accessible active material code required.');$m=M::find($material);if(!$m || !$m['is_active'])throw new HttpException(422,'Active material required.');$d=['material_id'=>$material,'qty'=>StockRepository::qty($r['qty']??''),'notes'=>$r['notes']??null];if(isset($r['unit_cost']) && $r['unit_cost']!==''){if(!can('inventory.view_costs'))throw new HttpException(403,'Cost permission required.');$d['unit_cost']=StockRepository::cost($r['unit_cost']);}return [$id,$d];}
 public static function validate(array $r,array &$ctx): array {try{[$id,$d]=self::input($r);[$clean,$errors]=\App\Core\Validator::make($d,array_map(fn($f)=>$f['rules'],OpeningRepository::lineFields(true)));if($errors)return $errors;$key=$id.':'.$d['material_id'];if(isset($ctx['opening_materials'][$key]))throw new HttpException(422,'Duplicate counted material in this file.');foreach(OpeningRepository::lines($id) as $l)if((int)$l['material_id']===(int)$d['material_id'])throw new HttpException(422,'Material already counted in this opening.');$ctx['opening_materials'][$key]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): int {[$id,$d]=self::input($r);return OpeningRepository::saveLine($id,$d);}
}
