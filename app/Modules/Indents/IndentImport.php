<?php
declare(strict_types=1);
namespace App\Modules\Indents;
use App\Core\HttpException;
final class IndentImport
{
 public static function columns(): array {return ['indent_number'=>['label'=>'Indent number','required'=>true],'line_id'=>['label'=>'Indent material line record','required'=>true],'qty'=>['label'=>'Requested quantity in stock units','required'=>true],'notes'=>['label'=>'Material notes / colour'],'reason'=>['label'=>'Reason for change','required'=>true]];}
 public static function validate(array $row,array &$ctx): array {try{[$id,$line]=IndentRepository::importInput($row);if(isset($ctx['indent'][$line]))throw new HttpException(422,'Duplicate material line in file.');$ctx['indent'][$line]=true;return [];}catch(HttpException $e){return ['line'=>$e->getMessage()];}}
 public static function save(array $row,array &$ctx): void {[$id,$line,$d,$reason]=IndentRepository::importInput($row);IndentRepository::saveLine($id,$line,$d,$reason);}
}
