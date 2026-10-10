<?php
declare(strict_types=1);
namespace App\Modules\WorkOrders;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Permission,Search,Validator};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Outputs\OutputRepository as O;
use App\Modules\Products\ProductRepository;
use App\Modules\Mto\MtoRepository as M;
final class WorkOrderRepository
{
 public const PREFIX='technical.work_orders.';
 public const DISCIPLINES=['AL'=>'Aluminium','GL'=>'Glass','FL'=>'Flashing','GI'=>'Galvanized iron','ST'=>'Steel','SP'=>'Special works','BR'=>'Brackets'];
 public const TYPES=['sample'=>'Sample','new'=>'New','change'=>'Change','rejection'=>'Rejection','variation'=>'Variation'];
 public const ROUTES=['fab_aluminium'=>'Aluminium fabrication','fab_steel_sheet'=>'Steel / sheet fabrication','store'=>'Store','assembly'=>'Assembly','galvanizing'=>'Galvanizing','coating'=>'Coating','site'=>'Site','glass_fabrication'=>'Glass fabrication','finish'=>'Finish','other'=>'Other'];
 public const DELIVERY=['factory'=>'Factory','site'=>'Site','other'=>'Other'];
 public static function scope(string $permission='',string $alias='r'): array {
  $permission=$permission?:self::PREFIX.'view';
  if(Permission::scope($permission)==='assigned'){[$q,$p]=P::scope($permission,'wp');return ["EXISTS(SELECT 1 FROM projects wp WHERE wp.id=$alias.project_id AND wp.deleted_at IS NULL AND ($q))",$p];}
  return Permission::scopeSql($permission,['owner'=>"$alias.created_by"]);
 }
 public static function find(int $id,string $verb='view',bool $lock=false): ?array {
  $permission=self::PREFIX.$verb;if(!can($permission))return null;[$q,$p]=self::scope($permission);
  $r=DB::one("SELECT r.* FROM work_orders r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)",[$id,...$p]);
  if(!$r||!$lock)return $r;
  DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$r['project_id']]);
  return DB::one("SELECT r.* FROM work_orders r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) FOR UPDATE",[$id,...$p]);
 }
 public static function reason(string $reason): void {if(mb_strlen(trim($reason))<(int)setting('justification.min_length',15)||mb_strlen($reason)>1000)throw new HttpException(422,'Give a reason of 15–1000 characters.');}
 public static function fields(int $project=0): array {
  $f=['project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1','options'=>P::options()],
   'zone_id'=>['label'=>'Zone','rules'=>'nullable|int|min_value:1','options'=>$project?O::zones($project):[]],
   'discipline'=>['label'=>'Discipline','rules'=>'required|in:'.implode(',',array_keys(self::DISCIPLINES)),'options'=>self::DISCIPLINES],
   'date'=>['label'=>'Work order date','rules'=>'required|date','type'=>'date'],
   'attention_to'=>['label'=>'Attention to','rules'=>'nullable|string|max:190'],
   'location_ref'=>['label'=>'Location reference / villa numbers','rules'=>'required|string|max:500'],
   'repeat_count'=>['label'=>'Number of identical locations','rules'=>'required|int|min_value:1|max_value:10000','type'=>'number','min'=>1,'max'=>10000,'help'=>'Output quantities per location are multiplied by this number.'],
   'order_type'=>['label'=>'Order type','rules'=>'required|in:'.implode(',',array_keys(self::TYPES)),'options'=>self::TYPES],
   'other_route'=>['label'=>'Other processing route','rules'=>'nullable|string|max:190'],
   'deliver_to'=>['label'=>'Deliver to','rules'=>'required|in:factory,site,other','options'=>self::DELIVERY],
   'other_delivery'=>['label'=>'Other delivery destination','rules'=>'nullable|string|max:190'],
   'expected_start'=>['label'=>'Expected start date','rules'=>'nullable|date','type'=>'date'],
   'expected_delivery'=>['label'=>'Expected delivery date','rules'=>'required|date','type'=>'date'],
   'expected_installation'=>['label'=>'Expected installation date','rules'=>'nullable|date','type'=>'date'],
   'related_glass_ref'=>['label'=>'Related glass order reference','rules'=>'nullable|string|max:190'],
   'notes'=>['label'=>'Notes','rules'=>'nullable|string|max:5000','textarea'=>true]];return $f;
 }
 private static function project(int $id): array { $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id])??throw new HttpException(404,'Project unavailable.');if($p['status']!=='active')throw new HttpException(409,'Work orders require an active project.');return $p; }
 private static function draft(int $id,string $verb='edit'): array {$r=self::find($id,$verb,true)??throw new HttpException(404,'Work order unavailable.');self::project((int)$r['project_id']);if($r['status']!=='draft'||!$r['is_current'])throw new HttpException(409,'Only the current draft can be changed.');return $r;}
 public static function editable(int $id): ?array {$r=self::find($id,'edit');return $r&&$r['is_current']&&$r['status']==='draft'&&DB::value('SELECT status FROM projects WHERE id=?',[$r['project_id']])==='active'?$r:null;}
 public static function lockDocuments(int $id): void {self::draft($id);}
 public static function mtoOptions(int $project): array {
  if(!$project||!can(M::PREFIX.'view'))return [];[$q,$p]=M::scope();
  return array_column(DB::all("SELECT r.id,CONCAT(s.number,' · Rev ',r.revision) AS label FROM mtos r JOIN mto_series s ON s.id=r.series_id WHERE r.project_id=? AND r.status='approved' AND r.is_current=1 AND r.deleted_at IS NULL AND s.deleted_at IS NULL AND ($q)",[$project,...$p]),'label','id');
 }
 public static function mtos(int $id): array {return DB::all('SELECT * FROM work_order_mtos WHERE work_order_id=? ORDER BY id',[$id]);}
 private static function validateMtos(array $ids,int $project,?int $zone): array {
  sort($ids,SORT_NUMERIC);$rows=[];foreach($ids as $id){if(!is_scalar($id)||!ctype_digit((string)$id)||!can(M::PREFIX.'view'))throw new HttpException(422,'Choose accessible approved MTOs.');
   $m=M::find((int)$id,'',true);if(!$m||(int)$m['project_id']!==$project||($m['zone_id']&&$zone&&(int)$m['zone_id']!==$zone)||$m['status']!=='approved'||!$m['is_current'])throw new HttpException(409,'MTO must be a current approved revision for this project and zone.');
   $rows[(int)$id]=['mto_id'=>(int)$id,'reference'=>$m['number'].' · Rev '.$m['revision']];
  }return array_values($rows);
 }
 public static function save(array $input,?int $id=null,string $reason=''): int {
  return DB::transaction(function()use($input,$id,$reason){
   if($id){self::reason($reason);$before=self::draft($id);}else{$before=null;if(!can(self::PREFIX.'create'))throw new HttpException(403,'Cannot create work orders.');}
   $f=self::fields();
   [$d,$errors]=Validator::make($input,array_map(fn($f)=>$f['rules'],$f),array_map(fn($f)=>$f['label'],$f));
   if($errors)throw new HttpException(422,implode(' ',$errors));
   if($before&&(int)$d['project_id']!==(int)$before['project_id'])throw new HttpException(409,'The project is fixed.');
   if(!$before&&(!P::find((int)$d['project_id'])||!P::find((int)$d['project_id'],self::PREFIX.'create')))throw new HttpException(404,'Project outside creation scope.');
   $project=self::project((int)$d['project_id']);
   if($d['zone_id']&&!DB::value('SELECT id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL',[$d['zone_id'],$d['project_id']]))throw new HttpException(422,'Choose a zone of this project.');
   if($before&&self::rawLines($id)&&($before['zone_id']!=$d['zone_id']||$before['discipline']!==$d['discipline']||(int)$before['repeat_count']!==(int)$d['repeat_count']))throw new HttpException(409,'Remove output lines before changing zone, discipline or location count.');
   $routes=$input['routes']??[];if(!is_array($routes)||!$routes||array_filter($routes,fn($route)=>!is_string($route))||array_diff($routes,array_keys(self::ROUTES)))throw new HttpException(422,'Choose at least one processing route.');
   if(in_array('other',$routes,true)&&empty($d['other_route']))throw new HttpException(422,'Describe the other processing route.');
   if($d['deliver_to']==='other'&&empty($d['other_delivery']))throw new HttpException(422,'Describe the other delivery destination.');
   if(($d['expected_start']&&$d['expected_start']>$d['expected_delivery'])||($d['expected_installation']&&$d['expected_installation']<$d['expected_delivery']))throw new HttpException(422,'Dates must follow start, delivery, installation order.');
   $ids=$input['mto_ids']??[];if(!is_array($ids))throw new HttpException(422,'Invalid MTO selection.');$mtos=self::validateMtos($ids,(int)$d['project_id'],$d['zone_id']?(int)$d['zone_id']:null);
   $d['routes_json']=json_encode(array_values(array_unique($routes)));
   if($id){DB::update('work_orders',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('work_order',$id,$before,$d,$reason);}
   else{$zone=$d['zone_id']?DB::value('SELECT code FROM project_zones WHERE id=?',[$d['zone_id']]):'GENERAL';$d['number']=Numbering::next('work_order',['project'=>$project['code'],'zone'=>$zone,'discipline'=>$d['discipline']]);$id=DB::insert('work_orders',$d+['created_by'=>Auth::id()]);Audit::created('work_order',$id,$d);}
   $old=self::mtos($id);DB::run('DELETE FROM work_order_mtos WHERE work_order_id=?',[$id]);foreach($mtos as $m)DB::insert('work_order_mtos',$m+['work_order_id'=>$id]);Audit::log('work_order',$id,'mto_links', $old,$mtos,$reason?:null);self::reindex($id);return $id;
  });
 }
 public static function rawLines(int $id): array {return DB::all('SELECT * FROM work_order_items WHERE work_order_id=? AND deleted_at IS NULL ORDER BY id',[$id]);}
 public static function lines(int $id): array {if(!self::find($id))throw new HttpException(404,'Work order unavailable.');return self::rawLines($id);}
 public static function outputOptions(array $r): array {if(!can(O::PREFIX.'view'))return [];$out=[];foreach(O::forProject((int)$r['project_id']) as $o){if(($r['zone_id']??null)&&$o['zone_id']!=$r['zone_id'])continue;$out[$o['id']]=$o['item_code'].' · '.$o['description'].' · '.$o['width_mm'].' × '.$o['height_mm'].' mm';}return $out;}
 private static function capacity(array $r,int $output,string $qty,?int $line=null): void {
  $o=DB::one('SELECT * FROM project_items WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$output])??throw new HttpException(409,'Output no longer available.');
  // Project lock serializes all claims, including drafts and revision replacement.
  $rows=DB::all("SELECT l.qty FROM work_order_items l JOIN work_orders w ON w.id=l.work_order_id WHERE l.project_item_id=? AND l.deleted_at IS NULL AND w.deleted_at IS NULL AND w.is_current=1 AND w.discipline=? AND l.id<>? FOR UPDATE",[$output,$r['discipline'],$line??0]);
  $used='0';foreach($rows as $l)$used=bcadd($used,$l['qty'],3);
  if(bccomp(bcadd($used,$qty,3),(string)$o['qty'],3)>0)throw new HttpException(409,'Work order quantities exceed this output quantity for the discipline.');
 }
 public static function saveLine(int $id,array $input): int {
  return DB::transaction(function()use($id,$input){$r=self::draft($id);
   [$d,$errors]=Validator::make($input,['project_item_id'=>'required|int|min_value:1','qty_per_location'=>'required|int|min_value:1|max_value:10000','notes'=>'nullable|string|max:1000']);if($errors)throw new HttpException(422,implode(' ',$errors));
   if(!can(O::PREFIX.'view'))throw new HttpException(403,'Output access required.');$o=O::find((int)$d['project_item_id'],'',true)??throw new HttpException(404,'Output unavailable.');
   if((int)$o['project_id']!==(int)$r['project_id']||($r['zone_id']&&$o['zone_id']!=$r['zone_id']))throw new HttpException(422,'Choose an output of this project and zone.');
   if(DB::value('SELECT id FROM work_order_items WHERE work_order_id=? AND project_item_id=? AND deleted_at IS NULL',[$id,$o['id']]))throw new HttpException(422,'Output already listed. Remove it before replacing quantities.');
   $product=can('products.view')?ProductRepository::find((int)$o['product_id']):null;if(!$product)throw new HttpException(404,'Product unavailable.');
   $qty=bcmul((string)$d['qty_per_location'],(string)$r['repeat_count'],3);self::capacity($r,(int)$o['id'],$qty);
   $area=O::round(bcdiv(bcmul(bcmul($o['width_mm'],$o['height_mm'],6),$qty,9),'1000000',12));
   if(bccomp($area,'99999999999.999',3)>0)throw new HttpException(422,'Area exceeds supported precision.');
   $row=$d+['work_order_id'=>$id,'item_code'=>$o['item_code'],'item_type'=>$product['code'].' · '.$product['name'],'description'=>$o['description'],'width_mm'=>$o['width_mm'],'height_mm'=>$o['height_mm'],'qty'=>$qty,'area_m2'=>$area,'created_by'=>Auth::id()];
   $line=DB::insert('work_order_items',$row);Audit::created('work_order_item',$line,$row);self::totals($id);return $line;
  });
 }
 public static function removeLine(int $id,int $line,string $reason): void {self::reason($reason);DB::transaction(function()use($id,$line,$reason){self::draft($id);$l=DB::one('SELECT * FROM work_order_items WHERE id=? AND work_order_id=? AND deleted_at IS NULL FOR UPDATE',[$line,$id])??throw new HttpException(404,'Line unavailable.');DB::update('work_order_items',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$line]);Audit::deleted('work_order_item',$line,$l,$reason);self::totals($id);});}
 private static function totals(int $id): void {$qty='0';$area='0';foreach(self::rawLines($id) as $l){$qty=bcadd($qty,$l['qty'],3);$area=bcadd($area,$l['area_m2'],3);}if(bccomp($area,'99999999999.999',3)>0)throw new HttpException(422,'Total area exceeds supported precision.');$before=DB::one('SELECT total_qty,total_area_m2 FROM work_orders WHERE id=?',[$id]);$d=['total_qty'=>$qty,'total_area_m2'=>$area];DB::update('work_orders',$d,'id=?',[$id]);Audit::updated('work_order',$id,$before,$d,'Output list totals recalculated.');}
 private static function ready(array $r): void {
  self::project((int)$r['project_id']);if(!$r['is_current'])throw new HttpException(409,'Work order revision is superseded.');
  $lines=self::rawLines((int)$r['id']);if(!$lines)throw new HttpException(422,'Add output lines before submission.');
  foreach($lines as $l)self::capacity($r,(int)$l['project_item_id'],$l['qty'],(int)$l['id']);
  $mtos=self::mtos((int)$r['id']);if(!$mtos)throw new HttpException(422,'Link at least one approved MTO before submission.');
  foreach($mtos as $m){$current=DB::one('SELECT r.*,s.deleted_at AS series_deleted FROM mtos r JOIN mto_series s ON s.id=r.series_id WHERE r.id=? FOR UPDATE',[$m['mto_id']]);if(!$current||$current['deleted_at']||$current['series_deleted']||!$current['is_current']||$current['status']!=='approved')throw new HttpException(409,'Linked MTO has changed. Refresh the draft links.');}
 }
 public static function submit(int $id): int {return DB::transaction(function()use($id){$r=self::draft($id,'submit');self::ready($r);$a=Approval::request('work_order','work_order',$id,$r['number'].' · Rev '.$r['revision'],['url'=>route('work_orders.show',['id'=>$id])]);DB::update('work_orders',['status'=>'pending','approval_id'=>$a,'updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('work_order',$id,$r,['status'=>'pending','approval_id'=>$a]);self::reindex($id);return $a;});}
 public static function decide(array $a,bool $approved): void {
  $r=DB::one('SELECT * FROM work_orders WHERE id=?',[$a['entity_id']])??throw new HttpException(404,'Work order unavailable.');DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$r['project_id']]);$r=DB::one('SELECT * FROM work_orders WHERE id=? FOR UPDATE',[$r['id']]);
  if($r['status']!=='pending'||(int)$r['approval_id']!==(int)$a['id'])throw new HttpException(409,'Stale work order review.');if($approved)self::ready($r);
  $d=['status'=>$approved?'approved':'draft','updated_by'=>Auth::id()];DB::update('work_orders',$d,'id=?',[$r['id']]);Audit::updated('work_order',(int)$r['id'],$r,$d,$a['decision_note']??null);self::reindex((int)$r['id']);
 }
 public static function revise(int $id,string $reason): int {self::reason($reason);return DB::transaction(function()use($id,$reason){$r=self::find($id,'revise',true)??throw new HttpException(404,'Work order unavailable.');self::project((int)$r['project_id']);if(!$r['is_current']||$r['status']!=='approved')throw new HttpException(409,'Only the current approved revision can be revised.');
  \App\Modules\Indents\IndentRepository::guardWorkOrder($id);
  \App\Modules\Fabrication\FabricationRepository::guardWorkOrder($id);
  \App\Modules\Production\ProductionRepository::guardWorkOrder($id);
  $d=$r;foreach(['id','created_at','updated_at','deleted_at'] as $k)unset($d[$k]);$d['revision']=(int)$r['revision']+1;$d['previous_id']=$id;$d['status']='draft';$d['approval_id']=null;$d['created_by']=Auth::id();$d['updated_by']=null;
  DB::update('work_orders',['is_current'=>0,'updated_by'=>Auth::id()],'id=?',[$id]);$new=DB::insert('work_orders',$d);Audit::updated('work_order',$id,$r,['is_current'=>0],$reason);Audit::created('work_order',$new,$d);
  foreach(self::mtos($id) as $m){unset($m['id']);$m['work_order_id']=$new;DB::insert('work_order_mtos',$m);}foreach(self::rawLines($id) as $l){foreach(['id','created_at','updated_at','deleted_at'] as $k)unset($l[$k]);$l['work_order_id']=$new;$l['created_by']=Auth::id();$l['updated_by']=null;$line=DB::insert('work_order_items',$l);Audit::created('work_order_item',$line,$l);}self::reindex($id);self::reindex($new);return $new;
 });}
 public static function delete(int $id,string $reason): void {self::reason($reason);DB::transaction(function()use($id,$reason){$r=self::draft($id,'delete');if($r['previous_id'])throw new HttpException(409,'A replacement revision must be retained. Remove its output lines to release quantities.');$d=['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()];DB::update('work_orders',$d,'id=?',[$id]);Audit::deleted('work_order',$id,$r,$reason);Search::remove('work_order',$id);});}
 public static function contents(int $id): array {$labels=self::rawLines($id)?['Output list']:[];foreach(\App\Modules\Indents\IndentRepository::contents($id) as $destination)$labels[]=$destination==='factory'?'Indent to factory':'Indent to site';foreach(\App\Modules\Fabrication\FabricationRepository::contents($id) as $kind)$labels[]=$kind==='cutting'?'Cutting list / optimization':'Glass order';return $labels;}
 public static function paperContext(array $r): array {return DB::one('SELECT z.code AS zone,u.name AS manager FROM projects p LEFT JOIN project_zones z ON z.id=? LEFT JOIN users u ON u.id=p.project_manager_id WHERE p.id=?',[$r['zone_id'],$r['project_id']])??[];}
 public static function authorization(array $r): array {
  $out=[['label'=>'Prepared by','name'=>DB::value('SELECT name FROM users WHERE id=?',[$r['created_by']]),'date'=>$r['created_at']]];
  if($r['approval_id'])foreach(DB::all('SELECT s.label,s.status,s.decided_at,u.name FROM approval_steps s LEFT JOIN users u ON u.id=s.decided_by WHERE s.approval_id=? ORDER BY s.step_no',[$r['approval_id']]) as $s)$out[]=['label'=>$s['label'],'name'=>$s['name']??'—','date'=>t(ucfirst($s['status'])).($s['decided_at']?' · '.$s['decided_at']:'')];return $out;
 }
 public static function forProject(int $project): array {if(!can(self::PREFIX.'view'))return [];[$q,$p]=self::scope();return DB::all("SELECT r.* FROM work_orders r WHERE r.project_id=? AND r.deleted_at IS NULL AND r.is_current=1 AND ($q) ORDER BY r.id DESC",[$project,...$p]);}
 public static function searchRow(array $r): array {return [(int)$r['id'],$r['number'].' · Rev '.$r['revision'],$r['location_ref'],$r['discipline'].' · '.t(ucfirst($r['status'])),route('work_orders.show',['id'=>$r['id']]),self::PREFIX.'view'];}
 public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT * FROM work_orders WHERE deleted_at IS NULL'));}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ["entity_id IN(SELECT r.id FROM work_orders r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p];}
 public static function reindex(int $id): void {if($r=DB::one('SELECT * FROM work_orders WHERE id=? AND deleted_at IS NULL',[$id]))Search::index('work_order',...self::searchRow($r));}
 public static function importInput(array $r): array {
  $w=DB::one('SELECT id FROM work_orders WHERE number=? AND is_current=1 AND deleted_at IS NULL',[$r['work_order_number']??'']);if(!$w||!self::find((int)$w['id'],'import')||!self::editable((int)$w['id']))throw new HttpException(422,'Current editable work order required.');$order=self::find((int)$w['id']);
  $ids=DB::all('SELECT id FROM project_items WHERE project_id=? AND COALESCE(zone_id,0)=? AND item_code=? AND deleted_at IS NULL',[$order['project_id'],$r['zone_id']??0,$r['item_code']??'']);
  if(count($ids)!==1||!O::find((int)$ids[0]['id']))throw new HttpException(422,'Choose a unique accessible output code and zone record number.');
  [$d,$errors]=Validator::make(['project_item_id'=>$ids[0]['id'],'qty_per_location'=>$r['qty_per_location']??null,'notes'=>$r['notes']??null],['project_item_id'=>'required|int','qty_per_location'=>'required|int|min_value:1|max_value:10000','notes'=>'nullable|string|max:1000']);if($errors)throw new HttpException(422,implode(' ',$errors));return [(int)$w['id'],$d];
 }
}
