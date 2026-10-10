<?php
declare(strict_types=1);
namespace App\Modules\Fabrication;
use App\Core\{HttpException,Validator};
final class CutRuleImport
{
 public static function columns(): array {$c=['product_code'=>['label'=>'Product code','required'=>true]];foreach(CutRuleRepository::fields(false) as $key=>$f)$c[$key]=['label'=>$f['label'],'required'=>str_starts_with($f['rules'],'required')];$c['material_id']['label']='Material code / art no.';$c['reason']=['label'=>'Reason for change','required'=>true];return $c;}
 public static function validate(array $row,array &$ctx): array {try{[$id,$in]=CutRuleRepository::importInput($row);[, $errors]=Validator::make($in,array_map(fn($f)=>$f['rules'],CutRuleRepository::fields(false)));$key=$id.'/'.($in['tag']??'');if(isset($ctx['rules'][$key]))throw new HttpException(422,'Duplicate product/piece tag in file.');$ctx['rules'][$key]=true;return $errors;}catch(HttpException $e){return ['row'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$in,$reason]=CutRuleRepository::importInput($row);CutRuleRepository::save($id,$in,null,$reason);}
}
