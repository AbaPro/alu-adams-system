<?php
declare(strict_types=1);
namespace App\Modules\Stages;
use App\Core\{Approval, Audit, Auth, DB, HttpException, Permission, Search, Validator};
use App\Modules\Projects\ProjectRepository as P;
final class StageRepository
{
    public const PREFIX='projects.stages.';
    public const STATUSES=['planned'=>'Planned','in_progress'=>'In progress','pending_late'=>'Pending late approval','completed'=>'Completed'];
    public static function scope(string $permission = '', string $alias = 's'): array
    {
        $permission=$permission ?: self::PREFIX . 'view';
        if (Permission::scope($permission)==='assigned') { [$q,$p]=P::scope($permission,'sp'); return ["EXISTS (SELECT 1 FROM projects sp WHERE sp.id=$alias.project_id AND sp.deleted_at IS NULL AND ($q))",$p]; }
        if (in_array(Permission::scope($permission),['own','department'],true)) { return ["($alias.created_by=? OR $alias.owner_user_id=?)",[Auth::id(),Auth::id()]]; }
        return Permission::scopeSql($permission,['owner'=>"$alias.created_by"]);
    }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$q,$p]=self::scope($permission);
        $s=DB::one("SELECT s.* FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE s.id=? AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)",[$id,...$p]);
        if (!$s || !$lock) { return $s; }
        DB::one('SELECT id FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$s['project_id']]);
        return DB::one("SELECT s.* FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE s.id=? AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) FOR UPDATE",[$id,...$p]);
    }
    public static function fields(bool $options = false, ?int $project = null): array
    {
        $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'], 'stage_key'=>['label'=>'Stage','rules'=>'required|string|in:' . implode(',',array_keys(P::STAGES)),'options'=>P::STAGES], 'owner_user_id'=>['label'=>'Stage owner','rules'=>'required|int|min_value:1','help'=>'An active project manager, operation manager or team member.'], 'planned_start'=>['label'=>'Planned start','rules'=>'required|date','type'=>'date'], 'due_at'=>['label'=>'Due date','rules'=>'required|date','type'=>'date'], 'notes'=>['label'=>'Stage notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['project_id']['options']=P::options(); $f['owner_user_id']['options']=$project ? self::owners($project) : []; } return $f;
    }
    public static function owners(int $project): array
    {
        [$q,$p]=self::scope(self::PREFIX . 'plan');
        if (!P::find($project) && !DB::value("SELECT id FROM project_stages s WHERE project_id=? AND deleted_at IS NULL AND ($q)",[$project,...$p])) { return []; }
        return array_column(DB::all('SELECT u.id,u.name FROM users u JOIN projects p ON p.id=? WHERE u.is_active=1 AND u.deleted_at IS NULL AND p.deleted_at IS NULL AND (u.id=p.project_manager_id OR u.id=p.operation_manager_id OR EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id=u.id AND pm.deleted_at IS NULL)) ORDER BY u.name',[$project]),'name','id');
    }
    public static function ownerName(array $s): string
    {
        return (string)(DB::value('SELECT name FROM users WHERE id=? AND deleted_at IS NULL',[$s['owner_user_id']]) ?? t('Inactive owner'));
    }
    public static function label(array $s): string
    {
        $p=P::find((int)$s['project_id']); return ($p ? $p['code'] . ' · ' . $p['name'] : t('Restricted project')) . ' · ' . t(P::STAGES[$s['stage_key']]);
    }
    public static function projectNameSql(): string
    {
        [$q,$p]=P::scope('projects.view','sp'); foreach ($p as $v) { $q=preg_replace('/\?/',(string)(int)$v,$q,1); }
        return "(SELECT CONCAT(sp.code,' · ',sp.name) FROM projects sp WHERE sp.id=s.project_id AND sp.deleted_at IS NULL AND ($q))";
    }
    private static function project(int $id): array
    {
        $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) ?? throw new HttpException(404,'Project not found.');
        if ($p['status']!=='active') { throw new HttpException(409,'Stage actions require an active project.'); } return $p;
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input,$id,$reason) {
            $before=$id ? self::find($id,self::PREFIX . 'plan',true) : null;
            if ($id && !$before) { throw new HttpException(404,'Stage not found.'); }
            if (!$id && !can(self::PREFIX . 'plan')) { throw new HttpException(403,'You cannot plan project stages.'); }
            [$d,$errors]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields()));
            foreach (['status','started_at','completed_at','completion_requested_at','completed_late','late_approval_id'] as $k) { if (array_key_exists($k,$input)) { $errors[$k]='Workflow fields cannot be entered directly.'; } }
            if ($errors) { throw new HttpException(422,implode(' ',$errors)); }
            if ($d['due_at']<$d['planned_start']) { throw new HttpException(422,'Due date cannot precede planned start.'); }
            if ($before && ($before['status']!=='planned' || (int)$d['project_id']!==(int)$before['project_id'] || $d['stage_key']!==$before['stage_key'])) { throw new HttpException(409,'Only planned stages can be edited; project and stage identity are fixed.'); }
            if ($before && $before['due_at']<date('Y-m-d') && $before['due_at']!==$d['due_at']) { throw new HttpException(409,'An overdue deadline cannot be moved to bypass late approval.'); }
            if (!$before && (!P::find((int)$d['project_id']) || !P::find((int)$d['project_id'],self::PREFIX . 'plan'))) { throw new HttpException(404,'Project is outside your planning scope.'); }
            self::project((int)$d['project_id']);
            if (!isset(self::owners((int)$d['project_id'])[$d['owner_user_id']])) { throw new HttpException(422,'Choose an active member of this project.'); }
            DB::one('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE',[$d['owner_user_id']]) ?? throw new HttpException(422,'Owner is no longer active.');
            if (DB::value('SELECT id FROM project_stages WHERE project_id=? AND stage_key=? AND deleted_at IS NULL AND id<>? FOR UPDATE',[$d['project_id'],$d['stage_key'],$id ?? 0])) { throw new HttpException(422,'This stage already has a plan.'); }
            if ($id) { DB::update('project_stages',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('project_stage',$id,$before,$d,$reason); }
            else { $id=DB::insert('project_stages',$d+['created_by'=>Auth::id()]); Audit::created('project_stage',$id,$d); }
            self::syncProject((int)$d['project_id']); self::reindex($id); return $id;
        });
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) {
            $s=self::find($id,self::PREFIX . 'plan',true) ?? throw new HttpException(404,'Stage not found.'); self::project((int)$s['project_id']);
            if ($s['status']!=='planned' || $s['due_at']<date('Y-m-d')) { throw new HttpException(409,'Started, completed or overdue plans must retain their history.'); }
            DB::update('project_stages',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('project_stage',$id,$s,$reason); Search::remove('project_stage',$id); self::syncProject((int)$s['project_id']);
        });
    }
    private static function state(array $s, array $d, ?string $reason = null): void
    {
        DB::update('project_stages',$d+['updated_by'=>Auth::id()],'id=?',[$s['id']]); Audit::updated('project_stage',(int)$s['id'],$s,$d,$reason); self::reindex((int)$s['id']); self::syncProject((int)$s['project_id']);
    }
    public static function start(int $id): void
    {
        DB::transaction(function () use ($id) { $s=self::find($id,self::PREFIX . 'complete',true) ?? throw new HttpException(404,'Stage not found.'); self::project((int)$s['project_id']); if ($s['status']!=='planned') { throw new HttpException(409,'Only planned stages can start.'); } self::state($s,['status'=>'in_progress','started_at'=>date('Y-m-d H:i:s')]); });
    }
    public static function complete(int $id, string $reason = ''): ?int
    {
        return DB::transaction(function () use ($id,$reason) {
            $s=self::find($id,self::PREFIX . 'complete',true) ?? throw new HttpException(404,'Stage not found.'); self::project((int)$s['project_id']);
            if ($s['status']!=='in_progress') { throw new HttpException(409,'Only in-progress stages can complete.'); }
            $now=date('Y-m-d H:i:s');
            if ($s['due_at']>=date('Y-m-d')) { self::state($s,['status'=>'completed','completed_at'=>$now,'completed_late'=>0]); return null; }
            if (!self::find($id,self::PREFIX . 'complete_late')) { throw new HttpException(403,'You cannot request late completion.'); }
            if (mb_strlen(trim($reason))<(int)setting('justification.min_length',15) || mb_strlen($reason)>1000) { throw new HttpException(422,'Give a reason of the required length for late completion.'); }
            $a=Approval::request('late_action','project_stage',$id,t('Late stage completion') . ' #' . $id,['reason'=>$reason,'payload'=>['stage'=>P::STAGES[$s['stage_key']],'project_id'=>$s['project_id'],'due_at'=>$s['due_at'],'started_at'=>$s['started_at'],'completion_requested_at'=>$now],'url'=>route('stages.show',['id'=>$id])]);
            self::state($s,['status'=>'pending_late','late_approval_id'=>$a,'completion_requested_at'=>$now],$reason); return $a;
        });
    }
    public static function decide(array $a, bool $approve): void
    {
        $seed=DB::one('SELECT project_id FROM project_stages WHERE id=? AND deleted_at IS NULL',[$a['entity_id']]) ?? throw new HttpException(404,'Stage not found.');
        // Project lock precedes stage lock, matching planning and completion actions.
        $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$seed['project_id']]);
        $s=DB::one('SELECT * FROM project_stages WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$a['entity_id']]);
        if (!$p || !$s || $s['status']!=='pending_late' || (int)$s['late_approval_id']!==(int)$a['id']) { throw new HttpException(409,'Late completion request is no longer current.'); }
        if ($approve && $p['status']!=='active') { throw new HttpException(409,'Resume the project before approving completion.'); }
        self::state($s,$approve ? ['status'=>'completed','completed_at'=>$s['completion_requested_at'],'completed_late'=>1] : ['status'=>'in_progress','completion_requested_at'=>null],$a['decision_note'] ?? null);
    }
    private static function syncProject(int $id): void
    {
        $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]); if (!$p) { return; }
        $rows=DB::all('SELECT stage_key,status FROM project_stages WHERE project_id=? AND deleted_at IS NULL FOR UPDATE',[$id]); if (!$rows) { return; }
        $order=array_flip(array_keys(P::STAGES)); usort($rows,fn($a,$b)=>$order[$a['stage_key']]<=>$order[$b['stage_key']]); $key=end($rows)['stage_key'];
        foreach ($rows as $r) { if ($r['status']!=='completed') { $key=$r['stage_key']; break; } }
        if ($p['stage']!==$key) { DB::update('projects',['stage'=>$key,'updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('project',$id,$p,['stage'=>$key],'Project stage derived from its stage plan.'); P::reindex($id); }
    }
    public static function forProject(int $id): array
    {
        [$q,$p]=self::scope(); $rows=DB::all("SELECT s.* FROM project_stages s WHERE s.project_id=? AND s.deleted_at IS NULL AND ($q)",[$id,...$p]); $order=array_flip(array_keys(P::STAGES)); usort($rows,fn($a,$b)=>$order[$a['stage_key']]<=>$order[$b['stage_key']]); return $rows;
    }
    public static function hasPlan(int $id): bool { return (bool)DB::value('SELECT id FROM project_stages WHERE project_id=? AND deleted_at IS NULL',[$id]); }
    public static function editable(int $id): ?array { $s=self::find($id,self::PREFIX . 'plan'); return $s && $s['status']==='planned' ? $s : null; }
    public static function deadlineRows(): array
    {
        [$q,$p]=self::scope(); $rows=DB::all("SELECT s.* FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE s.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND s.status<>'completed' AND s.due_at<=? AND ($q) ORDER BY s.due_at",[date('Y-m-d',strtotime('+14 days')),...$p]);
        return array_map(fn($s)=>['key'=>'stage:' . $s['id'],'title'=>self::label($s),'date'=>$s['due_at'],'status'=>t(self::STATUSES[$s['status']]),'url'=>route('stages.show',['id'=>$s['id']])],$rows);
    }
    public static function alarmItems(): array
    {
        $offsets=array_values(array_unique(array_map('intval',array_filter((array)setting('projects.stages.reminder_days',[7,3,1,0]),fn($n)=>is_scalar($n) && preg_match('/^\d+$/',(string)$n) && (int)$n<=365)))); $max=$offsets ? max($offsets) : 0; sort($offsets); $items=[];
        foreach (DB::all("SELECT s.*,p.project_manager_id,p.operation_manager_id,p.created_by AS project_creator FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE s.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND s.status<>'completed' AND s.due_at<=?",[date('Y-m-d',strtotime('+' . $max . ' days'))]) as $s) {
            $to=[];
            foreach (array_unique([$s['owner_user_id'],$s['project_manager_id']]) as $uid) {
                $u=DB::one("SELECT u.id,r.is_super,rp.scope AS role_scope,up.effect,up.scope AS override_scope,EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=? AND pm.user_id=u.id AND pm.deleted_at IS NULL) AS member FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN permissions pe ON pe.`key`='projects.stages.view' LEFT JOIN role_permissions rp ON rp.role_id=r.id AND rp.permission_id=pe.id LEFT JOIN user_permissions up ON up.user_id=u.id AND up.permission_id=pe.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL",[$s['project_id'],$uid]);
                if (!$u || (!$u['is_super'] && $u['effect']==='deny')) { continue; } $scope=$u['effect']==='grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
                $assigned=$u['member'] || in_array((int)$uid,[(int)$s['project_creator'],(int)$s['project_manager_id'],(int)$s['operation_manager_id']],true);
                if ($u['is_super'] || $scope==='all' || ($scope==='assigned' && $assigned) || (in_array($scope,['own','department'],true) && in_array((int)$uid,[(int)$s['created_by'],(int)$s['owner_user_id']],true))) { $to[]=(int)$uid; }
            }
            if (!$to) { continue; } sort($to); $late=$s['due_at']<date('Y-m-d'); $bucket='overdue';
            if (!$late) { $days=(int)(new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($s['due_at']))->format('%a'); $bucket=null; foreach ($offsets as $n) { if ($days<=$n) { $bucket=(string)$n; break; } } if ($bucket===null) { continue; } }
            $items[]=['key'=>$s['id'] . ':' . $s['due_at'] . ':' . $bucket . ':' . implode('-',$to),'title'=>t($late ? 'Project stage overdue' : 'Project stage due') . ': ' . t(P::STAGES[$s['stage_key']]),'body'=>t('Due date') . ': ' . $s['due_at'],'severity'=>$late ? 'critical' : 'warning','recipients'=>$to,'entity_type'=>'project_stage','entity_id'=>$s['id'],'url'=>route('stages.show',['id'=>$s['id']])];
        } return $items;
    }
    public static function searchRow(array $s): array { return [(int)$s['id'],t(P::STAGES[$s['stage_key']]) . ' #' . $s['id'],t(self::STATUSES[$s['status']]),$s['due_at'],route('stages.show',['id'=>$s['id']]),self::PREFIX . 'view']; }
    public static function searchRows(): array { return array_map([self::class,'searchRow'],DB::all('SELECT * FROM project_stages WHERE deleted_at IS NULL')); }
    public static function reindex(int $id): void { $s=DB::one('SELECT * FROM project_stages WHERE id=? AND deleted_at IS NULL',[$id]); if ($s) { Search::index('project_stage',...self::searchRow($s)); } }
    public static function searchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN (SELECT s.id FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE s.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p]; }
}
