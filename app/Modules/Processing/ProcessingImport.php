<?php
declare(strict_types=1);
namespace App\Modules\Processing;
use App\Core\HttpException;
final class ProcessingImport
{
 public static function columns(): array {return ['order_number'=>['label'=>'Processing order number','required'=>true],'material_code'=>['label'=>'Source material code','required'=>true],'target_material_code'=>['label'=>'Return material code','required'=>true],'qty'=>['label'=>'Dispatch quantity','required'=>true],'cost_limit'=>['label'=>'Agreed line processing cost limit','required'=>true]];}
 public static function validate(array $r,array &$ctx): array {try{[$id,$d]=ProcessingRepository::importInput($r);$key=$id.':'.$d['material_id'];if(isset($ctx['processing'][$key]))throw new HttpException(422,'Duplicate source material in file.');$ctx['processing'][$key]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): void {[$id,$d]=ProcessingRepository::importInput($r);ProcessingRepository::saveLine($id,$d);}
}
