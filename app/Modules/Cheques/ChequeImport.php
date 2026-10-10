<?php
declare(strict_types=1);
namespace App\Modules\Cheques;
use App\Core\HttpException;
final class ChequeImport
{
 public static function columns(): array {$labels=['account_id'=>'Bank account record number','serial_no'=>'External cheque serial','payer_bank'=>'Payer bank','counterparty'=>'Payer name','amount'=>'Amount in account currency','issue_date'=>'Issue date','due_date'=>'Due date','project_id'=>'Project record number (optional)','purpose'=>'Purpose'];$out=[];foreach($labels as $k=>$label)$out[$k]=['label'=>$label,'required'=>$k!=='project_id','aliases'=>[$k],'help'=>$k==='serial_no'?'Digits, preserve leading zeros.':''];return $out;}
 private static function input(array $r): array {if(isset($r['direction']) && $r['direction']!=='received')throw new HttpException(422,'Only received drafts can be imported.');return $r+['direction'=>'received'];}
 public static function validate(array $r,array &$ctx): array {try{$d=ChequeRepository::validateImport(self::input($r));$key=$d['issuer_key'].':'.$d['serial_key'];if(isset($ctx['cheques'][$key]))return ['serial_no'=>'Received cheque repeats in this file.'];$ctx['cheques'][$key]=true;return [];}catch(HttpException $e){return ['cheque'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): int {return ChequeRepository::save(self::input($r));}
}
