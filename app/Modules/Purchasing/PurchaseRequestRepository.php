<?php
declare(strict_types=1);
namespace App\Modules\Purchasing;

use App\Core\{Approval, Audit, Auth, DB, HttpException, Numbering, Search, Validator};
use App\Modules\Technical\TechnicalRepository as T;
use App\Modules\Mto\MtoRepository as Mto;
use App\Modules\Materials\MaterialRepository as Material;
use App\Modules\Budgets\BudgetRepository as Budget;
use App\Modules\Inventory\{StockRepository as Stock, ReservationRepository as Reservation};

final class PurchaseRequestRepository
{
    public const PREFIX = 'purchases.pr.';
    public const STATUSES = ['draft'=>'Draft', 'checked'=>'Stock checked', 'pending'=>'Pending approval', 'approved'=>'Approved', 'cancelled'=>'Cancelled'];
    public static function scope(string $permission = '', string $alias = 'r'): array { return T::scope($permission ?: self::PREFIX.'view', $alias); }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$q,$p] = self::scope($permission);
        $sql = "SELECT r.*,s.number AS mto_number,m.revision,w.name AS warehouse FROM purchase_requests r JOIN projects p ON p.id=r.project_id JOIN mtos m ON m.id=r.mto_id JOIN mto_series s ON s.id=r.series_id LEFT JOIN warehouses w ON w.id=r.warehouse_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)";
        $r=DB::one($sql,[$id,...$p]);
        if ($r && $lock) {
            self::lockSource($r, false);
            $r=DB::one($sql.' FOR UPDATE',[$id,...$p]);
        }
        return $r;
    }
    private static function lockSource(array $r, bool $active): array
    {
        T::project((int)$r['project_id'], $active);
        DB::one('SELECT id FROM mto_series WHERE id=? FOR UPDATE',[$r['series_id']]);
        $m=DB::one('SELECT * FROM mtos WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['mto_id']]) ?? throw new HttpException(409,'Source MTO unavailable.');
        if ($active && (!$m['is_current'] || $m['status']!=='approved')) { throw new HttpException(409,'Use the current approved MTO. Cancel the previous request before changing its source revision.'); }
        return $m;
    }
    public static function editable(int $id): ?array
    {
        $r=self::find($id,self::PREFIX.'edit');
        return $r && in_array($r['status'],['draft','checked'],true) ? $r : null;
    }
    public static function fields(bool $options = false): array
    {
        $f=['mto_id'=>['label'=>'Current approved MTO','rules'=>'required|int|min_value:1'], 'date'=>['label'=>'Request date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')], 'notes'=>['label'=>'Request notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['mto_id']['options']=self::mtoOptions(); }
        return $f;
    }
    public static function mtoOptions(): array
    {
        [$q,$p]=Mto::scope();
        return array_column(DB::all("SELECT m.id,CONCAT(s.number,' · Rev ',m.revision) AS label FROM mtos m JOIN mto_series s ON s.id=m.series_id JOIN projects p ON p.id=m.project_id WHERE m.deleted_at IS NULL AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND m.is_current=1 AND m.status='approved' AND NOT EXISTS(SELECT 1 FROM purchase_requests pr WHERE pr.series_id=m.series_id AND pr.deleted_at IS NULL AND pr.status<>'cancelled') AND (".str_replace('r.','m.',$q).') ORDER BY s.number',$p),'label','id');
    }
    private static function validate(array $in, array $fields): array
    {
        foreach (['status','number','project_id','series_id','warehouse_id','checked_by','checked_at','approval_id','approved_at','cancelled_at','stock_qty','ordering_qty','estimated_amount','material_id','mto_item_id','mto_qty','unit','description','required_date'] as $k) {
            if (array_key_exists($k,$in)) { throw new HttpException(422,'Source, calculated and workflow fields are server controlled.'); }
        }
        [$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],$fields));
        if ($e) { throw new HttpException(422,implode(' ',$e)); }
        return $d;
    }
    public static function create(array $in): int
    {
        if (!can(self::PREFIX.'create')) { throw new HttpException(403,'Request creation permission required.'); }
        $d=self::validate($in,self::fields());
        if ($d['date']>date('Y-m-d')) { throw new HttpException(422,'Future request dates are not allowed.'); }
        return DB::transaction(function() use ($d) {
            $m=Mto::find((int)$d['mto_id'],'',true) ?? throw new HttpException(404,'MTO outside your scope.');
            T::canCreate((int)$m['project_id'],self::PREFIX.'create');
            if (!$m['is_current'] || $m['status']!=='approved') { throw new HttpException(409,'Use the current approved MTO.'); }
            if (DB::one("SELECT id FROM purchase_requests WHERE series_id=? AND status<>'cancelled' AND deleted_at IS NULL FOR UPDATE",[$m['series_id']])) { throw new HttpException(409,'This MTO already has an active purchase request.'); }
            $lines=DB::all('SELECT * FROM mto_items WHERE mto_id=? AND material_id IS NOT NULL AND deleted_at IS NULL ORDER BY line_no FOR UPDATE',[$m['id']]);
            if (!$lines) { throw new HttpException(422,'The MTO needs linked material lines.'); }
            $number=Numbering::next('pr');
            if (mb_strlen($number)>100) { throw new HttpException(422,'Request number exceeds 100 characters.'); }
            try { $id=DB::insert('purchase_requests',$d+['number'=>$number,'project_id'=>$m['project_id'],'series_id'=>$m['series_id'],'created_by'=>Auth::id()]); }
            catch (\PDOException $e) { if (($e->errorInfo[1]??0)===1062) { throw new HttpException(409,'Request identity already exists. Check numbering settings.'); } throw $e; }
            Audit::created('purchase_request',$id,$d+['number'=>$number,'project_id'=>$m['project_id']]);
            foreach ($lines as $l) {
                $material=Material::find((int)$l['material_id']);
                if (!$material || !$material['is_active']) { throw new HttpException(422,'Every requested material must be accessible and active.'); }
                $budget=$l['budget_line_id'] ? Budget::line((int)$l['budget_line_id']) : null;
                $data=['request_id'=>$id,'mto_item_id'=>$l['id'],'material_id'=>$l['material_id'],'line_no'=>$l['line_no'],'description'=>$l['description'],'unit'=>$l['unit'],'mto_qty'=>$l['qty'],'requested_qty'=>$l['qty'],'required_date'=>$l['required_date'],'budget_line_id'=>$budget ? $budget['id'] : null,'created_by'=>Auth::id()];
                $line=DB::insert('purchase_request_items',$data); Audit::created('purchase_request_item',$line,$data);
            }
            self::reindex($id); return $id;
        });
    }
    private static function mutable(array $r): void
    {
        if (!in_array($r['status'],['draft','checked'],true)) { throw new HttpException(409,'Only draft or stock-checked requests can change.'); }
        self::lockSource($r,true);
    }
    private static function state(array $r,string $status,array $extra=[],?string $reason=null): void
    {
        $d=['status'=>$status,'updated_by'=>Auth::id()]+$extra;
        DB::update('purchase_requests',$d,'id=?',[$r['id']]); Audit::updated('purchase_request',(int)$r['id'],$r,$d,$reason); self::reindex((int)$r['id']);
    }
    private static function invalidate(array $r,string $reason): void
    {
        self::state($r,'draft',['checked_by'=>null,'checked_at'=>null],$reason);
        foreach (self::rawLines((int)$r['id'],true) as $l) {
            if (bccomp($l['stock_qty'],'0',3)!==0 || bccomp($l['ordering_qty'],'0',3)!==0) {
                $d=['stock_qty'=>'0','ordering_qty'=>'0','updated_by'=>Auth::id()]; DB::update('purchase_request_items',$d,'id=?',[$l['id']]); Audit::updated('purchase_request_item',(int)$l['id'],$l,$d,$reason);
            }
        }
    }
    public static function update(int $id,array $in,string $reason): void
    {
        Stock::reason($reason);
        $d=self::validate($in,array_diff_key(self::fields(),['mto_id'=>true]));
        if (isset($in['mto_id'])) { throw new HttpException(422,'Request source is fixed.'); }
        if ($d['date']>date('Y-m-d')) { throw new HttpException(422,'Future request dates are not allowed.'); }
        DB::transaction(function() use ($id,$d,$reason) {
            $r=self::find($id,self::PREFIX.'edit',true) ?? throw new HttpException(404,'Request not found.'); self::mutable($r);
            DB::update('purchase_requests',$d,'id=?',[$id]); Audit::updated('purchase_request',$id,$r,$d,$reason); self::invalidate($r,$reason);
        });
    }
    public static function rawLines(int $id,bool $lock=false): array { return DB::all('SELECT * FROM purchase_request_items WHERE request_id=? AND deleted_at IS NULL ORDER BY line_no'.($lock?' FOR UPDATE':''),[$id]); }
    public static function lines(int $id): array
    {
        self::find($id) ?? throw new HttpException(404,'Request not found.');
        return array_map(fn($l)=>can(self::PREFIX.'view_costs')?$l:array_diff_key($l,['estimated_unit_cost'=>true,'estimated_amount'=>true]),self::rawLines($id));
    }
    public static function line(int $id,int $line): array
    {
        foreach (self::lines($id) as $l) { if ((int)$l['id']===$line) { return $l; } }
        throw new HttpException(404,'Request line not found.');
    }
    public static function budgetOptions(array $r,array $l): array
    {
        $b=Budget::forProject((int)$r['project_id']); if (!$b || $b['status']!=='approved') { return []; }
        return array_column(array_map(fn($bl)=>$bl+['label'=>'#'.$bl['id'].' · '.$bl['description']],array_filter(Budget::lines((int)$b['id']),fn($bl)=>$bl['unit']===$l['unit'] && (!$bl['material_id'] || (int)$bl['material_id']===(int)$l['material_id']))),'label','id');
    }
    public static function lineFields(?array $r=null,?array $l=null,bool $all=false): array
    {
        $f=['requested_qty'=>['label'=>'Requested quantity (stock unit)','rules'=>'required|decimal|min_value:0|max_value:99999999999.999','type'=>'number','step'=>'0.001','help'=>'Use zero to exclude a copied MTO line.'], 'budget_line_id'=>['label'=>'Approved budget line','rules'=>'nullable|int|min_value:1'], 'estimated_unit_cost'=>['label'=>'Estimated cost per stock unit (budget basis)','rules'=>'nullable|decimal|min_value:0|max_value:9999999999999.99','type'=>'number','step'=>'0.01','help'=>'Use the same costing basis as the approved budget, including any applicable tax. Covers both stocked and purchased quantities.']];
        if ($r && $l) { $f['budget_line_id']['options']=self::budgetOptions($r,$l); }
        if (!$all && !can(self::PREFIX.'view_costs')) { unset($f['estimated_unit_cost']); }
        return $f;
    }
    public static function previewLine(int $id,int $line,array $in,string $reason): void
    {
        Stock::reason($reason);
        $r=self::editable($id) ?? throw new HttpException(409,'Request locked.');
        $l=self::line($id,$line);
        if (!can(self::PREFIX.'view_costs') && isset($in['estimated_unit_cost']) && $in['estimated_unit_cost']!=='') { throw new HttpException(403,'Request cost permission required.'); }
        $d=self::validate($in,self::lineFields()); $qty=Stock::qty($d['requested_qty'],true);
        if (bccomp($qty,$l['mto_qty'],3)>0) { throw new HttpException(422,'Requested quantity exceeds approved MTO demand.'); }
        $cost=can(self::PREFIX.'view_costs')?Stock::cost($d['estimated_unit_cost']??null):null;
        self::amount($qty,$cost);
        if ($d['budget_line_id']) { self::budgetLine($r,$l,(int)$d['budget_line_id'],'view'); }
    }
    private static function clearBlocks(array $r,array $l,string $reason): void
    {
        if (!$l['budget_line_id']) { return; }
        foreach (DB::all('SELECT proposal_json FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL',[$l['budget_line_id']]) as $block) {
            $proposal=json_decode($block['proposal_json'],true);
            if (($proposal['source_type']??'')==='pr' && (int)($proposal['source_id']??0)===(int)$r['id'] && ($proposal['source_line']??'')===(string)$l['id']) {
                Budget::clearBlockedAttempts((int)$l['budget_line_id'],['source_type'=>'pr','source_id'=>$r['id'],'source_line'=>(string)$l['id']],$reason); break;
            }
        }
    }
    public static function updateLine(int $id,int $line,array $in,string $reason): void
    {
        Stock::reason($reason);
        DB::transaction(function() use ($id,$line,$in,$reason) {
            $r=self::find($id,self::PREFIX.'edit',true) ?? throw new HttpException(404,'Request not found.'); self::mutable($r);
            $l=DB::one('SELECT * FROM purchase_request_items WHERE id=? AND request_id=? AND deleted_at IS NULL FOR UPDATE',[$line,$id]) ?? throw new HttpException(404,'Line not found.');
            if (!can(self::PREFIX.'view_costs') && isset($in['estimated_unit_cost']) && $in['estimated_unit_cost']!=='') { throw new HttpException(403,'Request cost permission required.'); }
            $d=self::validate($in,self::lineFields()); $d['requested_qty']=Stock::qty($d['requested_qty'],true);
            if (bccomp($d['requested_qty'],$l['mto_qty'],3)>0) { throw new HttpException(422,'Requested quantity exceeds approved MTO demand.'); }
            $d['estimated_unit_cost']=can(self::PREFIX.'view_costs')?Stock::cost($d['estimated_unit_cost']??null):$l['estimated_unit_cost'];
            $d['estimated_amount']=self::amount($d['requested_qty'],$d['estimated_unit_cost']);
            if ($d['budget_line_id']) { self::budgetLine($r,$l,(int)$d['budget_line_id'],'view'); }
            self::clearBlocks($r,$l,$reason);
            DB::update('purchase_request_items',$d+['updated_by'=>Auth::id()],'id=?',[$line]); Audit::updated('purchase_request_item',$line,$l,$d,$reason); self::invalidate($r,$reason);
        });
    }
    private static function amount(string $qty,?string $cost): ?string
    {
        if ($cost===null) { return null; }
        $amount=bcadd(bcmul($qty,$cost,8),'0.005',2);
        if (bccomp($amount,'9999999999999.99',2)>0) { throw new HttpException(422,'Estimated amount exceeds supported precision.'); }
        return $amount;
    }
    private static function budgetLine(array $r,array $l,int $id,string $verb): array
    {
        $bl=Budget::line($id,Budget::PREFIX.$verb,true) ?? throw new HttpException(404,'Budget line outside your scope.');
        $b=Budget::find((int)$bl['budget_id'],Budget::PREFIX.$verb,true);
        if ($b['status']!=='approved' || (int)$b['project_id']!==(int)$r['project_id'] || $bl['unit']!==$l['unit'] || ($bl['material_id'] && (int)$bl['material_id']!==(int)$l['material_id'])) { throw new HttpException(422,'Choose a matching approved budget line in this project and stock unit.'); }
        return $bl;
    }
    public static function stockPreview(int $id,int $warehouse): array
    {
        $r=self::find($id,self::PREFIX.'check') ?? throw new HttpException(404,'Request not found.'); Stock::warehouse($warehouse);
        Mto::find((int)$r['mto_id']) ?? throw new HttpException(404,'MTO outside your scope.');
        $out=[];
        foreach (self::lines($id) as $l) {
            Material::find((int)$l['material_id']) ?? throw new HttpException(404,'Material outside your scope.');
            $b=DB::one('SELECT on_hand,reserved,available FROM stock_balances WHERE material_id=? AND warehouse_id=?',[$l['material_id'],$warehouse]) ?? ['on_hand'=>'0.000','reserved'=>'0.000','available'=>'0.000'];
            $own=DB::value('SELECT qty FROM stock_reservations WHERE mto_item_id=? AND warehouse_id=?',[$l['mto_item_id'],$warehouse]) ?? '0.000';
            $possible=bcadd($b['available'],$own,3); $suggest=bccomp($possible,$l['requested_qty'],3)>0?$l['requested_qty']:$possible;
            $out[]=$l+['available'=>$b['available'],'already_reserved'=>$own,'suggested_stock_qty'=>$suggest];
        }
        return $out;
    }
    public static function checkStock(int $id,int $warehouse,array $coverage,string $reason): void
    {
        Stock::reason($reason);
        DB::transaction(function() use ($id,$warehouse,$coverage,$reason) {
            $r=self::find($id,self::PREFIX.'check',true) ?? throw new HttpException(404,'Request not found.'); self::mutable($r);
            Mto::find((int)$r['mto_id']) ?? throw new HttpException(404,'MTO outside your scope.');
            Stock::warehouse($warehouse,'inventory.view',true);
            $lines=self::rawLines($id,true); $ids=array_map(fn($l)=>(string)$l['id'],$lines);
            if (array_diff(array_map('strval',array_keys($coverage)),$ids) || count($coverage)!==count($lines)) { throw new HttpException(422,'Provide stock coverage for every request line.'); }
            // Unfreeze prior check within this transaction; rollback restores it if any line fails.
            self::state($r,'draft',[], $reason);
            foreach ($lines as $l) {
                $qty=Stock::qty($coverage[$l['id']]??'',true);
                if (bccomp($qty,$l['requested_qty'],3)>0) { throw new HttpException(422,'Stock coverage exceeds requested quantity.'); }
                if (DB::one('SELECT id FROM stock_reservations WHERE mto_item_id=? AND warehouse_id<>? AND qty>0 FOR UPDATE',[$l['mto_item_id'],$warehouse])) { throw new HttpException(409,'Reconcile existing MTO allocations in other warehouses before checking this warehouse.'); }
                Reservation::set((int)$l['mto_item_id'],$warehouse,$qty,$reason);
                $d=['stock_qty'=>$qty,'ordering_qty'=>bcsub($l['requested_qty'],$qty,3),'updated_by'=>Auth::id()];
                DB::update('purchase_request_items',$d,'id=?',[$l['id']]); Audit::updated('purchase_request_item',(int)$l['id'],$l,$d,$reason);
            }
            self::state($r,'checked',['warehouse_id'=>$warehouse,'checked_by'=>Auth::id(),'checked_at'=>date('Y-m-d H:i:s')],$reason);
        });
    }
    public static function reservationLocked(int $mtoLine): bool { return (bool)DB::value("SELECT r.id FROM purchase_requests r JOIN purchase_request_items l ON l.request_id=r.id WHERE l.mto_item_id=? AND l.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status IN('checked','pending','approved') LIMIT 1",[$mtoLine]); }
    /** Called under the MTO/project lock by the stock service, including manual release. */
    public static function guardReservation(int $mtoLine,int $warehouse,string $qty): void
    {
        $rows=DB::all("SELECT l.id,r.warehouse_id,l.stock_qty FROM purchase_request_items l JOIN purchase_requests r ON r.id=l.request_id WHERE l.mto_item_id=? AND l.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status IN('checked','pending','approved') FOR UPDATE",[$mtoLine]);
        foreach ($rows as $r) {
            if (((int)$r['warehouse_id']===$warehouse && bccomp($qty,bcsub($r['stock_qty'],\App\Modules\StoreIssues\IssueBudgetRepository::reservedIssued((int)$r['id']),3),3)!==0) || ((int)$r['warehouse_id']!==$warehouse && bccomp($qty,'0',3)>0)) { throw new HttpException(409,'A stock-checked purchase request locks this allocation. Reopen its stock check or cancel the request first.'); }
        }
    }
    private static function validateCoverage(array $r,array $lines,bool $scoped=true): void
    {
        if ($scoped) { Stock::warehouse((int)$r['warehouse_id'],'inventory.view',true); }
        else { DB::one('SELECT id FROM warehouses WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['warehouse_id']]) ?? throw new HttpException(409,'Checked warehouse unavailable.'); }
        foreach ($lines as $l) {
            $reservations=DB::all('SELECT warehouse_id,qty FROM stock_reservations WHERE mto_item_id=? FOR UPDATE',[$l['mto_item_id']]); $qty='0.000';
            foreach ($reservations as $sr) { if ((int)$sr['warehouse_id']!==(int)$r['warehouse_id'] && bccomp($sr['qty'],'0',3)>0) { throw new HttpException(409,'Stock check is stale.'); } if ((int)$sr['warehouse_id']===(int)$r['warehouse_id']) { $qty=$sr['qty']; } }
            if (bccomp($qty,$l['stock_qty'],3)!==0 || bccomp(bcadd($l['stock_qty'],$l['ordering_qty'],3),$l['requested_qty'],3)!==0) { throw new HttpException(409,'Stock check is stale.'); }
        }
    }
    private static function allocation(int $id,array $l): array { return ['source_type'=>'pr','source_id'=>$id,'source_line'=>(string)$l['id'],'committed_qty'=>$l['requested_qty'],'committed_amount'=>$l['estimated_amount'],'actual_qty'=>'0','actual_amount'=>'0']; }
    public static function submit(int $id): int
    {
        $blocked=null;
        try {
            return DB::transaction(function() use ($id,&$blocked) {
                $r=self::find($id,self::PREFIX.'submit',true) ?? throw new HttpException(404,'Request not found.');
                if ($r['status']!=='checked') { throw new HttpException(409,'Complete the warehouse stock check first.'); }
                self::lockSource($r,true); Mto::find((int)$r['mto_id']) ?? throw new HttpException(404,'MTO outside your scope.');
                $lines=self::rawLines($id,true); self::validateCoverage($r,$lines);
                if (!array_filter($lines,fn($l)=>bccomp($l['requested_qty'],'0',3)>0)) { throw new HttpException(422,'Request a positive material quantity.'); }
                foreach ((array)setting('purchases.pr.required_documents',['document']) as $category) { if (!is_string($category) || !DB::one('SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND category=? AND deleted_at IS NULL FOR UPDATE',['purchase_request',$id,$category])) { throw new HttpException(422,'Attach required purchase request evidence first.'); } }
                foreach ($lines as $l) {
                    if (bccomp($l['requested_qty'],'0',3)===0) { continue; }
                    if (!$l['budget_line_id'] || $l['estimated_unit_cost']===null || $l['estimated_amount']===null) { throw new HttpException(422,'Every requested line needs an approved budget allocation and cost estimate.'); }
                    Material::find((int)$l['material_id']) ?? throw new HttpException(404,'Material outside your scope.');
                    DB::one('SELECT id FROM materials WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE',[$l['material_id']]) ?? throw new HttpException(422,'Material unavailable.');
                    if ($l['unit']!==DB::value('SELECT u.code FROM units u JOIN materials m ON m.unit_id=u.id WHERE m.id=?',[$l['material_id']])) { throw new HttpException(409,'Request stock unit is stale.'); }
                    self::budgetLine($r,$l,(int)$l['budget_line_id'],'consume'); $allocation=self::allocation($id,$l);
                    try { Budget::recordConsumption((int)$l['budget_line_id'],$allocation,'Submit purchase request for supply chain review'); }
                    catch (HttpException $e) { if ($e->status===409 && str_starts_with($e->getMessage(),'Budget limit exceeded.')) { $blocked=[(int)$l['budget_line_id'],$allocation]; } throw $e; }
                }
                $a=Approval::request('purchase_request','purchase_request',$id,$r['number'],['url'=>route('purchase_requests.show',['id'=>$id])]);
                self::state($r,'pending',['approval_id'=>$a]); return $a;
            });
        } catch (HttpException $e) { if ($blocked && !DB::pdo()->inTransaction()) { Budget::recordBlockedAttempt(...$blocked); } throw $e; }
    }
    private static function releaseBudgets(array $r,string $reason): void
    {
        foreach (self::rawLines((int)$r['id'],true) as $l) {
            $source=['source_type'=>'pr','source_id'=>$r['id'],'source_line'=>(string)$l['id']];
            $candidate=DB::one('SELECT * FROM budget_consumption WHERE source_type=? AND source_id=? AND source_line=? AND deleted_at IS NULL',array_values($source));
            if ($candidate) { self::budgetLine($r,$l,(int)$candidate['budget_line_id'],'consume'); }
            $c=$candidate ? DB::one('SELECT * FROM budget_consumption WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$candidate['id']]) : null;
            if ($c) { if (bccomp($c['actual_qty'],'0',3)>0 || bccomp($c['actual_amount'],'0',2)>0) { throw new HttpException(409,'Fulfilled allocations cannot be cancelled.'); } Budget::releaseConsumption((int)$c['id'],$reason); }
            self::clearBlocks($r,$l,$reason);
        }
    }
    public static function decide(array $a,bool $approved): void
    {
        $seed=DB::one('SELECT * FROM purchase_requests WHERE id=? AND deleted_at IS NULL',[$a['entity_id']]) ?? throw new HttpException(409,'Request no longer exists.'); self::lockSource($seed,$approved);
        $r=DB::one('SELECT * FROM purchase_requests WHERE id=? FOR UPDATE',[$seed['id']]);
        if ($a['entity_type']!=='purchase_request' || $a['type']!=='purchase_request' || $r['status']!=='pending' || (int)$r['approval_id']!==(int)$a['id']) { throw new HttpException(409,'Request approval is stale.'); }
        if ($approved) {
            // Approval authority is global; it grants no direct request, stock or budget access.
            $lines=self::rawLines((int)$r['id'],true); self::validateCoverage($r,$lines,false);
            foreach ($lines as $l) {
                if (bccomp($l['requested_qty'],'0',3)===0) { continue; }
                $material=DB::one('SELECT m.id,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.id=? AND m.is_active=1 AND m.deleted_at IS NULL FOR UPDATE',[$l['material_id']]);
                if (!$material || $material['unit']!==$l['unit']) { throw new HttpException(409,'Requested material or stock unit is no longer available.'); }
                $bl=self::budgetLine($r,$l,(int)$l['budget_line_id'],'consume'); $limits=Budget::limits($bl); $usage=Budget::usage((int)$bl['id']); $threshold=(string)max(1,min(100,(int)setting('budget.block_at_pct',100)));
                foreach (['qty'=>3,'amount'=>2] as $dimension=>$scale) { if (bccomp(bcmul($usage[$dimension],'100',$scale),bcmul($limits[$dimension],$threshold,$scale),$scale)>0) { throw new HttpException(409,'Budget limit exceeded. Request an approved budget extension before approving.'); } }
                $c=DB::one("SELECT * FROM budget_consumption WHERE source_type='pr' AND source_id=? AND source_line=? AND deleted_at IS NULL FOR UPDATE",[$r['id'],(string)$l['id']]);
                if (!$c || (int)$c['budget_line_id']!==(int)$l['budget_line_id'] || bccomp($c['committed_qty'],$l['requested_qty'],3)!==0 || bccomp($c['committed_amount'],$l['estimated_amount'],2)!==0) { throw new HttpException(409,'Budget commitment is stale.'); }
            }
            self::state($r,'approved',['approved_at'=>date('Y-m-d H:i:s')],$a['decision_note']??null);
        } else {
            self::releaseBudgets($r,$a['decision_note'] ?: 'Withdraw purchase request and release commitments');
            self::state($r,'checked',[],$a['decision_note']??null);
        }
    }
    public static function cancel(int $id,string $reason): void
    {
        Stock::reason($reason);
        DB::transaction(function() use ($id,$reason) {
            $r=self::find($id,self::PREFIX.'cancel',true) ?? throw new HttpException(404,'Request not found.');
            if ($r['status']==='cancelled') { return; }
            if ($r['status']==='pending') { throw new HttpException(409,'Withdraw the pending approval first.'); }
            \App\Modules\Sourcing\RfqRepository::guardRequestCancellation($id);
            \App\Modules\Orders\PurchaseOrderRepository::guardRequest($id);
            \App\Modules\Indents\IndentRepository::guardRequest($id);
            T::referenceGuard('purchase_requests',$id,['purchase_request_items','rfqs','purchase_orders','material_indents']); self::releaseBudgets($r,$reason);
            self::state($r,'cancelled',['cancelled_at'=>date('Y-m-d H:i:s')],$reason);
        });
    }
    public static function delete(int $id,string $reason): void
    {
        Stock::reason($reason);
        DB::transaction(function() use ($id,$reason) {
            $r=self::find($id,self::PREFIX.'delete',true) ?? throw new HttpException(404,'Request not found.');
            if ($r['status']!=='draft' || $r['approval_id']) { throw new HttpException(409,'Only unused drafts can be deleted. Cancel reviewed requests instead.'); }
            \App\Modules\Sourcing\RfqRepository::guardRequestCancellation($id);
            \App\Modules\Orders\PurchaseOrderRepository::guardRequest($id);
            \App\Modules\Indents\IndentRepository::guardRequest($id);
            T::referenceGuard('purchase_requests',$id,['purchase_request_items','rfqs','purchase_orders','material_indents']); self::releaseBudgets($r,$reason);
            foreach (self::rawLines($id,true) as $l) { DB::update('purchase_request_items',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$l['id']]); Audit::deleted('purchase_request_item',(int)$l['id'],$l,$reason); }
            DB::update('purchase_requests',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('purchase_request',$id,$r,$reason); Search::remove('purchase_request',$id);
        });
    }
    public static function resolve(string $number): ?int { $r=DB::one('SELECT id FROM purchase_requests WHERE number=? AND deleted_at IS NULL',[$number]); return $r && self::find((int)$r['id'],self::PREFIX.'edit') ? (int)$r['id'] : null; }
    public static function searchRows(): array { return array_map(fn($r)=>[(int)$r['id'],$r['number'],$r['notes']??'',t(self::STATUSES[$r['status']]),route('purchase_requests.show',['id'=>$r['id']]),self::PREFIX.'view'],DB::all('SELECT * FROM purchase_requests WHERE deleted_at IS NULL')); }
    public static function reindex(int $id): void { $r=DB::one('SELECT * FROM purchase_requests WHERE id=?',[$id]); if ($r) { Search::index('purchase_request',$id,$r['number'],$r['notes']??'',t(self::STATUSES[$r['status']]),route('purchase_requests.show',['id'=>$id]),self::PREFIX.'view'); } }
    public static function searchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN(SELECT r.id FROM purchase_requests r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p]; }
    public static function lockDocuments(int $id): void { $r=self::find($id,self::PREFIX.'edit',true) ?? throw new HttpException(404,'Request not found.'); self::mutable($r); }
}
