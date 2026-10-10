<?php
declare(strict_types=1);
namespace App\Modules\Production;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Permission,Search};
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\Outputs\OutputRepository as O;
use App\Modules\Fabrication\FabricationRepository as F;
final class ProductionRepository
{
 public const PREFIX='production.';
 public const STATES=['planned'=>'Planned','cutting'=>'Cutting','fabricated'=>'Fabricated','assembled'=>'Assembled','ready'=>'Ready'];
 public const STAGES=['cutting'=>'Cutting','fabrication'=>'Fabrication','assembly'=>'Assembly / glazing','quality'=>'Final quality check'];
 public const FROM='production_units r JOIN work_orders wo ON wo.id=r.work_order_id JOIN work_order_items wi ON wi.id=r.work_order_item_id JOIN project_item_units u ON u.id=r.project_item_unit_id JOIN project_items o ON o.id=u.project_item_id JOIN projects p ON p.id=r.project_id';
 public static function scope(string $verb='view'): array {
  [$q,$p]=W::scope(self::PREFIX.$verb,'wo');[$w,$wp]=W::scope(W::PREFIX.'view','wo');[$o,$op]=O::scope(O::PREFIX.'view','o');
  return ["r.deleted_at IS NULL AND ($q) AND ($w) AND ($o) AND wo.deleted_at IS NULL AND wi.deleted_at IS NULL AND u.deleted_at IS NULL AND o.deleted_at IS NULL AND p.deleted_at IS NULL",[...$p,...$wp,...$op]];
 }
 private static function permissions(string $verb): bool {return can(self::PREFIX.$verb)&&can(W::PREFIX.'view')&&can(O::PREFIX.'view');}
 public static function find(int $id,string $verb='view',bool $lock=false): ?array {
  if(!self::permissions($verb)||($verb!=='view'&&!self::find($id)))return null;[$q,$p]=self::scope($verb);$sql='SELECT r.*,u.unit_code,u.project_item_id,wo.number AS work_order,wo.revision,wo.expected_delivery,wo.status AS wo_status,wo.is_current,wi.item_code,wi.description,wi.width_mm,wi.height_mm,p.code AS project_code,p.name AS project FROM '.self::FROM." WHERE r.id=? AND ($q)";
  $r=DB::one($sql,[$id,...$p]);if(!$r||!$lock)return $r;DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$r['project_id']]);return DB::one($sql.' FOR UPDATE',[$id,...$p]);
 }
 public static function workOrder(int $id,string $verb='view',bool $lock=false): array {
  if(!self::permissions($verb))throw new HttpException(403,'Production and source view permissions required.');
  $w=W::find($id,'view',$lock)??throw new HttpException(404,'Work order unavailable.');
  if($verb!=='view')self::workOrder($id,'view');[$q,$p]=W::scope(self::PREFIX.$verb,'r');if(!DB::value("SELECT r.id FROM work_orders r WHERE r.id=? AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]))throw new HttpException(404,'Work order outside production scope.');return $w;
 }
 public static function workOrders(): array {if(!self::permissions('view'))return [];[$q,$p]=W::scope(self::PREFIX.'view');[$w,$wp]=W::scope();return array_column(DB::all("SELECT r.id,CONCAT(r.number,' · Rev ',r.revision) AS label FROM work_orders r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND r.is_current=1 AND r.status='approved' AND ($q) AND ($w) ORDER BY r.number",[...$p,...$wp]),'label','id');}
 private static function active(array $w): void {if($w['status']!=='approved'||!$w['is_current']||DB::value('SELECT status FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$w['project_id']])!=='active')throw new HttpException(409,'Current approved work order on an active project required.');}
 public static function lines(int $wo): array {self::workOrder($wo);return array_values(array_filter(W::lines($wo),fn($l)=>O::find((int)$l['project_item_id'])!==null));}
 public static function eligible(int $wo,int $line): array {self::workOrder($wo);$l=DB::one('SELECT * FROM work_order_items WHERE id=? AND work_order_id=? AND deleted_at IS NULL',[$line,$wo]);if(!$l||!O::find((int)$l['project_item_id']))return [];if((int)DB::value('SELECT COUNT(*) FROM production_units WHERE work_order_item_id=? AND deleted_at IS NULL',[$line])>=(int)$l['qty'])return [];return DB::all("SELECT u.id,u.unit_code FROM project_item_units u WHERE u.project_item_id=? AND u.deleted_at IS NULL AND u.status='planned' AND NOT EXISTS(SELECT 1 FROM production_logs pl JOIN production_units pu ON pu.id=pl.production_unit_id WHERE pu.project_item_unit_id=u.id) AND NOT EXISTS(SELECT 1 FROM production_units pu WHERE pu.deleted_at IS NULL AND pu.project_item_unit_id=u.id AND pu.discipline=(SELECT discipline FROM work_orders WHERE id=?)) ORDER BY u.serial",[$l['project_item_id'],$wo]);}
 public static function assign(int $wo,int $line,array $units,string $reason): array {
  W::reason($reason);if(!$units||count($units)>200)throw new HttpException(422,'Select 1–200 physical units.');
  if(count(array_unique($units))!==count($units))throw new HttpException(422,'Duplicate physical units.');
  return DB::transaction(function()use($wo,$line,$units,$reason){$w=self::workOrder($wo,'assign',true);self::active($w);
   $l=DB::one('SELECT * FROM work_order_items WHERE id=? AND work_order_id=? AND deleted_at IS NULL FOR UPDATE',[$line,$wo])??throw new HttpException(422,'Choose a work-order output.');
   O::find((int)$l['project_item_id'])??throw new HttpException(404,'Output outside view scope.');
   $used=count(DB::all('SELECT id FROM production_units WHERE work_order_item_id=? AND deleted_at IS NULL FOR UPDATE',[$line]));if($used+count($units)>(int)$l['qty'])throw new HttpException(409,'Assignments exceed the complete work-order output quantity.');
   sort($units,SORT_NUMERIC);$ids=[];foreach($units as $uid){if(!ctype_digit((string)$uid)||(int)$uid<1)throw new HttpException(422,'Invalid physical unit.');
    $u=DB::one('SELECT * FROM project_item_units WHERE id=? AND project_item_id=? AND deleted_at IS NULL FOR UPDATE',[$uid,$l['project_item_id']])??throw new HttpException(422,'Physical unit does not belong to this output.');
    if($u['status']!=='planned'||DB::value('SELECT pl.id FROM production_logs pl JOIN production_units pu ON pu.id=pl.production_unit_id WHERE pu.project_item_unit_id=? LIMIT 1 FOR UPDATE',[$uid]))throw new HttpException(409,'Assign every required discipline before any production starts.');
    if(DB::value('SELECT id FROM production_units WHERE project_item_unit_id=? AND discipline=? AND deleted_at IS NULL FOR UPDATE',[$uid,$w['discipline']]))throw new HttpException(409,'This physical unit is already assigned in this discipline.');
    $d=['work_order_id'=>$wo,'work_order_item_id'=>$line,'project_id'=>$w['project_id'],'project_item_unit_id'=>$uid,'discipline'=>$w['discipline'],'created_by'=>Auth::id()];$id=DB::insert('production_units',$d);Audit::created('production_unit',$id,$d+['reason'=>$reason]);$ids[]=$id;self::reindex($id);
   }return $ids;
  });
 }
 public static function release(int $id,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$reason){$r=self::find($id,'assign',true)??throw new HttpException(404,'Assignment unavailable.');$w=self::workOrder((int)$r['work_order_id'],'assign',true);self::active($w);if($r['status']!=='planned'||DB::value('SELECT l.id FROM production_logs l JOIN production_units pu ON pu.id=l.production_unit_id WHERE pu.project_item_unit_id=? LIMIT 1 FOR UPDATE',[$r['project_item_unit_id']])||DB::value('SELECT id FROM production_label_items WHERE production_unit_id=? FOR UPDATE',[$id]))throw new HttpException(409,'Started or labelled assignments must be retained.');DB::update('production_units',['deleted_at'=>date('Y-m-d H:i:s')],'id=?',[$id]);Audit::deleted('production_unit',$id,$r,$reason);Search::remove('production_unit',$id);});}
 public static function logs(int $id): array {self::find($id)??throw new HttpException(404,'Production unit unavailable.');return DB::all('SELECT l.*,s.name AS starter,c.name AS completer FROM production_logs l LEFT JOIN users s ON s.id=l.started_by LEFT JOIN users c ON c.id=l.completed_by WHERE l.production_unit_id=? ORDER BY l.id',[$id]);}
 private static function sources(array $r): array {
  $w=self::workOrder((int)$r['work_order_id'],'record',true);self::active($w);
  foreach(DB::all('SELECT m.* FROM mtos m JOIN work_order_mtos wm ON wm.mto_id=m.id WHERE wm.work_order_id=? FOR UPDATE',[$w['id']]) as $m)if($m['deleted_at']||!$m['is_current']||$m['status']!=='approved')throw new HttpException(409,'Linked MTO is no longer current and approved.');
  $plans=DB::all('SELECT f.* FROM fabrication_plans f WHERE f.work_order_id=? AND f.deleted_at IS NULL AND f.is_current=1 FOR UPDATE',[$w['id']]);
  foreach($plans as $f)if($f['status']!=='approved'||!F::find((int)$f['id']))throw new HttpException(409,'All linked current fabrication instructions must be approved and accessible before production.');return $plans;
 }
 public static function start(int $id,string $stage,string $location,string $notes,string $reason): int {
  W::reason($reason);if(!isset(self::STAGES[$stage])||trim($location)===''||mb_strlen($location)>190||mb_strlen($notes)>5000)throw new HttpException(422,'Choose a stage and give a location of up to 190 characters and notes up to 5000 characters.');
  return DB::transaction(function()use($id,$stage,$location,$notes,$reason){$r=self::find($id,'record',true)??throw new HttpException(404,'Production unit unavailable.');self::sources($r);$steps=array_keys(self::STAGES);$rank=array_search($r['status'],array_keys(self::STATES),true);
   if($rank===false||$rank>=4||$steps[$rank]!==$stage)throw new HttpException(409,'Start the next production stage in order.');
   if(DB::value('SELECT id FROM production_logs WHERE production_unit_id=? AND (status<>\'completed\' OR stage=?) FOR UPDATE',[$id,$stage]))throw new HttpException(409,'A stage is already active or recorded.');
   $handover=$stage==='cutting'?MaterialHandoverRepository::requireReady((int)$r['work_order_id']):null;
   $d=['material_indent_id'=>$handover,'production_unit_id'=>$id,'stage'=>$stage,'location'=>trim($location),'notes'=>$notes,'started_at'=>date('Y-m-d H:i:s'),'started_by'=>Auth::id(),'created_by'=>Auth::id()];$log=DB::insert('production_logs',$d);Audit::created('production_log',$log,$d+['reason'=>$reason]);
   // Cutting is visible as soon as physical work starts; later stages advance on completion.
   if($stage==='cutting'){DB::update('production_units',['status'=>'cutting'],'id=?',[$id]);Audit::updated('production_unit',$id,$r,['status'=>'cutting'],$reason);}self::refreshUnit((int)$r['project_item_unit_id'],$location);self::reindex($id);return $log;
  });
 }
 public static function complete(int $id,int $log,string $reason): ?int {
  W::reason($reason);return DB::transaction(function()use($id,$log,$reason){$r=self::find($id,'record',true)??throw new HttpException(404,'Production unit unavailable.');self::sources($r);
   $l=DB::one('SELECT * FROM production_logs WHERE id=? AND production_unit_id=? FOR UPDATE',[$log,$id])??throw new HttpException(404,'Production stage unavailable.');if($l['status']!=='active')throw new HttpException(409,'Only an active stage can finish.');$now=date('Y-m-d H:i:s');
   if(date('Y-m-d')>$r['expected_delivery']){$a=Approval::request('production_late','production_log',$log,'Late production completion · '.$r['unit_code'],['reason'=>$reason,'url'=>route('production.show',['id'=>$id])]);$d=['status'=>'pending','completion_requested_at'=>$now,'approval_id'=>$a];DB::update('production_logs',$d,'id=?',[$log]);Audit::updated('production_log',$log,$l,$d,$reason);return $a;}
   self::finish($r,$l,$now,Auth::id(),$reason);return null;
  });
 }
 private static function finish(array $r,array $l,string $at,int $by,string $reason): void {
  $d=['status'=>'completed','completed_at'=>$at,'completion_requested_at'=>$at,'completed_by'=>$by];DB::update('production_logs',$d,'id=?',[$l['id']]);Audit::updated('production_log',(int)$l['id'],$l,$d,$reason);
  $state=match($l['stage']){'cutting'=>'cutting','fabrication'=>'fabricated','assembly'=>'assembled','quality'=>'ready'};DB::update('production_units',['status'=>$state],'id=?',[$r['id']]);Audit::updated('production_unit',(int)$r['id'],$r,['status'=>$state],$reason);self::refreshUnit((int)$r['project_item_unit_id'],$l['location']);self::reindex((int)$r['id']);
 }
 public static function logRecord(int $log,string $verb='view'): ?array {$l=DB::one('SELECT * FROM production_logs WHERE id=?',[$log]);return $l&&self::find((int)$l['production_unit_id'],$verb)?$l:null;}
 public static function decide(array $a,bool $yes): void {
  $l=DB::one('SELECT * FROM production_logs WHERE id=?',[$a['entity_id']])??throw new HttpException(404,'Stage unavailable.');$r=self::find((int)$l['production_unit_id'],'view',true)??throw new HttpException(404,'Stage outside approval scope.');
  $l=DB::one('SELECT * FROM production_logs WHERE id=? FOR UPDATE',[$l['id']]);if($l['status']!=='pending'||(int)$l['approval_id']!==(int)$a['id'])throw new HttpException(409,'Stale completion review.');
  if($yes){self::sourcesForApproval($r);self::finish($r,$l,$l['completion_requested_at'],(int)$a['requested_by'],$a['decision_note']??'Late completion approved.');}
  else{$d=['status'=>'active'];DB::update('production_logs',$d,'id=?',[$l['id']]);Audit::updated('production_log',(int)$l['id'],$l,$d,$a['decision_note']??'Late completion rejected or withdrawn.');}
 }
 private static function sourcesForApproval(array $r): void {
  // Approvers need source visibility, not the operator's record permission.
  $w=W::find((int)$r['work_order_id'],'view',true)??throw new HttpException(404,'Work order unavailable.');self::active($w);
  foreach(DB::all('SELECT m.* FROM mtos m JOIN work_order_mtos wm ON wm.mto_id=m.id WHERE wm.work_order_id=? FOR UPDATE',[$w['id']]) as $m)if($m['deleted_at']||!$m['is_current']||$m['status']!=='approved')throw new HttpException(409,'Linked MTO changed before completion approval.');
  foreach(DB::all('SELECT f.id,f.status FROM fabrication_plans f WHERE f.work_order_id=? AND f.is_current=1 AND f.deleted_at IS NULL FOR UPDATE',[$w['id']]) as $f)if($f['status']!=='approved'||!F::find((int)$f['id']))throw new HttpException(409,'Fabrication instructions unavailable.');
 }
 private static function refreshUnit(int $uid,string $location): void {
  $before=DB::one('SELECT * FROM project_item_units WHERE id=? FOR UPDATE',[$uid]);$rows=DB::all('SELECT status FROM production_units WHERE project_item_unit_id=? AND deleted_at IS NULL FOR UPDATE',[$uid]);$rank=4;foreach($rows as $r)$rank=min($rank,(int)array_search($r['status'],array_keys(self::STATES),true));
  $d=['status'=>array_keys(self::STATES)[$rank],'current_location'=>$location,'updated_by'=>Auth::id()];DB::update('project_item_units',$d,'id=?',[$uid]);Audit::updated('project_item_unit',$uid,$before,$d,'Production stage recorded.');$u=array_replace($before,$d);Search::index('project_item_unit',...O::unitSearchRow($u));
 }
 public static function guardWorkOrder(int $wo): void {if(DB::value('SELECT id FROM production_units WHERE work_order_id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$wo]))throw new HttpException(409,'Physical-unit assignments protect this work-order revision.');}
 public static function guardMto(int $mto): void {if(DB::value('SELECT pu.id FROM production_units pu JOIN work_order_mtos wm ON wm.work_order_id=pu.work_order_id WHERE wm.mto_id=? AND pu.deleted_at IS NULL LIMIT 1 FOR UPDATE',[$mto]))throw new HttpException(409,'Physical-unit assignments protect this MTO revision.');}
 public static function guardFabrication(int $wo): void {if(DB::value('SELECT l.id FROM production_logs l JOIN production_units pu ON pu.id=l.production_unit_id WHERE pu.work_order_id=? LIMIT 1 FOR UPDATE',[$wo]))throw new HttpException(409,'Production has started. Retain the fabrication instructions.');}
 public static function labelBatch(int $wo,array $ids,int $copies,string $reason): int {
  W::reason($reason);foreach($ids as $id)if(!ctype_digit((string)$id)||(int)$id<1)throw new HttpException(422,'Choose existing assignment records.');if(!$ids||count(array_unique($ids))!==count($ids)||$copies<1||$copies>10||count($ids)*$copies>200)throw new HttpException(422,'Select distinct assigned units, 1–10 copies, and at most 200 labels.');
  return DB::transaction(function()use($wo,$ids,$copies,$reason){$w=self::workOrder($wo,'labels',true);self::active($w);$p=DB::one('SELECT code,name FROM projects WHERE id=?',[$w['project_id']]);$batch=DB::insert('production_label_batches',['work_order_id'=>$wo,'project_id'=>$w['project_id'],'copies'=>$copies,'reason'=>$reason,'created_by'=>Auth::id()]);
   foreach($ids as $id){$r=self::find((int)$id,'labels',true)??throw new HttpException(404,'Assigned unit outside label scope.');if((int)$r['work_order_id']!==$wo)throw new HttpException(422,'All labels must belong to this work order.');
    $d=['batch_id'=>$batch,'production_unit_id'=>$id,'project_item_unit_id'=>$r['project_item_unit_id'],'unit_code'=>$r['unit_code'],'project_code'=>$p['code'],'project_name'=>$p['name'],'item_code'=>$r['item_code'],'description'=>$r['description'],'width_mm'=>$r['width_mm'],'height_mm'=>$r['height_mm'],'work_order'=>$w['number'],'revision'=>$w['revision'],'discipline'=>$w['discipline']];$item=DB::insert('production_label_items',$d);Audit::created('production_label_item',$item,$d);
    $u=DB::one('SELECT * FROM project_item_units WHERE id=? FOR UPDATE',[$r['project_item_unit_id']]);if(!$u['label_printed_at']){$delta=['label_printed_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()];DB::update('project_item_units',$delta,'id=?',[$u['id']]);Audit::updated('project_item_unit',(int)$u['id'],$u,$delta,'First label PDF generated; physical printing is not confirmed.');}
   }Audit::created('production_label_batch',$batch,['work_order_id'=>$wo,'copies'=>$copies,'units'=>count($ids),'reason'=>$reason]);return $batch;
  });
 }
 public static function batch(int $id,string $verb='view'): ?array {$b=DB::one('SELECT * FROM production_label_batches WHERE id=?',[$id]);if(!$b)return null;[$q,$p]=W::scope(self::PREFIX.$verb,'b');if(!DB::value("SELECT b.id FROM production_label_batches b WHERE b.id=? AND ($q)",[$id,...$p]))return null;try{self::workOrder((int)$b['work_order_id'],$verb);}catch(HttpException $e){return null;}foreach(DB::all('SELECT production_unit_id FROM production_label_items WHERE batch_id=?',[$id]) as $l)if(!self::find((int)$l['production_unit_id'],$verb))return null;return $b;}
 public static function labelItems(int $id): array {self::batch($id)??throw new HttpException(404,'Label batch unavailable.');return DB::all('SELECT * FROM production_label_items WHERE batch_id=? ORDER BY id',[$id]);}
 public static function forUnit(int $uid): array {if(!self::permissions('view'))return [];[$q,$p]=self::scope();return DB::all('SELECT r.id,r.discipline,r.status,wo.number AS work_order FROM '.self::FROM." WHERE r.project_item_unit_id=? AND ($q) ORDER BY r.id",[$uid,...$p]);}
 public static function forWorkOrder(int $wo): array {if(!self::permissions('view'))return [];[$q,$p]=self::scope();return DB::all('SELECT r.id,u.unit_code,r.status FROM '.self::FROM." WHERE r.work_order_id=? AND ($q) ORDER BY u.unit_code",[$wo,...$p]);}
 public static function deadlineRows(): array {if(!self::permissions('view'))return [];[$q,$p]=self::scope();return array_map(fn($r)=>['key'=>'production:'.$r['id'],'title'=>$r['unit_code'].' · '.$r['discipline'],'date'=>$r['expected_delivery'],'status'=>t(self::STATES[$r['status']]),'url'=>route('production.show',['id'=>$r['id']])],DB::all('SELECT r.id,r.status,r.discipline,u.unit_code,wo.expected_delivery FROM '.self::FROM." WHERE ($q) AND p.status='active' AND r.status<>'ready' AND wo.expected_delivery<=? ORDER BY wo.expected_delivery",[...$p,date('Y-m-d',strtotime('+14 days'))]));}
 public static function searchRow(array $r): array {return [(int)$r['id'],$r['unit_code'].' · '.$r['discipline'],$r['work_order'],t(self::STATES[$r['status']]),route('production.show',['id'=>$r['id']]),self::PREFIX.'view'];}
 public static function reindex(int $id): void {$r=DB::one('SELECT r.*,u.unit_code,wo.number AS work_order FROM production_units r JOIN project_item_units u ON u.id=r.project_item_unit_id JOIN work_orders wo ON wo.id=r.work_order_id WHERE r.id=? AND r.deleted_at IS NULL',[$id]);if($r)Search::index('production_unit',...self::searchRow($r));}
 public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT r.*,u.unit_code,wo.number AS work_order FROM production_units r JOIN project_item_units u ON u.id=r.project_item_unit_id JOIN work_orders wo ON wo.id=r.work_order_id WHERE r.deleted_at IS NULL'));}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT r.id FROM '.self::FROM." WHERE ($q))",$p];}
 public static function importRow(array $row): array {$wo=(int)DB::value('SELECT id FROM work_orders WHERE number=? AND is_current=1 AND deleted_at IS NULL',[$row['work_order_number']??'']);self::workOrder($wo,'import');$u=DB::one('SELECT * FROM project_item_units WHERE unit_code=? AND deleted_at IS NULL',[$row['unit_code']??''])??throw new HttpException(422,'Existing accessible physical unit code required.');$line=(int)DB::value('SELECT id FROM work_order_items WHERE work_order_id=? AND project_item_id=? AND deleted_at IS NULL',[$wo,$u['project_item_id']]);if(!$line||!O::find((int)$u['project_item_id']))throw new HttpException(422,'Unit must belong to a visible work-order output.');return [$wo,$line,(int)$u['id']];}
}
