<?php
declare(strict_types=1);
namespace App\Modules\FinanceReports;

use App\Core\{Audit,Auth,DB,HttpException,Permission};
use App\Modules\Finance\AccountRepository as A;
use App\Modules\Payments\PaymentRepository as P;
use App\Modules\Custody\CustodyRepository as C;
use App\Modules\Receivables\ReceivableRepository as R;

final class ReportRepository
{
    public const REPORTS = [
        'cash'=>['Cash movements','finance.accounts.view','Every posted increase and decrease, including openings, adjustments and internal transfer legs. Filter by document date or source; posting balances follow posting order. This is not an operating cash-flow or profit report.'],
        'accounts'=>['Account reconciliation','finance.accounts.view','Compare current account balances with the complete immutable ledger and check every running balance. Accounts without an approved opening remain uninitialized.'],
        'payables'=>['Vendor balances and aging','finance.bills.view','Current unpaid approved bills, aged against today. Pending payments have not reduced these balances.'],
        'receivables'=>['Client balances and aging','finance.invoices.view','Current unpaid approved invoices, aged against today. Pending collections have not reduced these balances.'],
        'advances'=>['Outstanding employee advances','finance.custodies.view','Current released advances less approved expenses and cash returns, aged against today. Pending settlements do not reduce outstanding amounts.'],
    ];

    public static function scope(string $kind, string $verb='view'): array
    {
        $report='finance.reports.'.$verb;
        if(in_array($kind,['cash','accounts'],true)) {
            [$q,$p]=A::scope('finance.accounts.'.$verb);[$b,$bp]=A::scope('finance.view_balances');[$s,$sp]=A::scope($report);
        } else {
            [$q,$p]=match($kind){'payables'=>P::scope('bills',$verb),'receivables'=>R::scope('invoices',$verb),'advances'=>C::scope($verb),default=>throw new HttpException(404,'Report unavailable.')};
            [$b,$bp]=['1=1',[]];
            [$s,$sp]=$kind==='advances'?A::scope($report):Permission::scopeSql($report,['owner'=>'r.created_by','project'=>($kind==='receivables'?'p.id':'r.project_id')]);
        }
        return ["($q) AND ($b) AND ($s)",[...$p,...$bp,...$sp]];
    }

    /** Window totals use posting ID, never document date (backdated papers are allowed). */
    public static function reconciliationFrom(): string
    {
        return "finance_accounts a LEFT JOIN (
            SELECT account_id, COUNT(*) AS postings, SUM(signed_amount) AS ledger_balance,
                   SUM(balance_after<>running_balance OR running_balance<0 OR running_balance>9999999999999.99 OR invalid) AS broken,
                   SUM(source_type='account_opening') AS openings,
                   SUM(source_type='account_opening' AND position=1) AS first_opening
            FROM (SELECT account_id,source_type,balance_after, (direction NOT IN('credit','debit') OR amount<0) AS invalid,
                         CASE WHEN direction='credit' THEN amount ELSE -amount END AS signed_amount,
                         ROW_NUMBER() OVER(PARTITION BY account_id ORDER BY id) AS position,
                         SUM(CASE WHEN direction='credit' THEN amount ELSE -amount END)
                             OVER(PARTITION BY account_id ORDER BY id ROWS UNBOUNDED PRECEDING) AS running_balance
                  FROM ledger_entries) chain GROUP BY account_id
        ) l ON l.account_id=a.id";
    }

    public static function dateFilter(mixed $value): array
    {
        if(!is_array($value))throw new HttpException(422,'Use a document date range.');
        $q=[];$p=[];
        foreach(['from'=>'>=','to'=>'<='] as $key=>$op){$v=$value[$key]??'';if($v==='')continue;
            $d=is_string($v)?\DateTimeImmutable::createFromFormat('!Y-m-d',$v):false;
            if(!$d || $d->format('Y-m-d')!==$v)throw new HttpException(422,'Use valid dates in YYYY-MM-DD format.');
            $q[]="l.date $op ?";$p[]=$v;
        }
        if(count($p)===2 && $p[0]>$p[1])throw new HttpException(422,'The start date must precede the end date.');
        return [implode(' AND ',$q)?:'1=1',$p];
    }

    public static function formatMoney(string $value): string
    {
        [$whole,$fraction]=explode('.',bcadd($value,'0',2));
        return preg_replace('/\B(?=(\d{3})+(?!\d))/D',',',$whole).'.'.$fraction;
    }

    /** Only restore a derived cache. Never alter history or invent a cash adjustment. */
    public static function repair(int $id,string $reason): void
    {
        A::reason($reason);
        DB::transaction(function()use($id,$reason){
            [$q,$p]=self::scope('accounts');[$s,$sp]=A::scope('finance.accounts.reconcile');
            $a=DB::one("SELECT a.* FROM finance_accounts a WHERE a.id=? AND a.deleted_at IS NULL AND ($q) AND ($s) FOR UPDATE",[$id,...$p,...$sp])??throw new HttpException(404,'Account outside reconciliation scope.');
            $rows=DB::all('SELECT * FROM ledger_entries WHERE account_id=? ORDER BY id FOR UPDATE',[$id]);
            if(!$a['initialized_at'] || !$rows || $rows[0]['source_type']!=='account_opening')throw new HttpException(409,'An approved opening and intact ledger are required.');
            $balance='0.00';$openings=0;
            foreach($rows as $l){
                if(!in_array($l['direction'],['credit','debit'],true) || bccomp($l['amount'],'0',2)<0)throw new HttpException(409,'Ledger posting data is inconsistent.');
                $openings+=(int)($l['source_type']==='account_opening');
                $balance=$l['direction']==='credit'?bcadd($balance,$l['amount'],2):bcsub($balance,$l['amount'],2);
                if(bccomp($balance,$l['balance_after'],2)!==0 || bccomp($balance,'0',2)<0 || bccomp($balance,'9999999999999.99',2)>0)throw new HttpException(409,'Ledger running balances are inconsistent. Investigate the original records; cache repair is blocked.');
            }
            if($openings!==1)throw new HttpException(409,'Ledger opening history is inconsistent.');
            if(bccomp($balance,$a['balance'],2)===0)return;
            DB::update('finance_accounts',['balance'=>$balance,'updated_by'=>Auth::id()],'id=?',[$id]);
            Audit::log('finance_account',$id,'reconcile',['balance'=>$a['balance']],['balance'=>$balance],$reason);
        });
    }
}
