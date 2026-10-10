<?php
declare(strict_types=1);
namespace App\Modules\Transfers;
use App\Core\HttpException;
final class TransferImport
{
 public static function columns(): array {$labels=['from_account_id'=>'Source account record number','destination'=>'Destination (beneficiary/internal)','to_account_id'=>'Company destination record number','beneficiary_id'=>'Beneficiary record number','amount'=>'Amount','fees'=>'Fees','date'=>'Transfer date','reference'=>'Bank / payment reference','project_id'=>'Project record number (optional)','purpose'=>'Purpose'];$out=[];foreach($labels as $k=>$v)$out[$k]=['label'=>$v,'required'=>!in_array($k,['to_account_id','beneficiary_id','project_id'],true),'aliases'=>[$k]];return $out;}
 public static function validate(array $r,array &$ctx): array {try{TransferRepository::validateImport($r);return [];}catch(HttpException $e){return ['transfer'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): int {TransferRepository::validateImport($r);return TransferRepository::save($r);}
}
