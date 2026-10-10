<?php
declare(strict_types=1);
namespace App\Modules\Outputs;
use App\Core\{Audit, Auth, DB, HttpException, Permission, Search, Validator};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Products\ProductRepository;
final class OutputRepository
{
    public const PREFIX='projects.items.';
    public const STATUSES=['planned'=>'Planned','cutting'=>'Cutting','fabricated'=>'Fabricated','assembled'=>'Assembled','ready'=>'Ready','shipped'=>'Shipped','received_on_site'=>'Received on site','installed'=>'Installed','handed_over'=>'Handed over'];
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        $permission=$permission ?: self::PREFIX . 'view';
        if (Permission::scope($permission)==='assigned') { [$q,$p]=P::scope($permission,'op'); return ["EXISTS(SELECT 1 FROM projects op WHERE op.id=$alias.project_id AND op.deleted_at IS NULL AND ($q))",$p]; }
        return Permission::scopeSql($permission,['owner'=>"$alias.created_by"]);
    }
    public static function find(int $id, string $permission = '', bool $lock = false): ?array
    {
        [$q,$p]=self::scope($permission);
        $r=DB::one("SELECT r.* FROM project_items r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)",[$id,...$p]);
        if (!$r || !$lock) { return $r; }
        DB::one('SELECT id FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['project_id']]);
        return DB::one("SELECT r.* FROM project_items r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) FOR UPDATE",[$id,...$p]);
    }
    public static function filterOptions(string $kind): array
    {
        [$q,$p]=self::scope(); $name=self::projectNameSql();
        [$id,$label]=match($kind) {
            'project'=>['r.project_id',"COALESCE(($name),'Restricted project')"],
            'item'=>['r.id',"CONCAT(r.item_code,' · ',COALESCE(z.code,'General'),' · ',COALESCE(($name),'Restricted project'))"],
            'zone'=>['r.zone_id',"CONCAT(z.code,' · ',z.name)"],
            default=>throw new \InvalidArgumentException('Unknown output filter.')
        };
        return array_column(DB::all("SELECT DISTINCT $id AS id,$label AS label FROM project_items r JOIN projects p ON p.id=r.project_id LEFT JOIN project_zones z ON z.id=r.zone_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) AND $id IS NOT NULL ORDER BY label",$p),'label','id');
    }
    public static function resolveZone(int $project, string $code): ?int { $id=DB::value('SELECT id FROM project_zones WHERE project_id=? AND code=? AND deleted_at IS NULL',[$project,$code]); return $id ? (int)$id : null; }
    public static function estimateSql(bool $total): string
    {
        $w='CAST(r.width_mm AS DECIMAL(26,12))/1000'; $h='CAST(r.height_mm AS DECIMAL(26,12))/1000';
        $basis="CASE b.quantity_basis WHEN 'fixed' THEN 1 WHEN 'width_m' THEN ($w) WHEN 'height_m' THEN ($h) WHEN 'perimeter_m' THEN 2*(($w)+($h)) WHEN 'area_m2' THEN ($w)*($h) ELSE NULL END";
        return 'ROUND(b.qty_per_unit*(' . $basis . ')' . ($total ? '*r.qty' : '') . ',3)';
    }
    public static function fields(bool $options = false, ?int $project = null): array
    {
        $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'], 'zone_id'=>['label'=>'Zone','rules'=>'nullable|int|min_value:1'], 'product_id'=>['label'=>'Product','rules'=>'required|int|min_value:1'], 'item_code'=>['label'=>'Output item code','rules'=>'required|string|max:60','help'=>'Unique within this project zone; for example TYPE 103.'], 'description'=>['label'=>'Description','rules'=>'required|string|max:190'], 'width_mm'=>['label'=>'Width (mm)','rules'=>'required|decimal|min_value:0.001|max_value:1000000','type'=>'number','min'=>'0.001','max'=>'1000000','step'=>'0.001'], 'height_mm'=>['label'=>'Height (mm)','rules'=>'required|decimal|min_value:0.001|max_value:1000000','type'=>'number','min'=>'0.001','max'=>'1000000','step'=>'0.001'], 'qty'=>['label'=>'Quantity (whole pieces)','rules'=>'required|int|min_value:1|max_value:10000','type'=>'number','min'=>1,'max'=>10000,'step'=>1], 'finish_id'=>['label'=>'Finish','rules'=>'nullable|int|min_value:1'], 'glass_spec'=>['label'=>'Glass specification','rules'=>'nullable|string|max:190'], 'notes'=>['label'=>'Notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['project_id']['options']=P::options(); $f['zone_id']['options']=$project ? self::zones($project) : []; $f['product_id']['options']=ProductRepository::options(); $f['finish_id']['options']=ProductRepository::referenceOptions('finishes'); } return $f;
    }
    public static function zones(int $project): array
    {
        if (!P::find($project) && !self::forProject($project)) { return []; }
        return array_column(DB::all('SELECT id,CONCAT(code,\' · \',name) AS label FROM project_zones WHERE project_id=? AND deleted_at IS NULL ORDER BY code',[$project]),'label','id');
    }
    public static function formFields(array $r): array
    {
        $f=self::fields(true,(int)($r['project_id'] ?? 0));
        if (!empty($r['id'])) { unset($f['project_id']); if (!isset($f['product_id']['options'][$r['product_id']])) { $f['product_id']['options'][$r['product_id']]='Restricted product'; } }
        return $f;
    }
    public static function validate(array $input, ?array $before = null): array
    {
        [$d,$errors]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields()),array_map(fn($f)=>$f['label'],self::fields()));
        foreach (['area_m2','total_area_m2','status','serial','unit_code','label_printed_at','current_location'] as $k) { if (array_key_exists($k,$input)) { $errors[$k]='Areas and tracking fields are server controlled.'; } }
        foreach (['width_mm','height_mm'] as $k) { if (isset($d[$k]) && !preg_match('/^\d+(?:\.\d{1,3})?$/',(string)$d[$k])) { $errors[$k]='Dimensions need at most three decimal places.'; } }
        if (!empty($d['product_id']) && (!$before || (int)$before['product_id']!==(int)$d['product_id']) && !ProductRepository::find((int)$d['product_id'])) { $errors['product_id']='Choose an accessible product.'; }
        if (!empty($d['zone_id']) && !DB::value('SELECT id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL',[$d['zone_id'],$d['project_id'] ?? 0])) { $errors['zone_id']='Choose a live zone of this project.'; }
        if (!empty($d['finish_id']) && !DB::value('SELECT id FROM finishes WHERE id=? AND deleted_at IS NULL',[$d['finish_id']])) { $errors['finish_id']='Choose a live finish.'; }
        if (!empty($d['item_code']) && DB::value('SELECT id FROM project_items WHERE project_id=? AND COALESCE(zone_id,0)=? AND item_code=? AND deleted_at IS NULL AND id<>?',[$d['project_id'] ?? 0,$d['zone_id'] ?? 0,$d['item_code'],$before['id'] ?? 0])) { $errors['item_code']='Output item code is already used in this zone.'; }
        return [$d,$errors];
    }
    public static function round(string $n): string { return bcadd($n,'0.0005',3); }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input,$id,$reason) {
            $before=$id ? self::find($id,self::PREFIX . 'edit',true) : null;
            if ($id && !$before) { throw new HttpException(404,'Output item not found.'); }
            if (!$id && !can(self::PREFIX . 'create')) { throw new HttpException(403,'You cannot create output items.'); }
            [$d,$errors]=self::validate($input,$before); if ($errors) { throw new HttpException(422,implode(' ',$errors)); }
            if ($before && (int)$d['project_id']!==(int)$before['project_id']) { throw new HttpException(409,'The output project is fixed.'); }
            if (!$before && (!P::find((int)$d['project_id']) || !P::find((int)$d['project_id'],self::PREFIX . 'create'))) { throw new HttpException(404,'Project is outside your output creation scope.'); }
            $project=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['project_id']]) ?? throw new HttpException(404,'Project not found.');
            \App\Modules\SiteWorks\SiteWorkRepository::guardOutputs((int)$d['project_id']);
            if ($project['status']!=='active') { throw new HttpException(409,'Output changes require an active project.'); }
            if ($before) { self::assertUntracked($id); }
            DB::one('SELECT id FROM products WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['product_id']]) ?? throw new HttpException(422,'Product is no longer available.');
            if (!empty($d['zone_id'])) { DB::one('SELECT id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL FOR UPDATE',[$d['zone_id'],$d['project_id']]) ?? throw new HttpException(422,'Zone is no longer available.'); }
            if (!empty($d['finish_id'])) { DB::one('SELECT id FROM finishes WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['finish_id']]) ?? throw new HttpException(422,'Finish is no longer available.'); }
            $rawArea=bcdiv(bcmul((string)$d['width_mm'],(string)$d['height_mm'],6),'1000000',12);
            $d['area_m2']=self::round($rawArea); $d['total_area_m2']=self::round(bcmul($rawArea,(string)$d['qty'],12));
            if (bccomp($d['total_area_m2'],'99999999999.999',3)>0) { throw new HttpException(422,'Total output area exceeds supported precision.'); }
            try {
                if ($id) { DB::update('project_items',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('project_item',$id,$before,$d,$reason); }
                else { $id=DB::insert('project_items',$d+['created_by'=>Auth::id()]); Audit::created('project_item',$id,$d); }
            } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null)===1062) { throw new HttpException(422,'Output item code is already used in this zone.'); } throw $e; }
            self::resizeUnits($id,$d,$project,$reason); self::reindex($id); return $id;
        });
    }
    public static function assertUntracked(int $id, bool $deleting = false): void
    {
        if (DB::value("SELECT id FROM project_item_units WHERE project_item_id=? AND deleted_at IS NULL AND (status<>'planned' OR label_printed_at IS NOT NULL) FOR UPDATE",[$id])) { throw new HttpException(409,'Tracked or labelled units lock their output item.'); }
        // Future work-order/shipping references must prevent edits and deletions, even before status changes.
        foreach (DB::all("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='project_items' AND TABLE_NAME<>'project_item_units'") as $fk) {
            $table=$fk['TABLE_NAME']; $column=$fk['COLUMN_NAME'];
            if ($table==='site_measurements' && !$deleting) { continue; }
            if (DB::value("SELECT 1 FROM `$table` WHERE `$column`=? LIMIT 1 FOR UPDATE",[$id])) { throw new HttpException(409,'Linked business records lock this output item.'); }
        }
        foreach (DB::all("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='project_item_units'") as $fk) {
            $table=$fk['TABLE_NAME']; $column=$fk['COLUMN_NAME'];
            if ($table==='site_measurements' && !$deleting) { continue; }
            if (DB::value("SELECT 1 FROM `$table` x JOIN project_item_units u ON u.id=x.`$column` WHERE u.project_item_id=? LIMIT 1 FOR UPDATE",[$id])) { throw new HttpException(409,'Linked business records lock these physical units.'); }
        }
    }
    private static function segment(string $s): string { return substr(trim(preg_replace('/[^A-Z0-9]+/','',strtoupper($s))),0,32) ?: 'ITEM'; }
    private static function resizeUnits(int $id, array $d, array $project, ?string $reason): void
    {
        $units=DB::all('SELECT * FROM project_item_units WHERE project_item_id=? AND deleted_at IS NULL ORDER BY serial FOR UPDATE',[$id]);
        while (count($units)>(int)$d['qty']) { $u=array_pop($units); DB::update('project_item_units',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$u['id']]); Audit::deleted('project_item_unit',(int)$u['id'],$u,$reason ?: 'Output quantity reduced.'); Search::remove('project_item_unit',(int)$u['id']); }
        $serial=(int)DB::value('SELECT serial FROM project_item_units WHERE project_item_id=? ORDER BY serial DESC LIMIT 1 FOR UPDATE',[$id]);
        $zone=$d['zone_id'] ? (string)DB::value('SELECT code FROM project_zones WHERE id=?',[$d['zone_id']]) : 'GENERAL';
        $prefix=self::segment($project['code']) . '-' . self::segment($zone) . '-' . self::segment($d['item_code']) . '-I' . $id;
        while (count($units)<(int)$d['qty']) { ++$serial; $row=['project_item_id'=>$id,'unit_code'=>$prefix . '-' . str_pad((string)$serial,3,'0',STR_PAD_LEFT),'serial'=>$serial,'status'=>'planned','created_by'=>Auth::id()]; $uid=DB::insert('project_item_units',$row); Audit::created('project_item_unit',$uid,$row); Search::index('project_item_unit',...self::unitSearchRow($row+['id'=>$uid])); $units[]=$row; }
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) {
            $r=self::find($id,self::PREFIX . 'delete',true) ?? throw new HttpException(404,'Output item not found.');
            if (DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])!=='active') { throw new HttpException(409,'Output changes require an active project.'); }
            self::assertUntracked($id,true);
            foreach (self::units($id,self::PREFIX . 'delete') as $u) { DB::update('project_item_units',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$u['id']]); Audit::deleted('project_item_unit',(int)$u['id'],$u,$reason); Search::remove('project_item_unit',(int)$u['id']); }
            DB::update('project_items',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]); Audit::deleted('project_item',$id,$r,$reason); Search::remove('project_item',$id);
        });
    }
    public static function units(int $id, string $permission = ''): array
    {
        if (!self::find($id,$permission)) { throw new HttpException(404,'Output item not found.'); }
        return DB::all('SELECT * FROM project_item_units WHERE project_item_id=? AND deleted_at IS NULL ORDER BY serial',[$id]);
    }
    public static function unit(int $id): ?array
    {
        $u=DB::one('SELECT * FROM project_item_units WHERE id=? AND deleted_at IS NULL',[$id]); return $u && self::find((int)$u['project_item_id']) ? $u : null;
    }
    public static function forProject(int $project): array { [$q,$p]=self::scope(); return DB::all("SELECT r.* FROM project_items r JOIN projects p ON p.id=r.project_id WHERE r.project_id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) ORDER BY r.item_code",[$project,...$p]); }
    public static function editable(int $id, string $permission = ''): ?array
    {
        $r=self::find($id,$permission ?: self::PREFIX . 'edit'); if (!$r) { return null; }
        if (DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])!=='active') { return null; }
        try { self::assertUntracked($id,$permission===self::PREFIX . 'delete'); return $r; } catch (HttpException $e) { return null; }
    }
    public static function lockDocuments(int $id): void { $r=self::find($id,self::PREFIX . 'edit',true) ?? throw new HttpException(404,'Output not found.'); self::assertUntracked($id); if (DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])!=='active') { throw new HttpException(409,'Project is not active.'); } }
    public static function estimate(array $r, bool $lock = false): array
    {
        if (!self::find((int)$r['id']) || !ProductRepository::find((int)$r['product_id'])) { return []; }
        $w=bcdiv($r['width_mm'],'1000',12); $h=bcdiv($r['height_mm'],'1000',12); $area=bcmul($w,$h,12); $rows=[];
        foreach (ProductRepository::bom((int)$r['product_id'], $lock) as $b) {
            $basis=match($b['quantity_basis']) { 'fixed'=>'1','width_m'=>$w,'height_m'=>$h,'perimeter_m'=>bcmul(bcadd($w,$h,12),'2',12),'area_m2'=>$area,default=>throw new HttpException(409,'Unsupported BOM quantity basis.') };
            $raw=bcmul($basis,$b['qty_per_unit'],12); $b['estimated_per_piece']=self::round($raw); $b['estimated_total']=self::round(bcmul($raw,(string)$r['qty'],12));
            if (bccomp($b['estimated_total'],'99999999999.999',3)>0) { throw new HttpException(422,'BOM estimate exceeds supported quantity precision.'); } $rows[]=$b;
        } return $rows;
    }
    public static function projectNameSql(): string { [$q,$p]=P::scope('projects.view','op'); foreach ($p as $v) { $q=preg_replace('/\?/',(string)(int)$v,$q,1); } return "(SELECT CONCAT(op.code,' · ',op.name) FROM projects op WHERE op.id=r.project_id AND op.deleted_at IS NULL AND ($q))"; }
    public static function productNameSql(): string { [$q,$p]=ProductRepository::scope('products.view','pr'); foreach ($p as $v) { $q=preg_replace('/\?/',(string)(int)$v,$q,1); } return "(SELECT CONCAT(pr.code,' · ',pr.name) FROM products pr WHERE pr.id=r.product_id AND pr.deleted_at IS NULL AND ($q))"; }
    public static function label(array $r): string { $p=P::find((int)$r['project_id']); return ($p ? $p['code'] . ' · ' : '') . $r['item_code']; }
    public static function rollupSql(): string { return "(SELECT CASE WHEN COUNT(DISTINCT u.status)=1 THEN MAX(u.status) ELSE 'mixed' END FROM project_item_units u WHERE u.project_item_id=r.id AND u.deleted_at IS NULL)"; }
    public static function unitSearchRows(): array { return array_map([self::class,'unitSearchRow'],DB::all('SELECT * FROM project_item_units WHERE deleted_at IS NULL')); }
    public static function unitSearchRow(array $u): array { return [(int)$u['id'],$u['unit_code'],'',t(self::STATUSES[$u['status']] ?? $u['status']),route('outputs.unit',['id'=>$u['id']]),self::PREFIX . 'view']; }
    public static function unitSearchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN (SELECT u.id FROM project_item_units u JOIN project_items r ON r.id=u.project_item_id JOIN projects p ON p.id=r.project_id WHERE u.deleted_at IS NULL AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p]; }
    public static function searchRows(): array { return array_map([self::class,'searchRow'],DB::all('SELECT * FROM project_items WHERE deleted_at IS NULL')); }
    public static function searchRow(array $r): array { return [(int)$r['id'],$r['item_code'],$r['description'],$r['width_mm'] . ' × ' . $r['height_mm'],route('outputs.show',['id'=>$r['id']]),self::PREFIX . 'view']; }
    public static function reindex(int $id): void { $r=DB::one('SELECT * FROM project_items WHERE id=? AND deleted_at IS NULL',[$id]); if ($r) { Search::index('project_item',...self::searchRow($r)); } }
    public static function searchVisibility(): array { [$q,$p]=self::scope(); return ["entity_id IN (SELECT r.id FROM project_items r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p]; }
}
