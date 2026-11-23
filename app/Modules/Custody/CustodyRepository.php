<?php
declare(strict_types=1);
namespace App\Modules\Custody;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Permission,Search,Validator,Notify};
use App\Modules\Finance\AccountRepository as A;
use App\Modules\Accounting\GlAccountRepository as G;
use App\Modules\Budgets\BudgetRepository as B;
use App\Modules\Projects\ProjectRepository as P;

final class CustodyRepository
{
    public const PREFIX='finance.custodies.';
    public const FROM='custodies r JOIN finance_accounts a ON a.id=r.account_id LEFT JOIN users u ON u.id=r.user_id LEFT JOIN finance_parties fp ON fp.id=r.party_id';
    public const SETTLEMENT_KINDS=['expense'=>'Expense receipts','return'=>'Funds returned to original account','transfer'=>'Transfer to another holder','loan'=>'Convert to employee loan','salary'=>'Settle by salary deduction','vendor'=>'Pay an approved vendor bill','funding_cancel'=>'Cancel unused cheque funding before bounce'];
    public const STATUSES=['draft'=>'Draft','pending'=>'Pending approval','open'=>'Open','partially_settled'=>'Partially settled','settled'=>'Settled','cancelled'=>'Cancelled'];
    private static function tx(callable $fn): mixed
    {
        try {return DB::transaction($fn);} catch(\PDOException $e) {
            if(in_array($e->errorInfo[1]??0,[1062,1205,1213],true))throw new HttpException(409,'Advance or settlement changed; reload and try again.');
            throw $e;
        }
    }
    public static function scope(string $verb='view'): array
    {
        [$q,$p]=A::scope(self::PREFIX.$verb);[$b,$bp]=A::scope('finance.view_balances');
        return ["a.deleted_at IS NULL AND ($q) AND ($b)",[...$p,...$bp]];
    }
    public static function find(int $id,string $verb='view',bool $lock=false): ?array
    {
        [$q,$p]=self::scope($verb);
        return DB::one('SELECT r.*,a.code AS account_code,COALESCE(u.name,fp.name) AS holder FROM '.self::FROM." WHERE r.id=? AND r.deleted_at IS NULL AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);
    }
    public static function settlement(int $custody,int $id,string $verb='view',bool $lock=false): ?array
    {
        if(!self::find($custody,$verb))return null;
        return DB::one('SELECT * FROM custody_settlements WHERE custody_id=? AND id=? AND deleted_at IS NULL'.($lock?' FOR UPDATE':''),[$custody,$id]);
    }
    public static function settlementParent(int $id,string $verb='view'): ?array
    {
        $parent=DB::value('SELECT custody_id FROM custody_settlements WHERE id=? AND deleted_at IS NULL',[$id]);
        return $parent?self::find((int)$parent,$verb):null;
    }
    public static function accountLinked(int $id): bool {return (bool)DB::value('SELECT id FROM custodies WHERE account_id=? LIMIT 1',[$id]);}
    public static function fields(string $verb='create'): array
    {
        [$q,$p]=B::scope(B::PREFIX.'consume');
        $lines=can(B::PREFIX.'consume')?array_column(DB::all("SELECT l.id,CONCAT(p.code,' · ',l.description) AS label FROM budget_lines l JOIN project_budgets b ON b.id=l.budget_id JOIN projects p ON p.id=b.project_id WHERE l.deleted_at IS NULL AND b.deleted_at IS NULL AND b.status='approved' AND ($q) ORDER BY p.code,l.id",$p),'label','id'):[];
        [$q,$p]=P::scope('','p');$projects=array_column(DB::all("SELECT p.id,CONCAT(p.code,' · ',p.name) AS label FROM projects p WHERE p.deleted_at IS NULL AND p.status='active' AND ($q) ORDER BY p.code",$p),'label','id');
        $safes=A::options(self::PREFIX.$verb);
        return [
            'user_id'=>['label'=>'Employee login holding the advance (or choose a finance party)','rules'=>'nullable|int','options'=>array_column(DB::all('SELECT id,name FROM users WHERE is_active=1 AND deleted_at IS NULL ORDER BY name'),'name','id')],
            'funding_income_account_id'=>['label'=>'Income proceeds held by employee (optional income account)','help'=>'Only for cash-sale proceeds not already recorded in a customer invoice. Invoice collections use the customer collection workflow.','rules'=>'nullable|int','options'=>array_column(DB::all("SELECT id,CONCAT(code,' · ',name) AS label FROM gl_accounts WHERE type='income' AND is_active=1 AND deleted_at IS NULL ORDER BY code"),'label','id')],
            'funding_vat_rate'=>['label'=>'VAT included in held income (%)','rules'=>'nullable|decimal','default'=>'0','step'=>'0.01'],
            'funding_cheque_id'=>['label'=>'Funding cheque (optional; whole cleared issued cheque)','rules'=>'nullable|int','options'=>\App\Modules\Payments\PaymentRepository::sourceOptions('cheques')],
            'party_id'=>['label'=>'Finance party holder (no login required)','rules'=>'nullable|int','options'=>\App\Modules\Accounting\FinanceSetupRepository::options('parties')],
            'account_id'=>['label'=>'Source safe or bank','rules'=>'required|int','options'=>$safes],
            'amount'=>['label'=>'Advance amount in safe currency','rules'=>'required|decimal','type'=>'number','step'=>'0.01','min'=>'0.01'],
            'given_at'=>['label'=>'Advance document date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],
            'settle_by'=>['label'=>'Settlement due date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d',strtotime('+'.max(1,min(3650,(int)setting('alarms.custody_default_days',30))).' days'))],
            'project_id'=>['label'=>'Project (optional)','rules'=>'nullable|int','options'=>$projects],
            'budget_line_id'=>['label'=>'Budget line (required for project advances)','rules'=>'nullable|int','options'=>$lines],
            'purpose'=>['label'=>'Purpose of advance','rules'=>'required|string|max:1000','textarea'=>true],
        ];
    }
    public static function settlementFields(): array
    {
        return [
            'kind'=>['label'=>'Settlement type','rules'=>'required|in:expense,return,loan,salary,vendor,transfer,funding_cancel','options'=>self::SETTLEMENT_KINDS],
            'date'=>['label'=>'Settlement document date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],
            'amount'=>['label'=>'Settlement amount in advance currency','rules'=>'required|decimal','type'=>'number','step'=>'0.01','min'=>'0.01'],
            'expense_category'=>['label'=>'Expense category (expense receipts only)','rules'=>'nullable|string|max:60','options'=>B::categories()],
            'gl_account_id'=>['label'=>'Posting account (expense, loan or salary deduction)','rules'=>'nullable|int','options'=>G::options(true)],
            'department_id'=>['label'=>'Department cost centre (expense receipts only)','rules'=>'nullable|int','options'=>G::departmentOptions()],
            'target_user_id'=>['label'=>'Transfer to employee login (transfer only)','rules'=>'nullable|int','options'=>G::employeeOptions()],
            'target_party_id'=>['label'=>'Transfer to finance party (transfer only)','rules'=>'nullable|int','options'=>\App\Modules\Accounting\FinanceSetupRepository::options('parties')],
            'vendor_bill_id'=>['label'=>'Approved vendor bill (vendor settlement only)','rules'=>'nullable|int','options'=>\App\Modules\Payments\PaymentRepository::billOptions()],
            'description'=>['label'=>'Settlement details','rules'=>'required|string|max:1000','textarea'=>true],
        ];
    }
    private static function input(array $in,bool $child=false): array
    {
        foreach(['id','custody_id','transfer_source_id','funding_reversed_at','status','currency','approval_id','number','settled_amount','returned_amount','posted_at','reversed_at','pending_action','action_reason','reviewed_attachment_id','created_by','updated_by','deleted_at'] as $k)
            if(array_key_exists($k,$in))throw new HttpException(422,'Calculated and workflow fields cannot be supplied.');
        [$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],$child?self::settlementFields():self::fields()));
        if($e)throw new HttpException(422,implode(' ',$e));
        if(!$child){$d['funding_vat_rate']=A::money($d['funding_vat_rate']??'0');if(bccomp($d['funding_vat_rate'],'100',2)>0)throw new HttpException(422,'VAT rate must be between zero and 100.');if(!$d['funding_income_account_id'] && bccomp($d['funding_vat_rate'],'0',2)>0)throw new HttpException(422,'A funding VAT rate applies only to held income.');}
        $d['amount']=A::money($d['amount']);if(bccomp($d['amount'],'0',2)<=0)throw new HttpException(422,'Amount must be greater than zero.');
        A::reason($d[$child?'description':'purpose']);
        if($d[$child?'date':'given_at']>date('Y-m-d'))throw new HttpException(422,'Future document dates are not allowed.');
        if(!$child && $d['settle_by']<$d['given_at'])throw new HttpException(422,'Settlement due date cannot precede the advance date.');
        if($child){
            if($d['kind']==='expense' && !isset(B::categories()[$d['expense_category']??'']))throw new HttpException(422,'Choose an expense category.');
            if($d['kind']!=='transfer' && ($d['target_user_id'] || $d['target_party_id']))throw new HttpException(422,'A target holder applies only to a custody transfer.');
            if($d['kind']!=='vendor' && $d['vendor_bill_id'])throw new HttpException(422,'A vendor bill applies only to a vendor settlement.');
            if($d['kind']==='return' && ($d['expense_category'] || $d['gl_account_id'] || $d['department_id']))throw new HttpException(422,'A cash return has no expense category, account or cost centre.');
        }
        return $d;
    }
    /** Account → project → advance → settlements → budget, including papers and reversals. */
    private static function parents(array $r,string $verb,bool $active=false): array
    {
        if(self::holderUser($r))\App\Modules\Employees\ClearanceRepository::lockUser(self::holderUser($r),$active||$verb==='settle_reverse');
        $a=$active?A::usable((int)$r['account_id'],self::PREFIX.$verb):(A::find((int)$r['account_id'],self::PREFIX.$verb,true)??throw new HttpException(404,'Safe outside your scope.'));
        if(!A::balancesAllowed((int)$r['account_id']))throw new HttpException(403,'Safe balance scope required.');

        if($r['project_id']){
            P::find((int)$r['project_id'])??throw new HttpException(404,'Project outside your scope.');
            $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['project_id']]);
            if(!$p || ($active && $p['status']!=='active'))throw new HttpException(409,'Project must be active for a new advance.');
        }
        return $a;
    }
    private static function valid(array $d,array $a,bool $posting=false): void
    {
        self::validateHolder($d);
        if(!empty($d['funding_income_account_id'])){$g=G::find((int)$d['funding_income_account_id']);if(!$g || !$g['is_active'] || $g['type']!=='income' || !empty($d['funding_cheque_id']))throw new HttpException(422,'Choose an active income account or a funding cheque, not both.');}
        if(!empty($d['funding_cheque_id']))self::validateFundingCheque($d);
        if($posting && (!$a['initialized_at'] || (empty($d['funding_cheque_id']) && empty($d['funding_income_account_id']) && bccomp($a['balance'],$d['amount'],2)<0)))throw new HttpException(409,'Approve an opening balance and ensure sufficient safe funds.');
        if($d['project_id']){
            $l=B::line((int)$d['budget_line_id'],B::PREFIX.'consume',true)??throw new HttpException(422,'Choose an accessible project budget line.');
            $b=B::find((int)$l['budget_id'],B::PREFIX.'consume',true);
            if(!$b || $b['status']!=='approved' || (int)$b['project_id']!==(int)$d['project_id'] || $a['currency']!==strtoupper((string)setting('finance.currency','EGP')))throw new HttpException(422,'An approved matching project budget and currency are required.');
        }elseif($d['budget_line_id'])throw new HttpException(422,'A budget line requires a project.');
    }
    public static function preview(array $in): void
    {
        $d=self::input($in);$a=self::parents($d,'create',true);A::find((int)$d['account_id'],self::PREFIX.'import')??throw new HttpException(404,'Safe outside import scope.');self::valid($d,$a);
    }
    public static function save(array $in,?int $id=null,string $reason=''): int
    {
        return self::tx(function()use($in,$id,$reason){
            $verb=$id?'edit':'create';if(!can(self::PREFIX.$verb))throw new HttpException(403,'Advance permission required.');
            $d=self::input($in);$a=self::parents($d,$verb,true);
            $old=$id?self::find($id,$verb,true):null;if($id && !$old)throw new HttpException(404,'Advance unavailable.');
            if($old){
                if($old['status']!=='draft')throw new HttpException(409,'Reviewed advances are locked.');A::reason($reason);
                foreach(['user_id','party_id','funding_cheque_id','funding_income_account_id','account_id','project_id','budget_line_id'] as $k)if((string)$old[$k]!==(string)$d[$k])throw new HttpException(409,'Advance source identities cannot change; create another draft.');
            }
            self::valid($d+['id'=>$id??0],$a);$d['currency']=$a['currency'];
            if(!$id){$d+=['number'=>Numbering::next('custody'),'created_by'=>Auth::id()];$id=DB::insert('custodies',$d);Audit::created('custody',$id,$d);}else self::state('custodies','custody',$old,$d,$reason);
            self::reindex($id);return $id;
        });
    }
    private static function state(string $table,string $entity,array $r,array $d,?string $reason=null): void
    {
        DB::update($table,$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]);Audit::updated($entity,(int)$r['id'],$r,$d,$reason);if($entity==='custody_settlement')self::reindexSettlement((int)$r['id']);
    }
    private static function evidence(string $entity,int $id): int
    {
        $paper=(int)DB::value('SELECT MAX(id) FROM attachments WHERE entity_type=? AND entity_id=? AND deleted_at IS NULL',[$entity,$id]);
        if(!$paper)throw new HttpException(422,'Attach signed supporting papers before requesting approval.');return $paper;
    }
    /** Stable custody allocation reserves the unreturned advance; spent amounts replace that commitment. */
    private static function budget(array $r,?array &$blocked=null,bool $strict=false): void
    {
        if(!$r['project_id'])return;
        $l=B::line((int)$r['budget_line_id'],B::PREFIX.'consume',true)??throw new HttpException(404,'Budget line outside your scope.');
        $b=B::find((int)$l['budget_id'],B::PREFIX.'consume',true);
        if(!$b || $b['status']!=='approved' || (int)$b['project_id']!==(int)$r['project_id'])throw new HttpException(409,'Advance must retain its approved project budget line.');
        $active=in_array($r['status'],['pending','open','partially_settled','settled'],true);
        $d=['source_type'=>'custody','source_id'=>$r['id'],'source_line'=>'0','committed_qty'=>'0.000','actual_qty'=>'0.000','committed_amount'=>$active?bcsub($r['amount'],$r['returned_amount'],2):'0.00','actual_amount'=>$active?$r['settled_amount']:'0.00'];
        try{if($strict)B::assertConsumptionFits((int)$r['budget_line_id'],$d);B::recordConsumption((int)$r['budget_line_id'],$d,'Reconcile employee advance commitment and approved expense receipts');B::clearBlockedAttempts((int)$r['budget_line_id'],$d,'Reconcile employee advance budget allocation');}
        catch(HttpException $e){if(str_starts_with($e->getMessage(),'Budget limit exceeded.'))$blocked=[(int)$r['budget_line_id'],$d];throw $e;}
    }
    public static function submit(int $id): int
    {
        $blocked=null;
        try{return self::tx(function()use($id,&$blocked){
            $r=self::find($id,'submit')??throw new HttpException(404,'Advance unavailable.');$a=self::parents($r,'submit',true);$r=self::find($id,'submit',true);
            if(!$r || $r['status']!=='draft')throw new HttpException(409,'Advance is already reviewed.');
            self::valid($r,$a,true);self::evidence('custody',$id);self::budget(array_replace($r,['status'=>'pending']),$blocked);
            $ap=Approval::request('custody_advance','custody',$id,$r['number'],['amount'=>$r['amount'],'reason'=>$r['purpose'],'url'=>route('custodies.show',['id'=>$id])]);
            self::state('custodies','custody',$r,['status'=>'pending','approval_id'=>$ap]);self::reindex($id);return $ap;
        });}catch(HttpException $e){if($blocked && !DB::pdo()->inTransaction())B::recordBlockedAttempt(...$blocked);throw $e;}
    }
    public static function decideAdvance(array $ap,bool $approved): void
    {
        self::tx(function()use($ap,$approved){
            $r=self::find((int)$ap['entity_id'],$approved?'approve':'view')??throw new HttpException(404,'Advance unavailable.');
            $a=self::parents($r,$approved?'approve':'view',$approved);$r=self::find((int)$r['id'],$approved?'approve':'view',true);
            if(!$r || $ap['type']!=='custody_advance' || $ap['entity_type']!=='custody' || $r['status']!=='pending' || (int)$r['approval_id']!==(int)$ap['id'])throw new HttpException(409,'Advance approval is stale.');
            if($approved){
                if(self::holderUser($r)===Auth::id())throw new HttpException(403,'The advance holder cannot approve their own advance.');
                self::valid($r,$a,true);self::evidence('custody',(int)$r['id']);
                if(!$r['funding_cheque_id'] && !$r['funding_income_account_id'])A::append($a,['date'=>$r['given_at'],'direction'=>'debit','amount'=>$r['amount'],'source_type'=>'custody_advance','source_id'=>$r['id'],'description'=>$r['number'].' · '.$r['purpose']]);
            }
            $d=['status'=>$approved?'open':'draft','posted_at'=>$approved?date('Y-m-d H:i:s'):null]; $blocked=null;self::budget(array_replace($r,$d),$blocked,$approved);self::state('custodies','custody',$r,$d);self::reindex((int)$r['id']);
        });
    }
    public static function validateFundingCheque(array $d): void {
        $c=\App\Modules\Cheques\ChequeRepository::find((int)$d['funding_cheque_id'])??throw new HttpException(422,'Funding cheque outside your scope.');$c=array_replace($c,DB::one('SELECT * FROM cheques WHERE id=? FOR UPDATE',[$c['id']]));
        $holder=!empty($d['party_id'])?DB::value('SELECT name FROM finance_parties WHERE id=?',[$d['party_id']]):DB::value('SELECT name FROM users WHERE id=?',[$d['user_id']]);
        if($c['direction']!=='issued' || $c['status']!=='cleared' || $c['pending_action'] || $c['account_id']!=$d['account_id'] || (int)$c['project_id']!==(int)$d['project_id'] || $c['counterparty']!==$holder || bccomp($c['amount'],$d['amount'],2)!==0 || $d['given_at']<$c['cleared_at'])throw new HttpException(422,'Funding must match the whole cleared issued cheque, holder, project, bank account and clearance date.');
        if(DB::value("SELECT id FROM payment_vouchers WHERE cheque_id=? AND deleted_at IS NULL AND status<>'reversed'",[$c['id']]) || DB::value('SELECT id FROM custodies WHERE active_funding_cheque=? AND id<>?',[$c['id'],$d['id']??0]))throw new HttpException(409,'This cleared cheque already funds a payment or custody.');
    }
    public static function holderUser(array $r): int {if(!empty($r['user_id']))return (int)$r['user_id'];return empty($r['party_id'])?0:(int)DB::value('SELECT e.user_id FROM finance_parties p JOIN employees e ON e.id=p.employee_id WHERE p.id=?',[$r['party_id']]);}
    public static function validateHolder(array $d): void {
        if((bool)($d['user_id']??0)===(bool)($d['party_id']??0))throw new HttpException(422,'Choose exactly one employee login or finance party as holder.');
        if(!empty($d['user_id']) && !DB::value('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL',[$d['user_id']]))throw new HttpException(422,'Choose an active employee login.');
        if(!empty($d['party_id']) && !DB::value('SELECT id FROM finance_parties WHERE id=? AND is_active=1 AND deleted_at IS NULL',[$d['party_id']]))throw new HttpException(422,'Choose an active finance party.');
    }
    private static function operationValid(array $r,array $d,int $except,bool $final): void {
        if($d['kind']==='funding_cancel'){if(empty($r['funding_cheque_id']) || bccomp($d['amount'],$r['amount'],2)!==0 || bccomp(self::remaining($r),$r['amount'],2)!==0)throw new HttpException(422,'Cancel the entire unused cheque-funded advance only. Reverse its other settlements first.');}
        if($d['kind']==='transfer'){$target=['user_id'=>$d['target_user_id'],'party_id'=>$d['target_party_id']];self::validateHolder($target);if((!empty($r['user_id']) && $r['user_id']==$target['user_id']) || (!empty($r['party_id']) && $r['party_id']==$target['party_id']) || (self::holderUser($r)>0 && self::holderUser($r)===self::holderUser($target)))throw new HttpException(422,'Choose a different holder.');if($uid=self::holderUser($target))\App\Modules\Employees\ClearanceRepository::lockUser($uid,true);}
        if(in_array($d['kind'],['loan','salary'],true)){$g=G::find((int)$d['gl_account_id']);if(!$g || !$g['is_active'] || !$g['allow_manual'] || ($d['kind']==='loan'?$g['type']!=='asset' || $g['subtype']==='bank_cash':$g['type']!=='liability'))throw new HttpException(422,'Choose an active loan asset account or salary payable liability account for this settlement.');}
        if($d['kind']==='vendor'){
            $b=\App\Modules\Payments\PaymentRepository::find('bills',(int)$d['vendor_bill_id'])??throw new HttpException(404,'Vendor bill outside your scope.');$b=\App\Modules\Payments\PaymentRepository::find('bills',(int)$b['id'],'view',true);
            if(!in_array($b['status'],['approved','partially_paid'],true) || $b['currency']!==$r['currency'] || (int)$b['project_id']!==(int)$r['project_id'] || $b['po_id'] || $d['date']<$b['date'])throw new HttpException(422,'Choose an approved matching vendor bill without a purchase order.');
            if($final){$used='0.00';foreach(DB::all("SELECT amount FROM payment_vouchers WHERE vendor_bill_id=? AND status IN('pending','posted') AND deleted_at IS NULL FOR UPDATE",[$b['id']]) as $x)$used=bcadd($used,$x['amount'],2);foreach(DB::all("SELECT amount FROM custody_settlements WHERE vendor_bill_id=? AND id<>? AND status IN('pending','posted') AND deleted_at IS NULL FOR UPDATE",[$b['id'],$except]) as $x)$used=bcadd($used,$x['amount'],2);if(bccomp(bcadd($used,$d['amount'],2),$b['total'],2)>0)throw new HttpException(409,'Custody settlement exceeds the unpaid vendor bill including pending payments.');}
        }
        if($d['kind']!=='expense' && ($d['expense_category'] || $d['department_id']))throw new HttpException(422,'Expense category and department apply only to expense receipts.');
        if(!in_array($d['kind'],['expense','loan','salary'],true) && $d['gl_account_id'])throw new HttpException(422,'This operation supplies its own posting account.');
    }
    private static function postOperation(array $r,array $s,bool $reverse): void {
        if($s['kind']==='funding_cancel'){if($reverse)self::validateFundingCheque($r);self::state('custodies','custody',$r,['funding_reversed_at'=>$reverse?null:date('Y-m-d H:i:s')],'Approved cheque funding cancellation or reversal');return;}
        if($s['kind']==='vendor')\App\Modules\Payments\PaymentRepository::reconcileBill((int)$s['vendor_bill_id']);
        if($s['kind']!=='transfer')return;
        $target=DB::one('SELECT * FROM custodies WHERE transfer_source_id=? FOR UPDATE',[$s['id']]);
        if($reverse){if(!$target)throw new HttpException(409,'Transferred advance is missing.');$pending=self::currentTotals((int)$target['id'],true);if(bccomp(bcadd($pending['expense'],$pending['return'],2),'0',2)>0)throw new HttpException(409,'Reverse the receiving holder settlements before reversing this transfer.');self::budget(array_replace($target,['status'=>'draft']));self::state('custodies','custody',$target,['status'=>'cancelled'],'Source custody transfer reversed');return;}
        if($target)throw new HttpException(409,'Transfer already created a receiving advance.');if(self::holderUser(['user_id'=>$s['target_user_id'],'party_id'=>$s['target_party_id']])===Auth::id())throw new HttpException(403,'The receiving holder cannot approve this transfer.');
        $d=['number'=>Numbering::next('custody'),'user_id'=>$s['target_user_id'],'party_id'=>$s['target_party_id'],'account_id'=>$r['account_id'],'project_id'=>$r['project_id'],'budget_line_id'=>$r['budget_line_id'],'given_at'=>$s['date'],'settle_by'=>max($r['settle_by'],$s['date']),'amount'=>$s['amount'],'currency'=>$r['currency'],'purpose'=>'Transfer from '.$r['number'].' · '.$s['description'],'status'=>'open','posted_at'=>date('Y-m-d H:i:s'),'approval_id'=>$s['approval_id'],'transfer_source_id'=>$s['id'],'created_by'=>Auth::id()];$id=DB::insert('custodies',$d);self::budget($d+['id'=>$id,'returned_amount'=>'0.00','settled_amount'=>'0.00']);Audit::created('custody',$id,$d);self::reindex($id);
    }
    public static function remaining(array $r): string {return in_array($r['status'],['draft','pending','cancelled'],true)?'0.00':bcsub(bcsub($r['amount'],$r['settled_amount'],2),$r['returned_amount'],2);}
    private static function currentTotals(int $id,bool $pending=false,int $except=0): array
    {
        $totals=['expense'=>'0.00','return'=>'0.00'];
        foreach(DB::all("SELECT kind,amount FROM custody_settlements WHERE custody_id=? AND id<>? AND deleted_at IS NULL AND status IN(".($pending?"'pending','posted'":"'posted'").") ORDER BY id FOR UPDATE",[$id,$except]) as $row)$totals[in_array($row['kind'],['expense','vendor'],true)?'expense':'return']=bcadd($totals[in_array($row['kind'],['expense','vendor'],true)?'expense':'return'],$row['amount'],2);
        return $totals;
    }
    private static function validSettlement(array $r,array $d,int $except=0,bool $final=false): void
    {
        if(!in_array($r['status'],['open','partially_settled'],true))throw new HttpException(409,'Only an open advance can accept a new settlement.');
        if($d['date']<$r['given_at'])throw new HttpException(422,'Settlement cannot precede the advance date.');
        if($d['kind']==='expense')G::costCentre($d+['project_id'=>$r['project_id']],true);
        self::operationValid($r,$d,$except,$final);
        if($r['project_id'] && $d['kind']==='expense'){$l=B::line((int)$r['budget_line_id'],B::PREFIX.'consume',true)??throw new HttpException(404,'Budget line outside your scope.');if($d['expense_category']!==$l['category'])throw new HttpException(422,'Expense category must match the advance budget line.');}
        if($final){$used=self::currentTotals((int)$r['id'],true,$except);if(bccomp(bcadd(bcadd($used['expense'],$used['return'],2),$d['amount'],2),$r['amount'],2)>0)throw new HttpException(409,'Posted or pending settlements already use the remaining advance.');}
    }
    public static function previewSettlement(int $id,array $in): void
    {
        $r=self::find($id,'settle')??throw new HttpException(404,'Advance outside settlement scope.');self::find($id,'import')??throw new HttpException(404,'Advance outside import scope.');
        self::validSettlement($r,self::input($in,true));
    }
    public static function saveSettlement(int $id,array $in,?int $child=null,string $reason=''): int
    {
        return self::tx(function()use($id,$in,$child,$reason){
            $r=self::find($id,'settle')??throw new HttpException(404,'Advance outside settlement scope.');self::parents($r,'settle');$r=self::find($id,'settle',true);$d=self::input($in,true);
            $old=$child?self::settlement($id,$child,'settle',true):null;if($child && !$old)throw new HttpException(404,'Settlement unavailable.');
            if($old){if($old['status']!=='draft' || $old['pending_action'])throw new HttpException(409,'Reviewed settlements are locked.');if($old['kind']!==$d['kind'])throw new HttpException(409,'Settlement type cannot change.');A::reason($reason);}
            self::validSettlement($r,$d);
            if(!$child){$d+=['custody_id'=>$id,'number'=>Numbering::next('custody_settlement'),'created_by'=>Auth::id()];$child=DB::insert('custody_settlements',$d);Audit::created('custody_settlement',$child,$d);}else self::state('custody_settlements','custody_settlement',$old,$d,$reason);
            self::reindexSettlement($child);return $child;
        });
    }
    public static function submitSettlement(int $id,int $child): int
    {
        return self::tx(function()use($id,$child){
            $r=self::find($id,'settle_submit')??throw new HttpException(404,'Advance outside submission scope.');self::parents($r,'settle_submit');$r=self::find($id,'settle_submit',true);
            $s=self::settlement($id,$child,'settle_submit',true)??throw new HttpException(404,'Settlement unavailable.');
            if($s['status']!=='draft' || $s['pending_action'])throw new HttpException(409,'Settlement already reviewed.');
            self::validSettlement($r,$s,$child,true);$paper=self::evidence('custody_settlement',$child);
            $ap=Approval::request('custody_settlement','custody_settlement',$child,$s['number'],['amount'=>$s['amount'],'reason'=>$s['description'],'url'=>route('custodies.settlements.show',['id'=>$id,'child'=>$child])]);
            self::state('custody_settlements','custody_settlement',$s,['status'=>'pending','pending_action'=>'post','approval_id'=>$ap,'reviewed_attachment_id'=>$paper]);return $ap;
        });
    }
    public static function reverseSettlement(int $id,int $child,string $reason): int
    {
        A::reason($reason);
        return self::tx(function()use($id,$child,$reason){
            $r=self::find($id,'settle_reverse')??throw new HttpException(404,'Advance unavailable.');self::parents($r,'settle_reverse');$r=self::find($id,'settle_reverse',true);
            $s=self::settlement($id,$child,'settle_reverse',true)??throw new HttpException(404,'Settlement unavailable.');
            if($s['status']!=='posted' || $s['pending_action'])throw new HttpException(409,'Only a posted settlement can request reversal.');
            $paper=self::evidence('custody_settlement',$child);if($paper<=(int)$s['reviewed_attachment_id'])throw new HttpException(422,'Attach fresh correction or cash repayment evidence first.');
            $ap=Approval::request('custody_settlement_reversal','custody_settlement',$child,t('Reverse settlement').' '.$s['number'],['amount'=>$s['amount'],'reason'=>$reason,'url'=>route('custodies.settlements.show',['id'=>$id,'child'=>$child])]);
            self::state('custody_settlements','custody_settlement',$s,['approval_id'=>$ap,'pending_action'=>'reverse','action_reason'=>$reason,'reviewed_attachment_id'=>$paper],$reason);return $ap;
        });
    }
    public static function decideSettlement(array $ap,bool $approved): void
    {
        self::tx(function()use($ap,$approved){
            $verb=$approved?'settle_approve':'view';$r=self::settlementParent((int)$ap['entity_id'],$verb)??throw new HttpException(404,'Advance unavailable.');
            $a=self::parents($r,$verb);$r=self::find((int)$r['id'],$verb,true);$s=self::settlement((int)$r['id'],(int)$ap['entity_id'],$verb,true);
            $reverse=($s['pending_action']??null)==='reverse';
            if($approved&&$reverse && self::holderUser($r))\App\Modules\Employees\ClearanceRepository::lockUser(self::holderUser($r),true);
            if(!$s || $ap['entity_type']!=='custody_settlement' || $ap['type']!==($reverse?'custody_settlement_reversal':'custody_settlement') || $s['status']!==($reverse?'posted':'pending') || (int)$s['approval_id']!==(int)$ap['id'])throw new HttpException(409,'Settlement approval is stale.');
            if($approved){
                if(self::holderUser($r)===Auth::id())throw new HttpException(403,'The advance holder cannot approve their own settlement.');
                self::evidence('custody_settlement',(int)$s['id']);
                if(!$reverse)self::validSettlement($r,$s,(int)$s['id'],true);
                if($s['kind']==='return'){
                    $a=A::usable((int)$r['account_id'],self::PREFIX.$verb);
                    A::append($a,['date'=>$reverse?date('Y-m-d'):$s['date'],'direction'=>$reverse?'debit':'credit','amount'=>$s['amount'],'source_type'=>$reverse?'custody_return_reversal':'custody_return','source_id'=>$s['id'],'description'=>$s['number'].' · '.($reverse?$s['action_reason']:$s['description'])]);
                }
            }
            $d=['status'=>$reverse?($approved?'reversed':'posted'):($approved?'posted':'draft'),'pending_action'=>null,'action_reason'=>null]+($approved?[$reverse?'reversed_at':'posted_at'=>date('Y-m-d H:i:s')]:[]);
            self::state('custody_settlements','custody_settlement',$s,$d);if($approved){self::reconcile($r);self::postOperation($r,$s,$reverse);}
        });
    }
    private static function reconcile(array $r): void
    {
        $used=self::currentTotals((int)$r['id']);$sum=bcadd($used['expense'],$used['return'],2);
        if(bccomp($sum,$r['amount'],2)>0)throw new HttpException(409,'Settlement history exceeds advance amount.');
        $d=['settled_amount'=>$used['expense'],'returned_amount'=>$used['return'],'status'=>bccomp($sum,$r['amount'],2)===0?'settled':(bccomp($sum,'0',2)>0?'partially_settled':'open')];
        self::budget(array_replace($r,$d));self::state('custodies','custody',$r,$d,'Reconcile approved expense receipts and cash returns');self::reindex((int)$r['id']);
    }
    public static function editable(int $id): bool {$r=self::find($id,'edit');return $r && $r['status']==='draft';}
    public static function canDocuments(string $entity,int $id): bool
    {
        if($entity==='custody')return self::editable($id);
        $r=self::settlementParent($id,'settle');if(!$r)return false;$s=self::settlement((int)$r['id'],$id,'settle');
        return $s && !$s['pending_action'] && in_array($s['status'],['draft','posted'],true);
    }
    public static function canDeleteDocuments(string $entity,int $id): bool
    {
        if($entity==='custody')return self::editable($id);
        $r=self::settlementParent($id,'settle');$s=$r?self::settlement((int)$r['id'],$id,'settle'):null;return $s && $s['status']==='draft';
    }
    public static function lockDocuments(string $entity,int $id): void
    {
        $r=$entity==='custody'?self::find($id,'edit'):self::settlementParent($id,'settle');if(!$r)throw new HttpException(404,'Advance unavailable.');
        self::parents($r,$entity==='custody'?'edit':'settle');$locked=self::find((int)$r['id'],$entity==='custody'?'edit':'settle',true);
        if($entity!=='custody')$locked=self::settlement((int)$r['id'],$id,'settle',true);
        if(!$locked || ($locked['pending_action']??null) || !in_array($locked['status'],$entity==='custody'?['draft']:['draft','posted'],true))throw new HttpException(409,'Pending or reviewed papers are locked.');
    }
    public static function delete(int $id,string $reason,?int $child=null): void
    {
        A::reason($reason);self::tx(function()use($id,$child,$reason){
            $verb=$child?'settle':'delete';$r=self::find($id,$verb)??throw new HttpException(404,'Advance unavailable.');self::parents($r,$verb);$r=self::find($id,$verb,true);
            $s=$child?(self::settlement($id,$child,$verb,true)??throw new HttpException(404,'Settlement unavailable.')):$r;
            if($s['status']!=='draft' || $s['approval_id'])throw new HttpException(409,'Reviewed records must remain in history.');
            if(!$child && DB::value('SELECT id FROM custody_settlements WHERE custody_id=? LIMIT 1',[$id]))throw new HttpException(409,'Advance has settlement history.');
            $entity=$child?'custody_settlement':'custody';self::state($child?'custody_settlements':'custodies',$entity,$s,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted($entity,(int)$s['id'],$s,$reason);
            Search::remove($entity,(int)$s['id']);if(!$child){if($r['project_id'])B::clearBlockedAttempts((int)$r['budget_line_id'],['source_type'=>'custody','source_id'=>$id,'source_line'=>'0'],$reason);Search::remove('custody',$id);}
        });
    }
    public static function settlements(int $id): array {self::find($id)??throw new HttpException(404,'Advance unavailable.');return DB::all('SELECT * FROM custody_settlements WHERE custody_id=? AND deleted_at IS NULL ORDER BY id',[$id]);}
    public static function ledgerReference(string $source,int $id): array
    {
        if($source==='custody_advance'){$r=self::find($id);return ['label'=>t('Employee advance'),'url'=>$r?route('custodies.show',['id'=>$id]):null];}
        $r=self::settlementParent($id);return ['label'=>t($source==='custody_return'?'Employee cash return':'Cash return reversal'),'url'=>$r?route('custodies.settlements.show',['id'=>$r['id'],'child'=>$id]):null];
    }
    public static function references(array $r): array
    {
        $out=[];
        if($r['project_id']){$p=P::find((int)$r['project_id']);$out['project']=$p?['label'=>$p['code'].' · '.$p['name'],'url'=>route('projects.show',['id'=>$p['id']])]:['label'=>t('Restricted project'),'url'=>null];}
        if($r['budget_line_id']){$l=B::line((int)$r['budget_line_id']);$out['budget']=$l?['label'=>$l['description'],'url'=>route('budgets.show',['id'=>$l['budget_id']])]:['label'=>t('Restricted budget line'),'url'=>null];}
        return $out;
    }
    public static function approvalSql(bool $child=false): string
    {
        [$q,$p]=self::scope();foreach($p as $v)$q=preg_replace('/\?/',(string)(int)$v,$q,1);
        return 'a.entity_id IN(SELECT '.($child?'s.id':'r.id').' FROM '.self::FROM.($child?' JOIN custody_settlements s ON s.custody_id=r.id':'')." WHERE r.deleted_at IS NULL AND ($q)".($child?' AND s.deleted_at IS NULL':'').')';
    }
    private static function searchRow(array $r): array {return [(int)$r['id'],$r['number'],$r['purpose'],t(self::STATUSES[$r['status']]),route('custodies.show',['id'=>$r['id']]),self::PREFIX.'view'];}
    public static function reindex(int $id): void {$r=DB::one('SELECT * FROM custodies WHERE id=?',[$id]);Search::index('custody',...self::searchRow($r));}
    private static function settlementSearchRow(array $s): array {return [(int)$s['id'],$s['number'],$s['description'],t(ucfirst($s['status'])),route('custodies.settlements.show',['id'=>$s['custody_id'],'child'=>$s['id']]),self::PREFIX.'view'];}
    private static function reindexSettlement(int $id): void {$s=DB::one('SELECT * FROM custody_settlements WHERE id=?',[$id]);Search::index('custody_settlement',...self::settlementSearchRow($s));}
    public static function searchRows(bool $child=false): array {return array_map(fn($r)=>$child?self::settlementSearchRow($r):self::searchRow($r),DB::all('SELECT * FROM '.($child?'custody_settlements':'custodies').' WHERE deleted_at IS NULL'));}
    public static function searchVisibility(bool $child=false): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT '.($child?'s.id':'r.id').' FROM '.self::FROM.($child?' JOIN custody_settlements s ON s.custody_id=r.id':'')." WHERE r.deleted_at IS NULL AND ($q)".($child?' AND s.deleted_at IS NULL':'').')',$p];}
    public static function deadlineRows(): array
    {
        [$q,$p]=self::scope();return array_map(fn($r)=>['key'=>'custody:'.$r['id'],'title'=>t('Advance settlement due').': '.$r['number'],'date'=>$r['settle_by'],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('custodies.show',['id'=>$r['id']])],DB::all('SELECT r.* FROM '.self::FROM." WHERE r.deleted_at IS NULL AND r.status IN('open','partially_settled') AND r.settle_by<=? AND ($q)",[date('Y-m-d',strtotime('+14 days')),...$p]));
    }
    public static function alarmItems(): array
    {
        $out=[];
        foreach(DB::all('SELECT r.*,a.custodian_user_id,a.created_by AS account_creator FROM '.self::FROM." WHERE r.deleted_at IS NULL AND r.status IN('open','partially_settled') AND r.settle_by<CURDATE()") as $r){
            $days=(int)(new \DateTimeImmutable($r['settle_by']))->diff(new \DateTimeImmutable(date('Y-m-d')))->format('%a');$to=[];
            foreach(Notify::usersWithPermission(self::PREFIX.'view') as $u)if(self::recipient($r,$u))$to[]=$u;
            if($to)$out[]=['key'=>$r['id'].':'.$r['settle_by'].':'.date('Y-m-d').':'.implode(',',$to),'title'=>t('Employee advance not settled').': '.$r['number'],'body'=>t('Settlement due date').': '.$r['settle_by'],'severity'=>$days>=(int)setting('alarms.custody_critical_after_days',7)?'critical':'warning','entity_type'=>'custody','entity_id'=>(int)$r['id'],'url'=>route('custodies.show',['id'=>$r['id']]),'recipients'=>$to];
        }
        return $out;
    }
    private static function recipient(array $r,int $uid): bool
    {
        foreach([self::PREFIX.'view','finance.view_balances'] as $key){
            $p=DB::one("SELECT ro.is_super,ro.slug,rp.scope AS role_scope,up.effect,up.scope AS override_scope FROM users u JOIN roles ro ON ro.id=u.role_id LEFT JOIN permissions p ON p.`key`=? AND p.is_active=1 LEFT JOIN role_permissions rp ON rp.permission_id=p.id AND rp.role_id=u.role_id LEFT JOIN user_permissions up ON up.permission_id=p.id AND up.user_id=u.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL",[$key,$uid]);
            if(!$p)return false;if($p['is_super'])continue;
            if(!in_array($p['slug'],['ceo','finance_manager','accountant'],true) && $uid!==(int)$r['user_id'])return false;
            if($p['effect']==='deny')return false;$scope=$p['effect']==='grant'?($p['override_scope']?:($p['role_scope']??'all')):$p['role_scope'];if(!$scope)return false;
            if($scope==='assigned' && $uid!==(int)$r['custodian_user_id'])return false;
            if(in_array($scope,['own','department'],true) && $uid!==(int)$r['account_creator'])return false;
        }
        return true;
    }
}
