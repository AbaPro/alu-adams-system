<?php
declare(strict_types=1);
namespace App\Modules\StoreIssues;
use App\Core\{DB,HttpException};
use App\Modules\Budgets\BudgetRepository as B;

/** Shared absolute PR totals. Call after locking the project and authoritative source. */
final class IssueBudgetRepository
{
    private static function lock(): string {return DB::pdo()->inTransaction()?' FOR UPDATE':'';}
    public static function round(string $v): string {return bcadd($v,'0.005',2);}
    public static function totals(int $line): array
    {
        $t=['qty'=>'0.000','reserved'=>'0.000','stock'=>'0.00','purchased'=>'0.00'];
        $issues=[];$returns=[];
        foreach(DB::all("SELECT l.*,r.kind FROM store_document_items l JOIN store_documents r ON r.id=l.document_id WHERE l.pr_item_id=? AND l.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='posted' ORDER BY l.id".self::lock(),[$line]) as $l){
            if($l['kind']==='return')$returns[]=$l;else $issues[$l['id']]=$l;
        }
        foreach($returns as $r){$id=$r['original_item_id'];if(!isset($issues[$id]))throw new HttpException(409,'Original posted issue is missing.');$issues[$id]['qty']=bcsub($issues[$id]['qty'],$r['qty'],3);$issues[$id]['reserved_qty']=bcsub($issues[$id]['reserved_qty'],$r['reserved_qty'],3);}
        foreach($issues as $l){
            if(bccomp($l['qty'],'0',3)<0 || bccomp($l['reserved_qty'],'0',3)<0 || bccomp($l['reserved_qty'],$l['qty'],3)>0)throw new HttpException(409,'Issue return history is inconsistent.');
            $t['qty']=bcadd($t['qty'],$l['qty'],3);$t['reserved']=bcadd($t['reserved'],$l['reserved_qty'],3);
            $stock=self::round(bcmul($l['reserved_qty'],$l['unit_cost']??'0',8));$total=self::round(bcmul($l['qty'],$l['unit_cost']??'0',8));
            $t['stock']=bcadd($t['stock'],$stock,2);$t['purchased']=bcadd($t['purchased'],bcsub($total,$stock,2),2);
        }
        return $t;
    }
    public static function reservedIssued(int $line): string {return self::totals($line)['reserved'];}
    public static function proposal(int $line,?int $excludeOrder=null): array
    {
        $l=DB::one('SELECT l.*,r.project_id FROM purchase_request_items l JOIN purchase_requests r ON r.id=l.request_id WHERE l.id=? AND l.deleted_at IS NULL AND r.deleted_at IS NULL'.self::lock(),[$line])??throw new HttpException(409,'Original request allocation unavailable.');
        $c=DB::one("SELECT * FROM budget_consumption WHERE source_type='pr' AND source_id=? AND source_line=? AND deleted_at IS NULL".self::lock(),[$l['request_id'],(string)$line]);
        if(!$c || (int)$c['budget_line_id']!==(int)$l['budget_line_id'])throw new HttpException(409,'Original request budget allocation is missing.');
        $t=self::totals($line);if(bccomp($t['qty'],'0',3)<0 || bccomp($t['qty'],$l['requested_qty'],3)>0 || bccomp($t['reserved'],'0',3)<0 || bccomp($t['reserved'],$l['stock_qty'],3)>0)throw new HttpException(409,'Issued quantities exceed the original request allocation.');
        $paid=$pending='0.00';
        foreach(DB::all("SELECT x.amount,v.status FROM voucher_allocations x JOIN payment_vouchers v ON v.id=x.voucher_id WHERE x.source_type='pr' AND x.source_id=? AND x.source_line=? AND v.deleted_at IS NULL AND v.status IN('pending','posted')".self::lock(),[$l['request_id'],(string)$line]) as $v){if($v['status']==='posted')$paid=bcadd($paid,$v['amount'],2);else $pending=bcadd($pending,$v['amount'],2);}
        $baseline=$l['estimated_amount']??$c['committed_amount'];
        foreach(DB::all("SELECT o.id,i.committed_amount FROM purchase_order_items i JOIN purchase_orders o ON o.id=i.po_id WHERE i.pr_item_id=? AND o.deleted_at IS NULL AND o.status IN('pending','approved','partially_received','received','closed')".self::lock(),[$line]) as $o)if((int)$o['id']!==$excludeOrder && bccomp($o['committed_amount'],$baseline,2)>0)$baseline=$o['committed_amount'];
        $actual=bcadd($t['stock'],bccomp($paid,$t['purchased'],2)>0?$paid:$t['purchased'],2);
        $payCapacity=bcadd($paid,$pending,2);
        $commit=bcadd($t['stock'],bccomp($payCapacity,$t['purchased'],2)>0?$payCapacity:$t['purchased'],2);
        if(bccomp($baseline,$commit,2)>0)$commit=$baseline;
        return ['source_type'=>'pr','source_id'=>$l['request_id'],'source_line'=>(string)$line,'committed_qty'=>$l['requested_qty'],'actual_qty'=>$t['qty'],'committed_amount'=>$commit,'actual_amount'=>$actual];
    }
    public static function reconcile(int $line,string $reason): void
    {
        $d=self::proposal($line);$budget=(int)DB::value('SELECT budget_line_id FROM purchase_request_items WHERE id=?',[$line]);
        B::recordConsumption($budget,$d,$reason);B::clearBlockedAttempts($budget,$d,$reason);
    }
}
