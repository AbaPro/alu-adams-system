<?php
declare(strict_types=1);
namespace App\Modules\Sourcing;
use App\Core\HttpException;
final class QuoteImport
{
 public static function columns(): array {return ['rfq_number'=>['label'=>'RFQ number','required'=>true],'vendor_code'=>['label'=>'Invited supplier code','required'=>true],'line_no'=>['label'=>'RFQ demand line number','required'=>true],'qty'=>['label'=>'Offered quantity','required'=>true],'unit_price'=>['label'=>'Price per stock unit','required'=>true],'notes'=>['label'=>'Line notes'],'reason'=>['label'=>'Reason for change','required'=>true]];}
 private static function input(array $r): array {QuoteRepository::prices();if(!can(RfqRepository::PREFIX.'import'))throw new HttpException(403,'Import permission required.');$q=QuoteRepository::resolve((string)($r['rfq_number']??''),(string)($r['vendor_code']??''))??throw new HttpException(422,'Current editable supplier quotation required.');$l=QuoteRepository::resolveLine($q,(int)($r['line_no']??0))??throw new HttpException(422,'RFQ line number not found.');return [$q,['rfq_item_id'=>$l,'qty'=>$r['qty']??'','unit_price'=>$r['unit_price']??'','notes'=>$r['notes']??''],(string)($r['reason']??'')];}
 public static function validate(array $r,array &$ctx): array {try{[$q,$in,$reason]=self::input($r);if(!RfqRepository::find((int)QuoteRepository::find($q)['rfq_id'],RfqRepository::PREFIX.'import'))throw new HttpException(403,'Import scope required.');QuoteRepository::previewLine($q,$in,$reason);$key=$q.':'.$in['rfq_item_id'];if(isset($ctx['quote_lines'][$key]))return ['line_no'=>'Duplicate supplier quotation line.'];$ctx['quote_lines'][$key]=true;return [];}catch(HttpException $e){return ['rfq_number'=>$e->getMessage()];}}
 public static function save(array $r,array &$ctx): void {[$q,$in,$reason]=self::input($r);if(!RfqRepository::find((int)QuoteRepository::find($q)['rfq_id'],RfqRepository::PREFIX.'import'))throw new HttpException(403,'Import scope required.');QuoteRepository::saveLine($q,$in,$reason);}
}
