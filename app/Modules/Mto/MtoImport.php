<?php
declare(strict_types=1);
namespace App\Modules\Mto;
use App\Core\HttpException;
use App\Modules\Materials\MaterialRepository;
final class MtoImport
{
 public static function columns(): array {$f=MtoRepository::lineFields(false,0,true);$c=['mto_number'=>['label'=>'MTO number','required'=>true]];foreach($f as $k=>$v)$c[$k]=['label'=>$v['label'],'required'=>str_contains($v['rules'],'required'),'aliases'=>[$k]];$c['material_id']['help']='Material code; linked quantities use its stock unit.';$c['project_item_id']['help']='Optional output record number.';$c['budget_line_id']['help']='Optional approved project budget line number.';return $c;}
 private static function input(array $r): array {$id=MtoRepository::resolveDraft(trim((string)($r['mto_number']??'')))??throw new HttpException(422,'Accessible current draft MTO number is required.');if(!MtoRepository::editable($id))throw new HttpException(422,'MTO cannot change.');$code=trim((string)($r['material_id']??''));$r['material_id']=$code===''?null:MaterialRepository::resolve($code);if($code!=='' && !$r['material_id'])throw new HttpException(422,'Material code is inaccessible.');foreach(MtoRepository::lineFields(false,0,true) as $k=>$f)if(str_contains($f['rules'],'string') && (is_int($r[$k]??null) || is_float($r[$k]??null)))$r[$k]=(string)$r[$k];if(is_numeric($r['required_date']??null))$r['required_date']=\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$r['required_date'])->format('Y-m-d');return [$id,$r];}
 public static function validate(array $r,array &$ctx): array {try{[$id,$d]=self::input($r);MtoRepository::previewLine($id,$d);return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): int {[$id,$d]=self::input($r);return MtoRepository::saveLine($id,$d);}
}
