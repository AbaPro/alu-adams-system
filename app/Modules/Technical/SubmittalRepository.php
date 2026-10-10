<?php
declare(strict_types=1);
namespace App\Modules\Technical;
use App\Core\{Approval, Audit, Auth, DB, HttpException, Numbering, Search, Validator};
use App\Modules\Projects\ProjectRepository as P;
final class SubmittalRepository
{
    public const PREFIX='technical.submittals.';
    public const TYPES=['shop_drawing'=>'Shop drawing','sample'=>'Sample','material_approval'=>'Material approval','calc'=>'Calculation'];
    public const OUTCOMES=['approved'=>'Approved','approved_as_noted'=>'Approved as noted','rejected'=>'Rejected','resubmit'=>'Revise and resubmit'];
    public const STATUSES=['draft'=>'Draft','pending_review'=>'Pending internal review','ready'=>'Ready for consultant','submitted'=>'Awaiting consultant','pending_late_response'=>'Pending late response approval']+self::OUTCOMES;
    public static function scope(string $permission = '', string $alias = 'r'): array { return TechnicalRepository::scope($permission ?: self::PREFIX . 'view',$alias); }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$q,$p]=self::scope($permission); $sql="SELECT r.*,s.number,s.type FROM submittals r JOIN submittal_series s ON s.id=r.series_id JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)";
        $r=DB::one($sql,[$id,...$p]); if (!$r || !$lock) { return $r; }
        TechnicalRepository::project((int)$r['project_id']); DB::one('SELECT id FROM submittal_series WHERE id=? FOR UPDATE',[$r['series_id']]); return DB::one($sql . ' FOR UPDATE',[$id,...$p]);
    }
    public static function fields(bool $options = false): array
    {
        $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'],'type'=>['label'=>'Submittal type','rules'=>'required|string|in:' . implode(',',array_keys(self::TYPES)),'options'=>self::TYPES],'title'=>['label'=>'Title','rules'=>'required|string|max:190'],'consultant'=>['label'=>'Consultant / reviewer','rules'=>'required|string|max:190'],'response_due_at'=>['label'=>'Response due date','rules'=>'required|date','type'=>'date'],'notes'=>['label'=>'Submittal notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['project_id']['options']=P::options(); } return $f;
    }
    public static function validate(array $input, ?array $before = null): array
    {
        [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields()));
        foreach (['number','revision','series_id','status','is_current','submitted_at','approval_id','responded_at','responded_late','late_approval_id','consultant_comments','consultant_response_date'] as $key) { if (array_key_exists($key,$input)) { $e[$key]='Workflow and revision fields are server controlled.'; } }
        if ($before && ((int)($d['project_id'] ?? 0)!==(int)$before['project_id'] || ($d['type'] ?? '')!==$before['type'])) { $e['project_id']='Project and submittal type are fixed for this series.'; }
        return [$d,$e];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input,$id,$reason) {
            $before=$id ? self::find($id,self::PREFIX . 'edit',true) : null; if ($id && !$before) { throw new HttpException(404,'Submittal not found.'); }
            if (!$before) { TechnicalRepository::canCreate((int)($input['project_id'] ?? 0),self::PREFIX . 'create'); }
            $p=TechnicalRepository::project((int)($before['project_id'] ?? $input['project_id'] ?? 0));
            if ($before) { self::assertDraft($before); }
            [$d,$e]=self::validate($input,$before); if ($e) { throw new HttpException(422,implode(' ',$e)); }
            $type=$d['type']; unset($d['type']);
            if (!$id) {
                $number=Numbering::next('submittal',['project'=>$p['code']]); if (mb_strlen($number)>100) { throw new HttpException(422,'Submittal numbering format exceeds 100 characters.'); }
                try { $series=DB::insert('submittal_series',['project_id'=>$d['project_id'],'type'=>$type,'number'=>$number,'created_by'=>Auth::id()]); } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null)===1062) { throw new HttpException(422,'Generated submittal number is already used. Review the numbering settings.'); } throw $e; } Audit::created('submittal_series',$series,['project_id'=>$d['project_id'],'type'=>$type,'number'=>$number]);
                $id=DB::insert('submittals',$d+['series_id'=>$series,'created_by'=>Auth::id()]); Audit::created('submittal',$id,$d+['series_id'=>$series,'revision'=>0,'number'=>$number]);
            } else { DB::update('submittals',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('submittal',$id,$before,$d,$reason); } self::reindex($id); return $id;
        });
    }
    private static function assertDraft(array $r): void { if ($r['status']!=='draft' || !$r['is_current']) { throw new HttpException(409,'Only the current draft revision can be edited.'); } }
    private static function state(array $r, array $d, ?string $reason = null): void { DB::update('submittals',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]); Audit::updated('submittal',(int)$r['id'],$r,$d,$reason); self::reindex((int)$r['id']); }
    public static function editable(int $id): ?array { $r=self::find($id,self::PREFIX . 'edit'); return $r && $r['is_current'] && $r['status']==='draft' && DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])==='active' ? $r : null; }
    public static function responseEditable(int $id): bool { $r=self::find($id,self::PREFIX . 'respond'); return $r && $r['is_current'] && $r['status']==='submitted' && DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])==='active'; }
    public static function lockDocuments(int $id, bool $response = false): void { $r=self::find($id,self::PREFIX . ($response ? 'respond' : 'edit'),true) ?? throw new HttpException(404,'Submittal not found.'); if ($response) { if (!$r['is_current'] || $r['status']!=='submitted') { throw new HttpException(409,'Response evidence is locked.'); } } else { self::assertDraft($r); } }
    private static function documents(int $id, string $entity, array $categories): void
    {
        foreach ($categories as $category) { if (!is_scalar($category) || !DB::value('SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND category=? AND deleted_at IS NULL FOR UPDATE',[$entity,$id,(string)$category])) { throw new HttpException(422,'Attach required ' . (is_scalar($category) ? (string)$category : 'document') . ' evidence first.'); } }
    }
    public static function review(int $id): int
    {
        return DB::transaction(function () use ($id) {
            $r=self::find($id,self::PREFIX . 'submit',true) ?? throw new HttpException(404,'Submittal not found.'); self::assertDraft($r);
            TechnicalRepository::requireSignedContract((int)$r['project_id']);
            $required=(array)setting('technical.submittals.required_documents',['shop_drawing'=>['drawing'],'sample'=>['photo'],'material_approval'=>['document'],'calc'=>['document']]); self::documents($id,'submittal',(array)($required[$r['type']] ?? []));
            if ($r['response_due_at']<date('Y-m-d')) { throw new HttpException(422,'Choose a current or future response deadline before review.'); }
            $a=Approval::request('submittal','submittal',$id,$r['number'] . ' · Rev ' . $r['revision'] . ' · ' . $r['title'],['payload'=>['number'=>$r['number'],'revision'=>$r['revision'],'type'=>$r['type'],'title'=>$r['title'],'consultant'=>$r['consultant'],'response_due_at'=>$r['response_due_at']],'url'=>route('technical.submittals.show',['id'=>$id])]);
            self::state($r,['status'=>'pending_review','approval_id'=>$a]); return $a;
        });
    }
    private static function approvalRecord(array $a): array
    {
        if ($a['entity_type']!=='submittal') { throw new HttpException(409,'Incorrect approval entity.'); }
        $seed=DB::one('SELECT project_id,series_id FROM submittals WHERE id=? AND deleted_at IS NULL',[$a['entity_id']]) ?? throw new HttpException(404,'Submittal not found.');
        TechnicalRepository::project((int)$seed['project_id'],false); DB::one('SELECT id FROM submittal_series WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$seed['series_id']]) ?? throw new HttpException(404,'Submittal series not found.');
        return DB::one('SELECT r.*,s.number,s.type FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.id=? AND r.deleted_at IS NULL FOR UPDATE',[$a['entity_id']]) ?? throw new HttpException(404,'Submittal not found.');
    }
    public static function decideReview(array $a, bool $approved): void
    {
        $r=self::approvalRecord($a); if (!$r['is_current'] || $r['status']!=='pending_review' || (int)$r['approval_id']!==(int)$a['id']) { throw new HttpException(409,'Internal approval is no longer current.'); }
        if ($approved) { TechnicalRepository::project((int)$r['project_id']); TechnicalRepository::requireSignedContract((int)$r['project_id']); }
        self::state($r,['status'=>$approved ? 'ready' : 'draft','internally_approved_at'=>$approved ? date('Y-m-d H:i:s') : null],$a['decision_note'] ?? null);
    }
    public static function send(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) {
            $r=self::find($id,self::PREFIX . 'submit',true) ?? throw new HttpException(404,'Submittal not found.'); if (!$r['is_current'] || $r['status']!=='ready') { throw new HttpException(409,'Internal approval is required before consultant submission.'); }
            TechnicalRepository::requireSignedContract((int)$r['project_id']);
            if ($r['response_due_at']<date('Y-m-d')) { throw new HttpException(409,'The response deadline has passed. Return to draft and review a new deadline.'); }
            self::state($r,['status'=>'submitted','submitted_at'=>date('Y-m-d H:i:s'),'submitted_by'=>Auth::id()],$reason);
        });
    }
    public static function reopen(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) { $r=self::find($id,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Submittal not found.'); if (!$r['is_current'] || $r['status']!=='ready') { throw new HttpException(409,'Only unsent approved revisions can return to draft.'); } self::state($r,['status'=>'draft','internally_approved_at'=>null],$reason); });
    }
    public static function responseFields(): array { return ['outcome'=>['label'=>'Consultant decision','rules'=>'required|string|in:' . implode(',',array_keys(self::OUTCOMES)),'options'=>self::OUTCOMES],'consultant_response_date'=>['label'=>'Response date on paper','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'consultant_comments'=>['label'=>'Consultant comments','rules'=>'nullable|string|max:5000','textarea'=>true]]; }
    public static function respond(int $id, array $input, string $reason = ''): ?int
    {
        return DB::transaction(function () use ($id,$input,$reason) {
            $r=self::find($id,self::PREFIX . 'respond',true) ?? throw new HttpException(404,'Submittal not found.'); if (!$r['is_current'] || $r['status']!=='submitted') { throw new HttpException(409,'Only submitted current revisions can receive a response.'); }
            [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::responseFields()));
            if (($d['consultant_response_date'] ?? '')>date('Y-m-d') || ($d['consultant_response_date'] ?? '')<substr($r['submitted_at'],0,10)) { $e['consultant_response_date']='Paper response date must be between submission and today.'; }
            if (($d['outcome'] ?? '')!=='approved' && mb_strlen(trim((string)($d['consultant_comments'] ?? '')))<(int)setting('justification.min_length',15)) { $e['consultant_comments']='Give meaningful consultant comments for notes, rejection or resubmission.'; }
            foreach (['responded_at','responded_by','status','submitted_at','response_due_at'] as $k) { if (array_key_exists($k,$input)) { $e[$k]='Workflow timestamps and deadlines are server controlled.'; } }
            if ($e) { throw new HttpException(422,implode(' ',$e)); } self::documents($id,'submittal_response',(array)setting('technical.submittals.required_response_documents',['document']));
            $now=date('Y-m-d H:i:s');
            if ($r['response_due_at']<date('Y-m-d')) {
                if (!self::find($id,self::PREFIX . 'respond_late')) { throw new HttpException(403,'You cannot request late response approval.'); }
                if (mb_strlen(trim($reason))<(int)setting('justification.min_length',15) || mb_strlen($reason)>1000) { throw new HttpException(422,'Give a meaningful reason for recording a late response.'); }
                $a=Approval::request('late_submittal_response','submittal',$id,t('Late consultant response') . ' · ' . $r['number'] . ' · Rev ' . $r['revision'],['payload'=>$d+['requested_at'=>$now,'recorded_by'=>Auth::id()],'reason'=>$reason,'url'=>route('technical.submittals.show',['id'=>$id])]); self::state($r,['status'=>'pending_late_response','late_approval_id'=>$a,'response_requested_at'=>$now],$reason); return $a;
            }
            self::applyResponse($r,$d,$now,Auth::id(),false); return null;
        });
    }
    private static function applyResponse(array $r, array $d, string $at, int $by, bool $late): void { self::state($r,['status'=>$d['outcome'],'consultant_comments'=>$d['consultant_comments'],'consultant_response_date'=>$d['consultant_response_date'],'responded_at'=>$at,'responded_by'=>$by,'responded_late'=>$late ? 1 : 0]); }
    public static function decideLate(array $a, bool $approved): void
    {
        $r=self::approvalRecord($a); if (!$r['is_current'] || $r['status']!=='pending_late_response' || (int)$r['late_approval_id']!==(int)$a['id']) { throw new HttpException(409,'Late response approval is no longer current.'); }
        if ($approved) { TechnicalRepository::project((int)$r['project_id']); $d=json_decode($a['payload_json'],true); if (!isset(self::OUTCOMES[$d['outcome'] ?? '']) || ($d['requested_at'] ?? '')!==$r['response_requested_at']) { throw new HttpException(409,'Late response snapshot is invalid.'); } self::applyResponse($r,$d,$d['requested_at'],(int)$d['recorded_by'],true); }
        else { self::state($r,['status'=>'submitted','response_requested_at'=>null],$a['decision_note'] ?? null); }
    }
    public static function revise(int $id, string $reason): int
    {
        return DB::transaction(function () use ($id,$reason) {
            $r=self::find($id,self::PREFIX . 'revise',true) ?? throw new HttpException(404,'Submittal not found.'); if (!$r['is_current'] || !isset(self::OUTCOMES[$r['status']])) { throw new HttpException(409,'Revise only the current answered submittal.'); }
            $version=(int)DB::value('SELECT revision FROM submittals WHERE series_id=? ORDER BY revision DESC LIMIT 1 FOR UPDATE',[$r['series_id']])+1;
            self::state($r,['is_current'=>0],$reason); $d=array_intersect_key($r,self::fields()); unset($d['type']); $d['response_due_at']=date('Y-m-d',strtotime('+14 days'));
            $new=DB::insert('submittals',$d+['series_id'=>$r['series_id'],'revision'=>$version,'supersedes_id'=>$id,'created_by'=>Auth::id()]); Audit::log('submittal',$new,'created',null,$d+['revision'=>$version,'supersedes_id'=>$id],$reason); self::reindex($new); return $new;
        });
    }
    public static function history(int $id): array { $r=self::find($id) ?? throw new HttpException(404,'Submittal not found.'); [$q,$p]=self::scope(); return DB::all("SELECT r.id,r.revision,r.title,r.status,r.is_current FROM submittals r WHERE r.series_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.revision",[$r['series_id'],...$p]); }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) { $r=self::find($id,self::PREFIX . 'delete',true) ?? throw new HttpException(404,'Submittal not found.'); self::assertDraft($r); TechnicalRepository::referenceGuard('submittals',$id);
            self::state($r,['deleted_at'=>date('Y-m-d H:i:s'),'is_current'=>0],$reason); Audit::deleted('submittal',$id,$r,$reason); Search::remove('submittal',$id);
            if ($r['supersedes_id']) { $old=DB::one('SELECT r.*,s.number,s.type FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.id=? AND r.deleted_at IS NULL FOR UPDATE',[$r['supersedes_id']]) ?? throw new HttpException(409,'Previous revision is unavailable.'); self::state($old,['is_current'=>1],$reason); }
            else { DB::update('submittal_series',['deleted_at'=>date('Y-m-d H:i:s')],'id=?',[$r['series_id']]); Audit::deleted('submittal_series',(int)$r['series_id'],['number'=>$r['number']],$reason); }
        });
    }
    public static function forProject(int $project): array { [$q,$p]=self::scope(); return DB::all("SELECT r.*,s.number,s.type FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.project_id=? AND r.deleted_at IS NULL AND r.is_current=1 AND s.deleted_at IS NULL AND ($q) ORDER BY s.number",[$project,...$p]); }
    public static function deadlineRows(): array { [$q,$p]=self::scope(); return array_map(fn($r)=>['key'=>'submittal:' . $r['id'],'title'=>t('Consultant response') . ': ' . $r['number'] . ' · Rev ' . $r['revision'],'date'=>$r['response_due_at'],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('technical.submittals.show',['id'=>$r['id']])],DB::all("SELECT r.*,s.number FROM submittals r JOIN submittal_series s ON s.id=r.series_id JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND r.is_current=1 AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND r.status IN('submitted','pending_late_response') AND r.response_due_at<=? AND ($q)",[date('Y-m-d',strtotime('+14 days')),...$p])); }
    public static function alarmItems(): array
    {
        $items=[]; foreach (DB::all("SELECT r.*,s.number FROM submittals r JOIN submittal_series s ON s.id=r.series_id JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND r.is_current=1 AND s.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND r.status IN('submitted','pending_late_response') AND r.response_due_at<CURRENT_DATE()") as $r) {
            $to=TechnicalRepository::recipients($r,self::PREFIX . 'view'); if (!$to) { continue; }
            $items[]=['key'=>$r['id'] . ':' . $r['response_due_at'] . ':' . implode('-',$to),'title'=>t('Submittal response overdue') . ': ' . $r['number'] . ' · Rev ' . $r['revision'],'body'=>t('Response due date') . ': ' . $r['response_due_at'],'severity'=>'warning','recipients'=>$to,'url'=>route('technical.submittals.show',['id'=>$r['id']]),'entity_type'=>'submittal','entity_id'=>$r['id']];
        } return $items;
    }
    public static function searchRow(array $r): array { return [(int)$r['id'],$r['number'] . ' · Rev ' . $r['revision'],$r['title'],t(self::STATUSES[$r['status']]),route('technical.submittals.show',['id'=>$r['id']]),self::PREFIX . 'view']; }
    public static function searchRows(): array { return array_map([self::class,'searchRow'],DB::all('SELECT r.*,s.number FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.deleted_at IS NULL AND s.deleted_at IS NULL')); }
    public static function reindex(int $id): void { $r=DB::one('SELECT r.*,s.number FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.id=? AND r.deleted_at IS NULL',[$id]); if ($r) { Search::index('submittal',...self::searchRow($r)); } }
    public static function searchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN(SELECT r.id FROM submittals r JOIN projects p ON p.id=r.project_id JOIN submittal_series s ON s.id=r.series_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND s.deleted_at IS NULL AND ($q))",$p]; }
}
