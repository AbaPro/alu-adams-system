<?php
declare(strict_types=1);
namespace App\Modules\Technical;
use App\Core\{Audit, Auth, DB, HttpException, Search, Validator};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Outputs\OutputRepository;
final class VisitRepository
{
    public const PREFIX='technical.visits.';
    public static function scope(string $permission = '', string $alias = 'r'): array { return TechnicalRepository::scope($permission ?: self::PREFIX . 'view',$alias); }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$q,$p]=self::scope($permission); $r=DB::one("SELECT r.* FROM site_visits r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)",[$id,...$p]);
        if (!$r || !$lock) { return $r; } TechnicalRepository::project((int)$r['project_id']);
        return DB::one("SELECT r.* FROM site_visits r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) FOR UPDATE",[$id,...$p]);
    }
    public static function fields(bool $options = false, ?int $project = null): array
    {
        $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'],'zone_id'=>['label'=>'Zone','rules'=>'nullable|int|min_value:1'],'date'=>['label'=>'Visit date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'visited_by'=>['label'=>'Visited by','rules'=>'required|int|min_value:1'],'findings'=>['label'=>'Findings','rules'=>'nullable|string|max:5000','textarea'=>true],'measurements_ok'=>['label'=>'Measurements confirmed','rules'=>'bool','help'=>'Confirm only after checking the recorded measurements.']];
        if ($options) { $f['project_id']['options']=P::options(); $f['zone_id']['options']=[]; $f['visited_by']['options']=[];
            if ($project && (P::find($project) || self::forProject($project))) { $f['zone_id']['options']=array_column(DB::all("SELECT id,CONCAT(code,' · ',name) AS label FROM project_zones WHERE project_id=? AND deleted_at IS NULL ORDER BY code",[$project]),'label','id'); $f['visited_by']['options']=TechnicalRepository::members($project); }
        } return $f;
    }
    public static function validate(array $input, ?array $before = null): array
    {
        [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields()));
        if (($d['date'] ?? '')>date('Y-m-d')) { $e['date']='Visit date cannot be in the future.'; }
        if (!empty($d['zone_id']) && !DB::value('SELECT id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL',[$d['zone_id'],$d['project_id'] ?? 0])) { $e['zone_id']='Choose a live zone of this project.'; }
        if (!empty($d['visited_by']) && (!$before || (int)$d['visited_by']!==(int)$before['visited_by']) && !isset(TechnicalRepository::members((int)($d['project_id'] ?? 0))[$d['visited_by']])) { $e['visited_by']='Visitor must be an active project manager or team member.'; }
        return [$d,$e];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input,$id,$reason) {
            $before=$id ? self::find($id,self::PREFIX . 'edit',true) : null; if ($id && !$before) { throw new HttpException(404,'Site visit not found.'); }
            if (!$before) { TechnicalRepository::canCreate((int)($input['project_id'] ?? 0),self::PREFIX . 'create'); }
            $project=TechnicalRepository::project((int)($before['project_id'] ?? $input['project_id'] ?? 0));
            [$d,$errors]=self::validate($input,$before); if ($errors) { throw new HttpException(422,implode(' ',$errors)); }
            if ($before && (int)$before['project_id']!==(int)$d['project_id']) { throw new HttpException(409,'Visit project is fixed.'); }
            if ($before) { TechnicalRepository::referenceGuard('site_visits',$id,['site_measurements']); }
            if ($d['zone_id']) { DB::one('SELECT id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL FOR UPDATE',[$d['zone_id'],$d['project_id']]) ?? throw new HttpException(422,'Zone is no longer available.'); }
            if (!$before || (int)$d['visited_by']!==(int)$before['visited_by']) { DB::one('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE',[$d['visited_by']]) ?? throw new HttpException(422,'Visitor is no longer active.'); }
            if ($d['measurements_ok'] && $id && !DB::value('SELECT id FROM site_measurements WHERE site_visit_id=? AND deleted_at IS NULL FOR UPDATE',[$id])) { throw new HttpException(422,'Record measurements before confirming them.'); }
            if ($d['measurements_ok'] && !$id) { throw new HttpException(422,'Save the visit and record measurements before confirming them.'); }
            if ($id) { DB::update('site_visits',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('site_visit',$id,$before,$d,$reason); }
            else { $id=DB::insert('site_visits',$d+['created_by'=>Auth::id()]); Audit::created('site_visit',$id,$d); } self::reindex($id); return $id;
        });
    }
    public static function measurementFields(bool $options = false, ?int $project = null): array
    {
        $n=['rules'=>'required|decimal|min_value:0.001|max_value:1000000','type'=>'number','min'=>'0.001','max'=>'1000000','step'=>'0.001'];
        $f=['project_item_id'=>['label'=>'Output item (optional)','rules'=>'nullable|int|min_value:1','help'=>'Link for comparison; observations never change output dimensions automatically.'],'location'=>['label'=>'Opening / location reference','rules'=>'required|string|max:190'],'width_mm'=>['label'=>'Measured width (mm)']+$n,'height_mm'=>['label'=>'Measured height (mm)']+$n,'qty'=>['label'=>'Measured quantity (whole pieces)','rules'=>'required|int|min_value:1|max_value:10000','type'=>'number','default'=>1,'min'=>1,'max'=>10000,'step'=>1],'notes'=>['label'=>'Measurement notes','rules'=>'nullable|string|max:2000','textarea'=>true]];
        if ($options) { $f['project_item_id']['options']=$project ? array_column(OutputRepository::forProject($project),'item_code','id') : []; } return $f;
    }
    public static function measurements(int $id): array { self::find($id) ?? throw new HttpException(404,'Visit not found.'); return DB::all('SELECT * FROM site_measurements WHERE site_visit_id=? AND deleted_at IS NULL ORDER BY location',[$id]); }
    public static function measurement(int $visit, int $id): ?array { if (!self::find($visit,self::PREFIX . 'edit')) { return null; } return DB::one('SELECT * FROM site_measurements WHERE site_visit_id=? AND id=? AND deleted_at IS NULL',[$visit,$id]); }
    public static function saveMeasurement(int $visit, array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($visit,$input,$id,$reason) {
            $v=self::find($visit,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Visit not found.'); TechnicalRepository::referenceGuard('site_visits',$visit,['site_measurements']);
            $before=$id ? DB::one('SELECT * FROM site_measurements WHERE id=? AND site_visit_id=? AND deleted_at IS NULL FOR UPDATE',[$id,$visit]) : null; if ($id && !$before) { throw new HttpException(404,'Measurement not found.'); }
            if ($id) { TechnicalRepository::referenceGuard('site_measurements',$id); }
            [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::measurementFields()));
            foreach (['width_mm','height_mm'] as $k) { if (isset($d[$k]) && !preg_match('/^\d+(?:\.\d{1,3})?$/',(string)$d[$k])) { $e[$k]='Measurements support three decimal places.'; } }
            foreach (['expected_width_mm','expected_height_mm'] as $key) { if (isset($input[$key])) { $e[$key]='Expected dimensions come from the linked output item.'; } }
            $expected=null;
            if (!empty($d['project_item_id'])) {
                $expected=OutputRepository::find((int)$d['project_item_id']);
                if ((!$expected || (int)$expected['project_id']!==(int)$v['project_id']) && (int)$d['project_item_id']!==(int)($before['project_item_id'] ?? 0)) { $e['project_item_id']='Choose an accessible output item of this project.'; }
                if ($expected) { $expected=DB::one('SELECT * FROM project_items WHERE id=? AND project_id=? AND deleted_at IS NULL FOR UPDATE',[$d['project_item_id'],$v['project_id']]); }
            }
            if ($e) { throw new HttpException(422,implode(' ',$e)); }
            $d['expected_width_mm']=$expected['width_mm'] ?? ($before && $d['project_item_id'] ? $before['expected_width_mm'] : null); $d['expected_height_mm']=$expected['height_mm'] ?? ($before && $d['project_item_id'] ? $before['expected_height_mm'] : null);
            try { if ($id) { DB::update('site_measurements',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('site_measurement',$id,$before,$d,$reason); }
            else { $id=DB::insert('site_measurements',$d+['site_visit_id'=>$visit,'created_by'=>Auth::id()]); Audit::created('site_measurement',$id,$d+['site_visit_id'=>$visit]); } }
            catch (\PDOException $e) { if (($e->errorInfo[1] ?? null)===1062) { throw new HttpException(422,'Location is already measured on this visit.'); } throw $e; }
            self::unconfirm($v,'Measurements changed; confirmation cleared.'); return $id;
        });
    }
    private static function unconfirm(array $v, string $reason): void { if ($v['measurements_ok']) { DB::update('site_visits',['measurements_ok'=>0,'updated_by'=>Auth::id()],'id=?',[$v['id']]); Audit::updated('site_visit',(int)$v['id'],$v,['measurements_ok'=>0],$reason); } }
    public static function deleteMeasurement(int $visit, int $id, string $reason): void
    {
        DB::transaction(function () use ($visit,$id,$reason) { $v=self::find($visit,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Visit not found.'); TechnicalRepository::referenceGuard('site_visits',$visit,['site_measurements']); $m=self::measurement($visit,$id) ?? throw new HttpException(404,'Measurement not found.'); TechnicalRepository::referenceGuard('site_measurements',$id); DB::update('site_measurements',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('site_measurement',$id,$m,$reason); self::unconfirm($v,'Measurements removed; confirmation cleared.'); });
    }
    public static function editable(int $id): ?array { $v=self::find($id,self::PREFIX . 'edit'); if (!$v || DB::value('SELECT status FROM projects WHERE id=?',[$v['project_id']])!=='active') { return null; } try { TechnicalRepository::referenceGuard('site_visits',$id,['site_measurements']); return $v; } catch (HttpException $e) { return null; } }
    public static function lockDocuments(int $id): void { self::find($id,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Visit not found.'); TechnicalRepository::referenceGuard('site_visits',$id,['site_measurements']); }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) { $v=self::find($id,self::PREFIX . 'delete',true) ?? throw new HttpException(404,'Visit not found.'); TechnicalRepository::referenceGuard('site_visits',$id,['site_measurements']); foreach (DB::all('SELECT * FROM site_measurements WHERE site_visit_id=? AND deleted_at IS NULL FOR UPDATE',[$id]) as $m) { TechnicalRepository::referenceGuard('site_measurements',(int)$m['id']); DB::update('site_measurements',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$m['id']]); Audit::deleted('site_measurement',(int)$m['id'],$m,$reason); } DB::update('site_visits',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('site_visit',$id,$v,$reason); Search::remove('site_visit',$id); });
    }
    public static function forProject(int $project): array { [$q,$p]=self::scope(); return DB::all("SELECT r.* FROM site_visits r WHERE r.project_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.date DESC",[$project,...$p]); }
    public static function searchRow(array $v): array { return [(int)$v['id'],t('Site visit') . ' #' . $v['id'],$v['date'],$v['findings'],route('technical.visits.show',['id'=>$v['id']]),self::PREFIX . 'view']; }
    public static function searchRows(): array { return array_map([self::class,'searchRow'],DB::all('SELECT * FROM site_visits WHERE deleted_at IS NULL')); }
    public static function reindex(int $id): void { $v=DB::one('SELECT * FROM site_visits WHERE id=? AND deleted_at IS NULL',[$id]); if ($v) { Search::index('site_visit',...self::searchRow($v)); } }
    public static function searchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN(SELECT r.id FROM site_visits r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p]; }
}
