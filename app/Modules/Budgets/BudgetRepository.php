<?php
declare(strict_types=1);
namespace App\Modules\Budgets;
use App\Core\{Approval, Audit, Auth, DB, HttpException, Permission, Search, Validator};
use App\Modules\Projects\ProjectRepository;
use App\Modules\Materials\MaterialRepository;

final class BudgetRepository
{
    public const PREFIX='projects.budget.';
    public const STATUSES=['draft'=>'Draft','pending'=>'Pending approval','approved'=>'Approved','rejected'=>'Rejected'];
    public const CATEGORIES=['aluminium','glass','accessories','cladding','steel','labour','transport','installation','overhead'];
    public static function scope(string $permission = '', string $alias = 'b'): array
    {
        $permission=$permission ?: self::PREFIX . 'view';
        if (Permission::scope($permission)==='assigned') {
            [$s,$p]=ProjectRepository::scope($permission,'bp');
            return ["EXISTS (SELECT 1 FROM projects bp WHERE bp.id=$alias.project_id AND bp.deleted_at IS NULL AND ($s))",$p];
        }
        return Permission::scopeSql($permission,['owner'=>"$alias.created_by"]);
    }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$s,$p]=self::scope($permission);
        return DB::one("SELECT b.* FROM project_budgets b WHERE b.id=? AND b.deleted_at IS NULL AND ($s)" . ($lock ? ' FOR UPDATE' : ''),[$id,...$p]);
    }
    public static function forProject(int $project): ?array
    {
        [$s,$p]=self::scope(); return DB::one("SELECT b.* FROM project_budgets b WHERE b.project_id=? AND b.deleted_at IS NULL AND ($s)",[$project,...$p]);
    }
    public static function editable(int $id): ?array { $b=self::find($id,self::PREFIX . 'edit'); return $b && $b['status']==='draft' ? $b : null; }
    public static function fields(bool $options = false): array
    {
        $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'],'notes'=>['label'=>'Budget notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['project_id']['options']=ProjectRepository::options(); } return $f;
    }
    public static function projectLabel(array $b): string
    {
        $p=ProjectRepository::find((int)$b['project_id']); return $p ? $p['code'] . ' · ' . $p['name'] : t('Restricted project');
    }
    public static function projectNameSql(): string
    {
        [$s,$p]=ProjectRepository::scope('projects.view','bp'); foreach ($p as $v) { $s=preg_replace('/\?/',(string)(int)$v,$s,1); }
        return "(SELECT CONCAT(bp.code,' · ',bp.name) FROM projects bp WHERE bp.id=b.project_id AND bp.deleted_at IS NULL AND ($s))";
    }
    public static function materialOptions(): array
    {
        [$s,$p]=MaterialRepository::scope('materials.view','m');
        return array_column(DB::all("SELECT m.id, CONCAT(m.code,' · ',m.name) AS label FROM materials m WHERE m.deleted_at IS NULL AND m.is_active=1 AND ($s) ORDER BY m.code",$p),'label','id');
    }
    public static function materialNameSql(): string
    {
        [$s,$p]=MaterialRepository::scope('materials.view','m'); foreach ($p as $v) { $s=preg_replace('/\?/',(string)(int)$v,$s,1); }
        return "(SELECT CONCAT(m.code,' · ',m.name) FROM materials m WHERE m.id=l.material_id AND m.deleted_at IS NULL AND ($s))";
    }
    public static function categories(): array
    {
        $values=array_filter((array)setting('budget.categories',self::CATEGORIES),fn($v)=>is_string($v) && trim($v)!=='' && mb_strlen($v)<=60);
        $options=[]; foreach ($values as $v) { $options[$v]=t($v); } return $options;
    }
    private static function decimal(string $label, int $places, bool $required = true): array
    {
        return ['label'=>$label,'rules'=>($required ? 'required' : 'nullable') . '|decimal|min_value:0|max_value:' . ($places===2 ? '9999999999999.99' : '99999999999.999'),'precision'=>$places,'type'=>'number','min'=>0,'step'=>$places===2 ? '0.01' : '0.001'];
    }
    public static function lineFields(bool $options = false): array
    {
        $f=['category'=>['label'=>'Budget category','rules'=>'required|string|max:60'], 'material_id'=>['label'=>'Material (optional)','rules'=>'nullable|int|min_value:1'],
            'description'=>['label'=>'Description','rules'=>'required|string|max:2000','textarea'=>true], 'qty'=>self::decimal('Original quantity',3),
            'unit'=>['label'=>'Unit','rules'=>'required|string|max:30'], 'weight_kg'=>self::decimal('Estimated weight (kg)',3,false), 'amount'=>self::decimal('Original amount',2),
            'warn_pct'=>['label'=>'Warning threshold (%)','rules'=>'required|decimal|min_value:1|max_value:100','precision'=>2,'type'=>'number','step'=>'0.01','min'=>1,'max'=>100,'default'=>80]];
        if ($options) { $f['category']['options']=self::categories(); $f['material_id']['options']=self::materialOptions(); $f['warn_pct']['default']=setting('budget.warn_pct',80); } return $f;
    }
    public static function extensionFields(): array
    {
        return ['extra_qty'=>self::decimal('Additional quantity',3)+['default'=>0], 'extra_amount'=>self::decimal('Additional amount',2)+['default'=>0],
            'reason'=>['label'=>'Reason for budget extension','rules'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:1000','textarea'=>true]];
    }
    private static function validate(array $input, array $fields, array $forbidden = []): array
    {
        [$d,$errors]=Validator::make($input,array_map(fn($f)=>$f['rules'],$fields),array_map(fn($f)=>$f['label'],$fields));
        foreach ($fields as $k=>$f) { if (isset($d[$k]) && isset($f['precision']) && !preg_match('/^\d+(?:\.\d{1,' . $f['precision'] . '})?$/',(string)$d[$k])) { $errors[$k]=$f['label'] . ' has invalid decimal precision.'; } }
        foreach ($forbidden as $k) { if (array_key_exists($k,$input)) { $errors[$k]='Workflow and calculated fields cannot be entered directly.'; } }
        if ($errors) { throw new HttpException(422,implode(' ',$errors)); } return $d;
    }
    public static function create(array $input): int
    {
        if (!can(self::PREFIX . 'create')) { throw new HttpException(403,'You cannot create budgets.'); }
        return DB::transaction(function () use ($input) {
            $d=self::validate($input,self::fields(),['status','total','version','approval_id','approved_by','approved_at']);
            $project=ProjectRepository::find((int)$d['project_id']);
            if (!$project || !ProjectRepository::find((int)$d['project_id'],self::PREFIX . 'create')) { throw new HttpException(404,'Project not found or outside budget scope.'); }
            if (!DB::one('SELECT id FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['project_id']])) { throw new HttpException(422,'Project is unavailable.'); }
            if (DB::value('SELECT id FROM project_budgets WHERE project_id=? AND deleted_at IS NULL FOR UPDATE',[$d['project_id']])) { throw new HttpException(409,'This project already has a budget. Approved budgets can only be extended.'); }
            $id=DB::insert('project_budgets',$d+['created_by'=>Auth::id()]); Audit::created('project_budget',$id,$d); self::reindex($id); return $id;
        });
    }
    private static function draft(int $id, string $permission = 'edit'): array
    {
        $b=self::find($id,self::PREFIX . $permission,true) ?? throw new HttpException(404,'Budget not found.');
        if ($b['status']!=='draft') { throw new HttpException(409,'Only draft budgets can be changed. Approved budgets require an extension.'); } return $b;
    }
    public static function update(int $id, array $input, string $reason): void
    {
        DB::transaction(function () use ($id,$input,$reason) {
            $b=self::draft($id); $d=self::validate($input,['notes'=>self::fields()['notes']],['project_id','status','total','version','approval_id','approved_by','approved_at']);
            DB::update('project_budgets',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('project_budget',$id,$b,$d,$reason);
        });
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) {
            $b=self::draft($id,'delete');
            foreach (DB::all('SELECT * FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL FOR UPDATE',[$id]) as $l) { DB::update('budget_lines',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$l['id']]); Audit::deleted('budget_line',(int)$l['id'],$l,$reason); }
            DB::update('project_budgets',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('project_budget',$id,$b,$reason); Search::remove('project_budget',$id);
        });
    }
    public static function line(int $id, string $permission = '', bool $lock = false): ?array
    {
        $l=DB::one('SELECT * FROM budget_lines WHERE id=? AND deleted_at IS NULL',[$id]);
        if (!$l || !self::find((int)$l['budget_id'],$permission,$lock)) { return null; }
        return $lock ? DB::one('SELECT * FROM budget_lines WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) : $l;
    }
    public static function validateLine(array $input, ?array $before = null): array
    {
        $d=self::validate($input,self::lineFields(),['budget_id','status','total','effective_qty','effective_amount']);
        if (!isset(self::categories()[$d['category']]) && ($before['category'] ?? null)!==$d['category']) { throw new HttpException(422,'Choose a configured budget category.'); }
        if (bccomp($d['qty'],'0',3)===0 && bccomp($d['amount'],'0',2)===0) { throw new HttpException(422,'A budget line needs a positive quantity or amount.'); }
        if ($d['material_id'] && (int)($before['material_id'] ?? 0)!==(int)$d['material_id']) {
            $m=MaterialRepository::find((int)$d['material_id']); if (!$m || !$m['is_active']) { throw new HttpException(422,'Choose an accessible active material.'); }
        }
        return $d;
    }
    public static function saveLine(int $budget, array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($budget,$input,$id,$reason) {
            self::draft($budget); $before=$id ? self::line($id,self::PREFIX . 'edit',true) : null;
            if ($id && (!$before || (int)$before['budget_id']!==$budget)) { throw new HttpException(404,'Budget line not found.'); }
            $d=self::validateLine($input,$before);
            if ($d['material_id'] && !DB::one('SELECT id FROM materials WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['material_id']])) { throw new HttpException(422,'Material is no longer available.'); }
            if ($id) { DB::update('budget_lines',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('budget_line',$id,$before,$d,$reason); }
            else { $id=DB::insert('budget_lines',$d+['budget_id'=>$budget,'created_by'=>Auth::id()]); Audit::created('budget_line',$id,$d+['budget_id'=>$budget]); }
            self::recalculate($budget); return $id;
        });
    }
    public static function deleteLine(int $budget, int $id, string $reason): void
    {
        DB::transaction(function () use ($budget,$id,$reason) {
            self::draft($budget); $l=self::line($id,self::PREFIX . 'edit',true);
            if (!$l || (int)$l['budget_id']!==$budget) { throw new HttpException(404,'Budget line not found.'); }
            DB::update('budget_lines',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('budget_line',$id,$l,$reason); self::recalculate($budget);
        });
    }
    private static function recalculate(int $id): void
    {
        $b=DB::one('SELECT * FROM project_budgets WHERE id=? FOR UPDATE',[$id]); $total=(string)DB::value('SELECT COALESCE(SUM(amount),0) FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL',[$id]);
        if (bccomp($total,'9999999999999.99',2)>0) { throw new HttpException(422,'Budget total exceeds the supported monetary range.'); }
        DB::update('project_budgets',['total'=>$total,'updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('project_budget',$id,$b,['total'=>$total]);
    }
    private static function state(array $b, string $status, array $extra = [], ?string $reason = null): void
    {
        $d=['status'=>$status,'updated_by'=>Auth::id()]+$extra; DB::update('project_budgets',$d,'id=?',[$b['id']]); Audit::updated('project_budget',(int)$b['id'],$b,$d,$reason); self::reindex((int)$b['id']);
    }
    public static function submit(int $id): int
    {
        return DB::transaction(function () use ($id) {
            self::find($id,self::PREFIX . 'submit',true) ?? throw new HttpException(404,'Budget not found.'); $b=self::draft($id);
            if (!DB::value('SELECT id FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL',[$id])) { throw new HttpException(422,'Add budget lines before submitting.'); }
            $a=Approval::request('project_budget','project_budget',$id,t('Project budget') . ' #' . $id,['amount'=>$b['total'],'payload'=>['project_id'=>$b['project_id'],'total'=>$b['total']],'url'=>route('budgets.show',['id'=>$id])]);
            self::state($b,'pending',['approval_id'=>$a]); return $a;
        });
    }
    public static function decide(array $a, string $status): void
    {
        $b=DB::one('SELECT * FROM project_budgets WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$a['entity_id']]) ?? throw new HttpException(404,'Budget not found.');
        if ($b['status']!=='pending' || (int)$b['approval_id']!==(int)$a['id']) { throw new HttpException(409,'Budget approval is no longer current.'); }
        self::state($b,$status,$status==='approved' ? ['approved_by'=>Auth::id(),'approved_at'=>date('Y-m-d H:i:s')] : [],$a['decision_note'] ?? null);
    }
    public static function reopen(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) { $b=self::find($id,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Budget not found.'); if ($b['status']!=='rejected') { throw new HttpException(409,'Only rejected budgets can return to draft.'); } self::state($b,'draft',[],$reason); });
    }
    public static function limits(array $l): array
    {
        $qty=$l['qty']; $amount=$l['amount'];
        foreach (DB::all("SELECT extra_qty,extra_amount FROM budget_extensions WHERE budget_line_id=? AND status='approved' AND deleted_at IS NULL" . (DB::pdo()->inTransaction() ? ' FOR UPDATE' : ''),[$l['id']]) as $e) { $qty=bcadd($qty,$e['extra_qty'],3); $amount=bcadd($amount,$e['extra_amount'],2); }
        return ['qty'=>$qty,'amount'=>$amount];
    }
    public static function usage(int $line, ?array $proposal = null): array
    {
        $rows=DB::all('SELECT * FROM budget_consumption WHERE budget_line_id=? AND deleted_at IS NULL' . (DB::pdo()->inTransaction() ? ' FOR UPDATE' : ''),[$line]); $qty='0.000'; $amount='0.00';
        foreach ($rows as $r) {
            if ($proposal && $r['source_type']===$proposal['source_type'] && (int)$r['source_id']===(int)$proposal['source_id'] && $r['source_line']===$proposal['source_line']) { continue; }
            $qty=bcadd($qty,self::counted($r,'qty'),3); $amount=bcadd($amount,self::counted($r,'amount'),2);
        }
        if ($proposal) { $qty=bcadd($qty,self::counted($proposal,'qty'),3); $amount=bcadd($amount,self::counted($proposal,'amount'),2); }
        return ['qty'=>$qty,'amount'=>$amount];
    }
    private static function counted(array $r, string $dimension): string
    {
        $scale=$dimension==='qty' ? 3 : 2; $actual=$r['actual_' . $dimension]; $committed=$r['committed_' . $dimension];
        return setting('budget.count_committed',true) && bccomp($committed,$actual,$scale)>0 ? $committed : $actual;
    }
    public static function lines(int $id): array
    {
        if (!self::find($id)) { return []; }
        $rows=DB::all('SELECT * FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL ORDER BY id',[$id]);
        foreach ($rows as &$l) {
            $cap=self::limits($l); $used=self::usage((int)$l['id']); $l+=['effective_qty'=>$cap['qty'],'effective_amount'=>$cap['amount'],'used_qty'=>$used['qty'],'used_amount'=>$used['amount'],'remaining_qty'=>bcsub($cap['qty'],$used['qty'],3),'remaining_amount'=>bcsub($cap['amount'],$used['amount'],2)];
        } unset($l); return $rows;
    }
    public static function totals(int $id): array
    {
        $approved='0.00'; $used='0.00'; foreach (self::lines($id) as $l) { $approved=bcadd($approved,$l['effective_amount'],2); $used=bcadd($used,$l['used_amount'],2); }
        return ['effective_total'=>$approved,'used_amount'=>$used,'remaining_amount'=>bcsub($approved,$used,2)];
    }
    public static function extension(int $id, string $permission = '', bool $lock = false): ?array
    {
        $e=DB::one('SELECT * FROM budget_extensions WHERE id=? AND deleted_at IS NULL',[$id]);
        if (!$e || !self::line((int)$e['budget_line_id'],$permission,$lock)) { return null; }
        return $lock ? DB::one('SELECT * FROM budget_extensions WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) : $e;
    }
    public static function extensions(int $budget): array
    {
        if (!self::find($budget)) { return []; }
        return DB::all('SELECT e.*,l.description FROM budget_extensions e JOIN budget_lines l ON l.id=e.budget_line_id WHERE l.budget_id=? AND l.deleted_at IS NULL AND e.deleted_at IS NULL ORDER BY e.id DESC',[$budget]);
    }
    public static function extensionEditable(int $id): bool { $e=self::extension($id,self::PREFIX . 'request_extension'); return $e && $e['status']==='draft'; }
    private static function validateExtension(array $input, array $l): array
    {
        $d=self::validate($input,self::extensionFields(),['budget_line_id','status','approval_id','old_qty','old_amount']);
        if (bccomp($d['extra_qty'],'0',3)===0 && bccomp($d['extra_amount'],'0',2)===0) { throw new HttpException(422,'An extension must add quantity or amount.'); }
        $cap=self::limits($l);
        if (bccomp(bcadd($cap['qty'],$d['extra_qty'],3),'99999999999.999',3)>0 || bccomp(bcadd($cap['amount'],$d['extra_amount'],2),'9999999999999.99',2)>0) { throw new HttpException(422,'Extended limits exceed the supported range.'); }
        $effective=(string)DB::value("SELECT COALESCE(SUM(amount),0) FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL FOR UPDATE",[$l['budget_id']]);
        $extras=(string)DB::value("SELECT COALESCE(SUM(e.extra_amount),0) FROM budget_extensions e JOIN budget_lines bl ON bl.id=e.budget_line_id WHERE bl.budget_id=? AND bl.deleted_at IS NULL AND e.deleted_at IS NULL AND e.status='approved' FOR UPDATE",[$l['budget_id']]);
        if (bccomp(bcadd(bcadd($effective,$extras,2),$d['extra_amount'],2),'9999999999999.99',2)>0) { throw new HttpException(422,'Extended budget total exceeds the supported range.'); } return $d;
    }
    public static function saveExtension(int $line, array $input, ?int $id = null): int
    {
        return DB::transaction(function () use ($line,$input,$id) {
            $l=self::line($line,self::PREFIX . 'request_extension',true) ?? throw new HttpException(404,'Budget line not found.'); $b=self::find((int)$l['budget_id'],self::PREFIX . 'request_extension',true);
            if ($b['status']!=='approved') { throw new HttpException(409,'Extensions require an approved budget.'); }
            $before=$id ? self::extension($id,self::PREFIX . 'request_extension',true) : null;
            if ($id && (!$before || (int)$before['budget_line_id']!==$line)) { throw new HttpException(404,'Extension not found.'); }
            if ($before && $before['status']!=='draft') { throw new HttpException(409,'Only draft proposals can be edited.'); }
            $d=self::validateExtension($input,$l); $cap=self::limits($l); $d+=['old_qty'=>$cap['qty'],'old_amount'=>$cap['amount']];
            if ($id) { DB::update('budget_extensions',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('budget_extension',$id,$before,$d,$d['reason']); }
            else { $id=DB::insert('budget_extensions',$d+['budget_line_id'=>$line,'created_by'=>Auth::id()]); Audit::created('budget_extension',$id,$d+['budget_line_id'=>$line]); } return $id;
        });
    }
    public static function submitExtension(int $id): int
    {
        return DB::transaction(function () use ($id) {
            $e=self::extension($id,self::PREFIX . 'request_extension',true) ?? throw new HttpException(404,'Extension not found.'); $l=self::line((int)$e['budget_line_id'],self::PREFIX . 'request_extension',true); $b=self::find((int)$l['budget_id'],self::PREFIX . 'request_extension',true);
            if ($b['status']!=='approved' || $e['status']!=='draft') { throw new HttpException(409,'Only draft extensions on approved budgets can be submitted.'); }
            if (DB::value("SELECT id FROM budget_extensions WHERE budget_line_id=? AND deleted_at IS NULL AND status='pending'",[$l['id']])) { throw new HttpException(409,'Resolve the pending extension for this line first.'); }
            $cap=self::limits($l); if (bccomp($cap['qty'],$e['old_qty'],3)!==0 || bccomp($cap['amount'],$e['old_amount'],2)!==0) { throw new HttpException(409,'Limits changed. Edit and save the proposal before submitting.'); }
            self::validateExtension(array_intersect_key($e,self::extensionFields()),$l);
            $a=Approval::request('budget_extension','budget_extension',$id,t('Budget extension') . ' #' . $id,['amount'=>$e['extra_amount'],'payload'=>array_intersect_key($e,self::extensionFields()+['old_qty'=>true,'old_amount'=>true])+['budget_id'=>$b['id'],'line_id'=>$l['id']],'reason'=>$e['reason'],'url'=>route('budgets.extensions.show',['id'=>$id])]);
            $d=['status'=>'pending','approval_id'=>$a,'updated_by'=>Auth::id()]; DB::update('budget_extensions',$d,'id=?',[$id]); Audit::updated('budget_extension',$id,$e,$d,$e['reason']); return $a;
        });
    }
    public static function decideExtension(array $a, string $status): void
    {
        $seed=DB::one('SELECT e.budget_line_id,l.budget_id FROM budget_extensions e JOIN budget_lines l ON l.id=e.budget_line_id WHERE e.id=? AND e.deleted_at IS NULL AND l.deleted_at IS NULL',[$a['entity_id']]) ?? throw new HttpException(404,'Extension not found.');
        $b=DB::one('SELECT * FROM project_budgets WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$seed['budget_id']]);
        $l=DB::one('SELECT * FROM budget_lines WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$seed['budget_line_id']]);
        $e=DB::one('SELECT * FROM budget_extensions WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$a['entity_id']]);
        if (!$b || $e['status']!=='pending' || (int)$e['approval_id']!==(int)$a['id']) { throw new HttpException(409,'Extension approval is no longer current.'); }
        if ($status==='approved') {
            if ($b['status']!=='approved') { throw new HttpException(409,'Budget must be approved.'); }
            self::validateExtension(array_intersect_key($e,self::extensionFields()),$l);
            $cap=self::limits($l); if (bccomp($cap['qty'],$e['old_qty'],3)!==0 || bccomp($cap['amount'],$e['old_amount'],2)!==0) { throw new HttpException(409,'Line limits changed since this extension was submitted.'); }
        }
        $d=['status'=>$status,'updated_by'=>Auth::id()]; DB::update('budget_extensions',$d,'id=?',[$e['id']]); Audit::updated('budget_extension',(int)$e['id'],$e,$d,$a['decision_note'] ?? $e['reason']);
        if ($status==='approved') { Audit::log('project_budget',(int)$b['id'],'budget_extended',null,['extension_id'=>$e['id'],'line_id'=>$l['id'],'extra_qty'=>$e['extra_qty'],'extra_amount'=>$e['extra_amount']],$e['reason']); }
    }
    public static function lockDocuments(int $id, bool $extension = false): void
    {
        $r=$extension ? self::extension($id,self::PREFIX . 'request_extension',true) : self::find($id,self::PREFIX . 'edit',true);
        if (!$r || $r['status']!=='draft') { throw new HttpException(403,'Submitted budget documents are locked.'); }
    }
    private static function consumptionData(array $input): array
    {
        return self::validate($input,['source_type'=>['label'=>'Source type','rules'=>'required|string|in:pr,po,issue,payment,custody'],'source_id'=>['label'=>'Source ID','rules'=>'required|int|min_value:1'],'source_line'=>['label'=>'Source line','rules'=>'required|string|max:60'],
            'committed_qty'=>self::decimal('Committed quantity',3),'committed_amount'=>self::decimal('Committed amount',2),'actual_qty'=>self::decimal('Actual quantity',3),'actual_amount'=>self::decimal('Actual amount',2)],['budget_line_id']);
    }
    private static function fits(array $l, array $data): bool
    {
        $cap=self::limits($l); $used=self::usage((int)$l['id'],$data); $threshold=max(1,min(100,(int)setting('budget.block_at_pct',100)));
        return bccomp(bcmul($used['qty'],'100',3),bcmul($cap['qty'],(string)$threshold,3),3)<=0 && bccomp(bcmul($used['amount'],'100',2),bcmul($cap['amount'],(string)$threshold,2),2)<=0;
    }
    /** Recheck an unchanged reserved allocation before its source releases cash. */
    public static function assertConsumptionFits(int $line,array $input): void
    {
        $d=self::consumptionData($input);
        $l=self::line($line,self::PREFIX.'consume',true)??throw new HttpException(404,'Budget line not found.');
        $b=self::find((int)$l['budget_id'],self::PREFIX.'consume',true);
        if(!$b || $b['status']!=='approved')throw new HttpException(409,'Consumption requires an approved budget.');
        if(!self::fits($l,$d))throw new HttpException(409,'Budget limit exceeded. Request an approved budget extension before posting.');
    }
    /** Absolute lifetime totals for one stable source allocation, kept through PR → PO → issue/payment. */
    public static function recordConsumption(int $line, array $input, ?string $reason = null): int
    {
        $d=self::consumptionData($input); $nested=DB::pdo()->inTransaction(); $blocked=false;
        try {
            return DB::transaction(function () use ($line,$d,$reason,&$blocked) {
                $l=self::line($line,self::PREFIX . 'consume',true) ?? throw new HttpException(404,'Budget line not found.'); $b=self::find((int)$l['budget_id'],self::PREFIX . 'consume',true);
                if ($b['status']!=='approved') { throw new HttpException(409,'Consumption requires an approved budget.'); }
                $before=DB::one('SELECT * FROM budget_consumption WHERE source_type=? AND source_id=? AND source_line=? FOR UPDATE',[$d['source_type'],$d['source_id'],$d['source_line']]);
                if ($before && (int)$before['budget_line_id']!==$line) { throw new HttpException(409,'This source allocation belongs to a different budget line.'); }
                if ($before) {
                    $changed=$before['deleted_at']!==null;
                    foreach (['committed_qty','committed_amount','actual_qty','actual_amount'] as $k) { if (bccomp($before[$k],$d[$k],str_ends_with($k,'qty') ? 3 : 2)!==0) { $changed=true; } }
                    if (!$changed) { return (int)$before['id']; }
                    if (mb_strlen(trim((string)$reason))<(int)setting('justification.min_length',15)) { throw new HttpException(422,'Give a reason for changing a source allocation.'); }
                }
                // A downward adjustment frees capacity even if a later threshold reduction already left usage over limit.
                $reducing=$before && $before['deleted_at']===null;
                foreach (['committed_qty'=>3,'committed_amount'=>2,'actual_qty'=>3,'actual_amount'=>2] as $field=>$scale) {
                    if (!$before || bccomp($d[$field],$before[$field],$scale)>0) { $reducing=false; }
                }
                if (!$reducing && !self::fits($l,$d)) { $blocked=true; throw new HttpException(409,'Budget limit exceeded. Request an approved budget extension before posting.'); }
                if ($before) { $id=(int)$before['id']; DB::update('budget_consumption',$d+['deleted_at'=>null,'updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('budget_consumption',$id,$before,$d+['deleted_at'=>null],$reason); }
                else { $id=DB::insert('budget_consumption',$d+['budget_line_id'=>$line,'created_by'=>Auth::id()]); Audit::created('budget_consumption',$id,$d+['budget_line_id'=>$line]); } return $id;
            });
        } catch (HttpException $e) {
            if ($blocked && !$nested) { self::recordBlockedAttempt($line,$d); }
            throw $e;
        }
    }
    /** For a source module's outer transaction, call this after rolling back a rejected posting. */
    public static function recordBlockedAttempt(int $line, array $input): void
    {
        if (DB::pdo()->inTransaction()) { throw new \LogicException('Record a blocked attempt only after the source transaction rolls back.'); }
        $d=self::consumptionData($input);
        DB::transaction(function () use ($line,$d) {
            $l=self::line($line,self::PREFIX . 'consume',true) ?? throw new HttpException(404,'Budget line not found.');
            if (self::fits($l,$d)) { return; }
            $json=json_encode($d,JSON_UNESCAPED_UNICODE); $hash=hash('sha256',$json);
            $old=DB::one('SELECT * FROM budget_blocks WHERE budget_line_id=? AND proposal_hash=? FOR UPDATE',[$line,$hash]);
            if ($old) { if ($old['resolved_at']) { DB::update('budget_blocks',['resolved_at'=>null],'id=?',[$old['id']]); Audit::updated('budget_block',(int)$old['id'],$old,['resolved_at'=>null]); } }
            else { $id=DB::insert('budget_blocks',['budget_line_id'=>$line,'proposal_json'=>$json,'proposal_hash'=>$hash,'created_by'=>Auth::id()]); Audit::created('budget_block',$id,['budget_line_id'=>$line,'proposal'=>$d]); }
        });
    }
    public static function releaseConsumption(int $id, string $reason): void
    {
        if (mb_strlen(trim($reason))<(int)setting('justification.min_length',15)) { throw new HttpException(422,'Give a reason for releasing consumption.'); }
        DB::transaction(function () use ($id,$reason) {
            $c=DB::one('SELECT * FROM budget_consumption WHERE id=? AND deleted_at IS NULL',[$id]) ?? throw new HttpException(404,'Consumption not found.');
            self::line((int)$c['budget_line_id'],self::PREFIX . 'consume',true) ?? throw new HttpException(404,'Budget line not found.');
            $c=DB::one('SELECT * FROM budget_consumption WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) ?? throw new HttpException(404,'Consumption not found.');
            DB::update('budget_consumption',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('budget_consumption',$id,$c,$reason);
            self::clearBlockedAttempts((int)$c['budget_line_id'],$c,$reason);
        });
    }
    /** Source workflows also call this when cancelling a document that never successfully posted. */
    public static function clearBlockedAttempts(int $line, array $source, string $reason): void
    {
        if (mb_strlen(trim($reason))<(int)setting('justification.min_length',15)) { throw new HttpException(422,'Give a reason for cancelling a blocked allocation.'); }
        DB::transaction(function () use ($line,$source,$reason) {
            self::line($line,self::PREFIX . 'consume',true) ?? throw new HttpException(404,'Budget line not found.');
            foreach (DB::all('SELECT * FROM budget_blocks WHERE budget_line_id=? AND resolved_at IS NULL FOR UPDATE',[$line]) as $x) {
                $d=json_decode($x['proposal_json'],true);
                if (($source['source_type'] ?? null)!==$d['source_type'] || (int)($source['source_id'] ?? 0)!==(int)$d['source_id'] || ($source['source_line'] ?? null)!==$d['source_line']) { continue; }
                $v=['resolved_at'=>date('Y-m-d H:i:s')]; DB::update('budget_blocks',$v,'id=?',[$x['id']]); Audit::updated('budget_block',(int)$x['id'],$x,$v,$reason);
            }
        });
    }
    public static function consumption(int $budget): array
    {
        if (!self::find($budget)) { return []; } return DB::all('SELECT c.*,l.description FROM budget_consumption c JOIN budget_lines l ON l.id=c.budget_line_id WHERE l.budget_id=? AND l.deleted_at IS NULL AND c.deleted_at IS NULL ORDER BY c.id DESC',[$budget]);
    }
    public static function resolveProjectBudget(string $code): ?int
    {
        $project=ProjectRepository::resolve($code); if (!$project) { return null; } $b=self::forProject($project); return $b ? (int)$b['id'] : null;
    }
    public static function searchRow(array $b): array { return [(int)$b['id'],t('Project budget') . ' #' . $b['id'],t(self::STATUSES[$b['status']]),'',route('budgets.show',['id'=>$b['id']]),self::PREFIX . 'view']; }
    public static function searchRows(): array { return array_map([self::class,'searchRow'],DB::all('SELECT * FROM project_budgets WHERE deleted_at IS NULL')); }
    public static function reindex(int $id): void { $b=DB::one('SELECT * FROM project_budgets WHERE id=? AND deleted_at IS NULL',[$id]); if ($b) { Search::index('project_budget',...self::searchRow($b)); } }
    public static function searchVisibility(): array { [$s,$p]=self::scope(); return ["entity_id IN (SELECT b.id FROM project_budgets b WHERE b.deleted_at IS NULL AND ($s))",$p]; }
    public static function effectiveTotalSql(): string { return "(b.total + (SELECT COALESCE(SUM(e.extra_amount),0) FROM budget_extensions e JOIN budget_lines bl ON bl.id=e.budget_line_id WHERE bl.budget_id=b.id AND bl.deleted_at IS NULL AND e.deleted_at IS NULL AND e.status='approved'))"; }
    public static function lineLimitSql(string $dimension): string
    {
        if (!in_array($dimension,['qty','amount'],true)) { throw new \InvalidArgumentException('Unknown budget dimension.'); }
        return "(l.$dimension + (SELECT COALESCE(SUM(be.extra_$dimension),0) FROM budget_extensions be WHERE be.budget_line_id=l.id AND be.status='approved' AND be.deleted_at IS NULL))";
    }
    public static function usageSql(string $dimension): string
    {
        if (!in_array($dimension,['qty','amount'],true)) { throw new \InvalidArgumentException('Unknown budget dimension.'); }
        $value=setting('budget.count_committed',true) ? "GREATEST(bc.committed_$dimension,bc.actual_$dimension)" : "bc.actual_$dimension";
        return "(SELECT COALESCE(SUM($value),0) FROM budget_consumption bc WHERE bc.budget_line_id=l.id AND bc.deleted_at IS NULL)";
    }
    public static function recipients(array $b): array
    {
        $users=DB::all("SELECT u.id,r.is_super,rp.scope AS role_scope,up.effect,up.scope AS override_scope,p.created_by AS project_creator,p.project_manager_id,p.operation_manager_id,EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id=u.id AND pm.deleted_at IS NULL) AS member FROM users u JOIN roles r ON r.id=u.role_id JOIN projects p ON p.id=? LEFT JOIN permissions pe ON pe.`key`='projects.budget.view' LEFT JOIN role_permissions rp ON rp.role_id=r.id AND rp.permission_id=pe.id LEFT JOIN user_permissions up ON up.user_id=u.id AND up.permission_id=pe.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.is_active=1 AND u.deleted_at IS NULL AND p.deleted_at IS NULL AND (r.slug IN ('finance_manager','supply_chain_manager','operation_manager','ceo') OR u.id=p.project_manager_id OR u.id=?)",[$b['project_id'],$b['created_by']]);
        $to=[]; foreach ($users as $u) {
            if (!$u['is_super'] && $u['effect']==='deny') { continue; }
            $s=$u['effect']==='grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
            $assigned=$u['member'] || in_array((int)$u['id'],[(int)$u['project_creator'],(int)$u['project_manager_id'],(int)$u['operation_manager_id']],true);
            if ($u['is_super'] || $s==='all' || ($s==='assigned' && $assigned) || (in_array($s,['own','department'],true) && (int)$u['id']===(int)$b['created_by'])) { $to[]=(int)$u['id']; }
        } sort($to); return $to;
    }
    public static function warningItems(): array
    {
        $items=[];
        foreach (DB::all("SELECT * FROM project_budgets WHERE deleted_at IS NULL AND status='approved'") as $b) {
            $to=self::recipients($b); if (!$to) { continue; }
            foreach (DB::all('SELECT * FROM budget_lines WHERE budget_id=? AND deleted_at IS NULL',[$b['id']]) as $l) {
                $cap=self::limits($l); $used=self::usage((int)$l['id']); $threshold=(string)$l['warn_pct'];
                $warn=(bccomp($cap['qty'],'0',3)>0 && bccomp(bcmul($used['qty'],'100',3),bcmul($cap['qty'],$threshold,3),3)>=0) || (bccomp($cap['amount'],'0',2)>0 && bccomp(bcmul($used['amount'],'100',2),bcmul($cap['amount'],$threshold,2),2)>=0);
                if ($warn) { $items[]=['key'=>$l['id'] . ':' . $cap['qty'] . ':' . $cap['amount'] . ':' . implode('-',$to),'title'=>t('Budget warning') . ': ' . $l['description'],'body'=>t('Consumption has reached the configured warning threshold.'),'severity'=>'warning','recipients'=>$to,'entity_type'=>'project_budget','entity_id'=>$b['id'],'url'=>route('budgets.show',['id'=>$b['id']])]; }
            }
        } return $items;
    }
    public static function blockedItems(): array
    {
        $items=[];
        foreach (DB::all('SELECT x.*,l.budget_id FROM budget_blocks x JOIN budget_lines l ON l.id=x.budget_line_id JOIN project_budgets b ON b.id=l.budget_id WHERE x.resolved_at IS NULL AND l.deleted_at IS NULL AND b.deleted_at IS NULL') as $x) {
            $active=DB::transaction(function () use ($x) {
                $b=DB::one('SELECT * FROM project_budgets WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$x['budget_id']]); $l=DB::one('SELECT * FROM budget_lines WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$x['budget_line_id']]);
                if (!$b || !$l || self::fits($l,json_decode($x['proposal_json'],true))) { DB::update('budget_blocks',['resolved_at'=>date('Y-m-d H:i:s')],'id=?',[$x['id']]); Audit::updated('budget_block',(int)$x['id'],$x,['resolved_at'=>date('Y-m-d H:i:s')],'Budget capacity now permits the blocked allocation.'); return null; }
                return $b;
            });
            if (!$active) { continue; } $to=self::recipients($active); if (!$to) { continue; }
            $items[]=['key'=>$x['id'] . ':' . implode('-',$to),'title'=>t('Budget posting blocked') . ' #' . $x['budget_line_id'],'severity'=>'critical','recipients'=>$to,'entity_type'=>'project_budget','entity_id'=>$x['budget_id'],'url'=>route('budgets.show',['id'=>$x['budget_id']])];
        } return $items;
    }
}
