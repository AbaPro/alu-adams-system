<?php
declare(strict_types=1);
namespace App\Modules\Finance;
use App\Core\{HttpException};
final class AccountImport
{
 public static function columns(): array {$out=[];foreach(AccountRepository::fields(false) as $k=>$f){if($k==='min_balance')continue;$out[$k]=['label'=>$f['label'],'required'=>str_contains($f['rules'],'required'),'aliases'=>[$k],'help'=>$k==='custodian_user_id'?'Active custodian username.':($k==='bank_id'?'Existing bank record number (bank accounts only).':($k==='is_active'?'1 or 0; empty defaults to 1.':''))];}return $out;}
 private static function input(array $r): array {foreach(['balance','opening_balance','amount','min_balance'] as $k)if(isset($r[$k]) && $r[$k]!=='')throw new HttpException(422,'Imports cannot change balances or thresholds.');$username=trim((string)($r['custodian_user_id']??''));$r['custodian_user_id']=AccountRepository::custodianByUsername($username);if(!$r['custodian_user_id'])throw new HttpException(422,'Active custodian username required.');$r['is_active']=($r['is_active']??'')===''?1:$r['is_active'];if(can('finance.view_balances'))$r['min_balance']='0.00';return $r;}
 public static function validate(array $r,array &$ctx): array {try{$d=AccountRepository::validate(self::input($r));$seen=mb_strtolower($d['code']);if(isset($ctx['finance_codes'][$seen]))return ['code'=>'Account code repeats in this file.'];$ctx['finance_codes'][$seen]=true;return [];}catch(HttpException $e){return ['account'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): int {return AccountRepository::save(self::input($r));}
}
