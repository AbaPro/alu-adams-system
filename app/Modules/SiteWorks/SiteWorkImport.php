<?php
declare(strict_types=1);
namespace App\Modules\SiteWorks;
final class SiteWorkImport
{
 public static function columns(): array {return ['record_number'=>['label'=>'Site record number','required'=>true],'unit_code'=>['label'=>'Permanent physical unit code','required'=>true],'reason'=>['label'=>'Reason','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{SiteWorkRepository::importRow($row);$key=($row['record_number']??'').'|'.($row['unit_code']??'');if(isset($ctx['units'][$key]))return ['unit_code'=>'Duplicate unit in this record.'];$ctx['units'][$key]=true;return [];}catch(\App\Core\HttpException $e){return ['unit_code'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$uid]=SiteWorkRepository::importRow($row);SiteWorkRepository::add($id,[$uid],(string)($row['reason']??''));}
}
