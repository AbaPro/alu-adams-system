<?php
declare(strict_types=1);
namespace App\Modules\Indents;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Permission,Search,Validator};
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\Purchasing\PurchaseRequestRepository as PR;
use App\Modules\Materials\MaterialRepository as M;
use App\Modules\Inventory\StockRepository as S;
final class IndentRepository
{
 public const PREFIX='technical.indents.';
 public const DESTINATIONS=['factory'=>'Factory','site'=>'Site'];
 public const FROM='material_indents r JOIN work_orders wo ON wo.id=r.work_order_id JOIN projects p ON p.id=r.project_id JOIN purchase_requests pr ON pr.id=r.pr_id JOIN warehouses wh ON wh.id=r.warehouse_id';
 public static function scope(string $verb='view'): array {
  [$q,$params]=W::scope(self::PREFIX.$verb);[$w,$wp]=W::scope(W::PREFIX.'view','wo');[$pr,$pp]=PR::scope(PR::PREFIX.'view','pr');[$m,$mp]=M::scope('materials.view','im');
  return ["($q) AND ($w) AND ($pr) AND wo.deleted_at IS NULL AND p.deleted_at IS NULL AND pr.deleted_at IS NULL AND wh.deleted_at IS NULL AND NOT EXISTS(SELECT 1 FROM material_indent_items il JOIN materials im ON im.id=il.material_id WHERE il.indent_id=r.id AND (im.deleted_at IS NOT NULL OR NOT ($m)))",[...$params,...$wp,...$pp,...$mp]];
 }
 public static function find(int $id,string $verb='view',bool $lock=false): ?array {
  if(!can(self::PREFIX.$verb)||!can(W::PREFIX.'view')||!can(PR::PREFIX.'view')||!can('materials.view'))return null;
  [$q,$p]=self::scope($verb);$sql='SELECT r.*,wo.number AS work_order,wo.revision,pr.number AS purchase_request,wh.name AS warehouse,p.code AS project_code,p.name AS project FROM '.self::FROM." WHERE r.id=? AND r.deleted_at IS NULL AND ($q)";
  $r=DB::one($sql,[$id,...$p]);if(!$r||!$lock)return $r;
  DB::one('SELECT id FROM projects WHERE id=? FOR UPDATE',[$r['project_id']]);return DB::one($sql.' FOR UPDATE',[$id,...$p]);
 }
 public static function raw(int $id,bool $lock=false): array {return DB::one('SELECT * FROM material_indents WHERE id=? AND deleted_at IS NULL'.($lock?' FOR UPDATE':''),[$id])??throw new HttpException(404,'Indent unavailable.');}
 public static function rawLines(int $id,bool $lock=false): array {return DB::all('SELECT * FROM material_indent_items WHERE indent_id=? ORDER BY section,id'.($lock?' FOR UPDATE':''),[$id]);}
 public static function lines(int $id): array {self::find($id)??throw new HttpException(404,'Indent outside your scope.');return self::rawLines($id);}
 public static function workOrders(): array {if(!can(W::PREFIX.'view'))return [];[$q,$p]=W::scope();return array_column(DB::all("SELECT r.id,CONCAT(r.number,' · Rev ',r.revision) AS label FROM work_orders r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND p.status='active' AND r.status='approved' AND r.is_current=1 AND ($q)",$p),'label','id');}
 public static function requests(int $wo): array {
  if(!W::find($wo)||!can(PR::PREFIX.'view'))return [];[$q,$p]=PR::scope();
  return array_column(DB::all("SELECT r.id,r.number FROM purchase_requests r JOIN work_order_mtos wm ON wm.mto_id=r.mto_id WHERE wm.work_order_id=? AND r.status='approved' AND r.deleted_at IS NULL AND ($q)",[$wo,...$p]),'number','id');
 }
 public static function fields(int $wo=0,bool $create=true): array {
  $f=['date'=>['label'=>'Indent date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'required_date'=>['label'=>'Required delivery date','rules'=>'required|date','type'=>'date'],'location_ref'=>['label'=>'Location reference','rules'=>'required|string|max:500'],'notes'=>['label'=>'Indent notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
  return $create?['work_order_id'=>['label'=>'Current approved work order','rules'=>'required|int|min_value:1','options'=>self::workOrders()],'pr_id'=>['label'=>'Approved purchase request for a linked MTO','rules'=>'required|int|min_value:1','options'=>self::requests($wo)],'destination'=>['label'=>'Goods delivered to','rules'=>'required|in:factory,site','options'=>self::DESTINATIONS]]+$f:$f;
 }
 public static function lineFields(): array {return ['qty'=>['label'=>'Requested quantity in stock units (zero omits line)','rules'=>'required|decimal','type'=>'number','min'=>0,'step'=>'0.001'],'notes'=>['label'=>'Material notes / colour','rules'=>'nullable|string|max:1000','textarea'=>true]];}
 private static function parents(array $r,bool $active=true): void {
  DB::one('SELECT id FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['project_id']])??throw new HttpException(409,'Project unavailable.');
  if(!$active)return;
  $wo=DB::one('SELECT * FROM work_orders WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['work_order_id']]);$pr=PR::find((int)$r['pr_id'],'',true);
  if(!$wo||!$wo['is_current']||$wo['status']!=='approved'||(int)$wo['project_id']!==(int)$r['project_id']||DB::value('SELECT status FROM projects WHERE id=? FOR UPDATE',[$r['project_id']])!=='active')throw new HttpException(409,'Current approved work order on an active project required.');
  if(!$pr||$pr['status']!=='approved'||(int)$pr['project_id']!==(int)$r['project_id']||(int)$pr['warehouse_id']!==(int)$r['warehouse_id']||!DB::value('SELECT id FROM work_order_mtos WHERE work_order_id=? AND mto_id=?',[$wo['id'],$pr['mto_id']]))throw new HttpException(409,'Approved request must use a work-order MTO and the original warehouse.');
  $m=DB::one('SELECT * FROM mtos WHERE id=? FOR UPDATE',[$pr['mto_id']]);if(!$m||$m['deleted_at']||!$m['is_current']||$m['status']!=='approved')throw new HttpException(409,'The linked MTO is no longer the current approved revision.');
 }
 private static function draft(int $id,string $verb='edit'): array {$r=self::find($id,$verb,true)??throw new HttpException(404,'Indent outside your scope.');self::parents($r);$r=self::raw($id,true);if($r['status']!=='draft')throw new HttpException(409,'Reviewed indents are locked.');return $r;}
 public static function editable(int $id): bool {$r=self::find($id,'edit');return $r&&$r['status']==='draft';}
 public static function lockDocuments(int $id): void {self::draft($id);}
 public static function save(array $input,?int $id=null,string $reason=''): int {
  return DB::transaction(function()use($input,$id,$reason){
   if(!can(self::PREFIX.($id?'edit':'create')))throw new HttpException(403,'Indent write permission required.');
   $before=$id?self::draft($id):null;if($before){W::reason($reason);foreach(['work_order_id','pr_id','destination'] as $key)if(array_key_exists($key,$input))throw new HttpException(422,'Indent source and destination are fixed.');}
   [$d,$errors]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields(0,!$id)));if($errors)throw new HttpException(422,implode(' ',$errors));
   if($d['date']>date('Y-m-d')||$d['required_date']<$d['date'])throw new HttpException(422,'Use a current or past indent date and a delivery date on or after it.');
   if(!$id){$wo=W::find((int)$d['work_order_id'],'view',true)??throw new HttpException(404,'Work order unavailable.');[$q,$p]=W::scope(self::PREFIX.'create');if(!DB::value("SELECT r.id FROM work_orders r WHERE r.id=? AND ($q)",[$wo['id'],...$p]))throw new HttpException(404,'Work order outside indent creation scope.');
    $pr=PR::find((int)$d['pr_id'],'',true)??throw new HttpException(404,'Purchase request unavailable.');$d+=['project_id'=>$wo['project_id'],'warehouse_id'=>$pr['warehouse_id']];self::parents($d);
    $d['number']=Numbering::next('indent',['project'=>$wo['number'],'destination'=>$d['destination']==='factory'?'IDF':'IDS']);if(mb_strlen($d['number'])>120)throw new HttpException(422,'Indent number exceeds 120 characters.');
    $id=DB::insert('material_indents',$d+['created_by'=>Auth::id()]);Audit::created('material_indent',$id,$d);
    foreach(DB::all('SELECT l.*,m.code,m.name,mt.section,mt.length_m,mt.width_m,mt.finish,mt.remarks FROM purchase_request_items l JOIN materials m ON m.id=l.material_id JOIN mto_items mt ON mt.id=l.mto_item_id WHERE l.request_id=? AND l.deleted_at IS NULL AND l.requested_qty>0 ORDER BY l.id FOR UPDATE',[$pr['id']]) as $l){
     if(!M::find((int)$l['material_id']))throw new HttpException(404,'Request material outside your scope.');
     $row=['indent_id'=>$id,'pr_item_id'=>$l['id'],'material_id'=>$l['material_id'],'section'=>$l['section'],'item_code'=>$l['code'],'description'=>$l['name'],'unit'=>$l['unit'],'qty'=>'0.000','length_mm'=>$l['length_m']===null?null:bcmul($l['length_m'],'1000',3),'width_mm'=>$l['width_m']===null?null:bcmul($l['width_m'],'1000',3),'notes'=>mb_substr(trim(($l['finish']??'').' '.($l['remarks']??'')),0,1000),'created_by'=>Auth::id()];$line=DB::insert('material_indent_items',$row);Audit::created('material_indent_item',$line,$row);
    }
   }else{DB::update('material_indents',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('material_indent',$id,$before,$d,$reason);}self::reindex($id);return $id;
  });
 }
 private static function planQty(int $prLine,?int $exclude=null): string {
  $sum='0.000';foreach(DB::all("SELECT l.qty FROM material_indent_items l JOIN material_indents i ON i.id=l.indent_id WHERE l.pr_item_id=? AND i.deleted_at IS NULL AND i.status<>'cancelled' AND l.id<>? FOR UPDATE",[$prLine,$exclude??0]) as $l)$sum=bcadd($sum,$l['qty'],3);return $sum;
 }
 /** Pending issues hold capacity; only posted original-source returns release it. */
 private static function issueQty(int $prLine,?int $indentLine=null,?int $excludeDoc=null): string {
  $sum='0.000';$filter=$indentLine===null?'d.indent_id IS NULL':'l.indent_item_id=?';$params=[$prLine];if($indentLine!==null)$params[]=$indentLine;$params[]=$excludeDoc??0;
  foreach(DB::all("SELECT l.id,l.qty FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE l.pr_item_id=? AND ($filter) AND d.kind='issue' AND d.status IN('pending','posted') AND d.deleted_at IS NULL AND l.deleted_at IS NULL AND d.id<>? ORDER BY l.id FOR UPDATE",$params) as $l){$qty=$l['qty'];foreach(DB::all("SELECT r.qty FROM store_document_items r JOIN store_documents rd ON rd.id=r.document_id WHERE r.original_item_id=? AND rd.kind='return' AND rd.status='posted' AND rd.deleted_at IS NULL AND r.deleted_at IS NULL FOR UPDATE",[$l['id']]) as $ret)$qty=bcsub($qty,$ret['qty'],3);if(bccomp($qty,'0',3)<0)throw new HttpException(409,'Indent issue/return history is inconsistent.');$sum=bcadd($sum,$qty,3);}return $sum;
 }
 private static function planCapacity(array $line,string $qty): void {
  $pr=DB::one('SELECT * FROM purchase_request_items WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$line['pr_item_id']])??throw new HttpException(409,'Original request line unavailable.');
  if((int)$pr['material_id']!==(int)$line['material_id']||$pr['unit']!==$line['unit'])throw new HttpException(409,'Original material identity changed.');
  $used=bcadd(self::planQty((int)$pr['id'],(int)$line['id']),self::issueQty((int)$pr['id']),3);
  if(bccomp(bcadd($used,$qty,3),$pr['requested_qty'],3)>0)throw new HttpException(409,'Indent plans and existing issues exceed this approved request line.');
 }
 public static function saveLine(int $id,int $line,array $input,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$line,$input,$reason){self::draft($id);$l=DB::one('SELECT * FROM material_indent_items WHERE id=? AND indent_id=? FOR UPDATE',[$line,$id])??throw new HttpException(404,'Indent material unavailable.');[$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::lineFields()));if($e)throw new HttpException(422,implode(' ',$e));$d['qty']=S::qty($d['qty'],true);self::planCapacity($l,$d['qty']);DB::update('material_indent_items',$d+['updated_by'=>Auth::id()],'id=?',[$line]);Audit::updated('material_indent_item',$line,$l,$d,$reason);});}
 private static function ready(array $r): void {self::parents($r);$positive=false;foreach(self::rawLines((int)$r['id'],true) as $l){self::planCapacity($l,$l['qty']);if(bccomp($l['qty'],'0',3)>0)$positive=true;}if(!$positive)throw new HttpException(422,'Enter at least one positive requested quantity.');}
 public static function submit(int $id): int {return DB::transaction(function()use($id){$r=self::draft($id,'submit');self::ready($r);$a=Approval::request('material_indent','material_indent',$id,$r['number'],['url'=>route('indents.show',['id'=>$id])]);self::state($r,['status'=>'pending','approval_id'=>$a]);return $a;});}
 public static function decide(array $a,bool $approved): void {$r=self::raw((int)$a['entity_id']);self::parents($r,false);$r=self::raw((int)$r['id'],true);if($r['status']!=='pending'||(int)$r['approval_id']!==(int)$a['id'])throw new HttpException(409,'Stale indent approval.');if($approved)self::ready($r);self::state($r,['status'=>$approved?'approved':'draft'],$a['decision_note']??null);}
 private static function state(array $r,array $d,?string $reason=null): void {DB::update('material_indents',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]);Audit::updated('material_indent',(int)$r['id'],$r,$d,$reason);self::reindex((int)$r['id']);}
 public static function delete(int $id,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$reason){$r=self::draft($id,'delete');if($r['approval_id'])throw new HttpException(409,'Reviewed indents must be retained.');self::state($r,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted('material_indent',$id,$r,$reason);Search::remove('material_indent',$id);});}
 public static function cancel(int $id,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$reason){$r=self::find($id,'cancel',true)??throw new HttpException(404,'Indent unavailable.');if($r['status']==='pending')throw new HttpException(409,'Withdraw the pending review first.');if($r['status']==='cancelled')return;
  if(DB::value('SELECT id FROM store_documents WHERE indent_id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$id]))throw new HttpException(409,'Linked store vouchers must be retained; this indent cannot be cancelled. Delete unused voucher drafts first.');self::state($r,['status'=>'cancelled'],$reason);
 });}
 public static function guardWorkOrder(int $id): void {if(DB::value("SELECT id FROM material_indents WHERE work_order_id=? AND deleted_at IS NULL AND status<>'cancelled' LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Active material indents prevent work-order revision.');}
 public static function guardMto(int $id): void {if(DB::value("SELECT i.id FROM material_indents i JOIN purchase_requests pr ON pr.id=i.pr_id WHERE pr.mto_id=? AND i.deleted_at IS NULL AND i.status<>'cancelled' LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Active material indents prevent MTO revision.');}
 public static function guardRequest(int $id): void {if(DB::value("SELECT id FROM material_indents WHERE pr_id=? AND deleted_at IS NULL AND status<>'cancelled' LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Active material indents prevent request cancellation.');}
 public static function issueOptions(): array {if(!can(self::PREFIX.'view'))return [];[$q,$p]=self::scope();return array_column(DB::all('SELECT r.id,r.number FROM '.self::FROM." WHERE r.deleted_at IS NULL AND r.status='approved' AND wo.status='approved' AND wo.is_current=1 AND ($q)",$p),'number','id');}
 public static function issueSource(int $id,bool $active=true): array {$r=self::find($id,'view',true)??throw new HttpException(404,'Indent outside your scope.');self::parents($r,$active);if($active&&$r['status']!=='approved')throw new HttpException(409,'Approved indent required.');return $r;}
 public static function checkIssue(array $r,array $l): void {
  if($r['kind']!=='issue'||!$l['pr_item_id'])return;
  if($r['indent_id']){
   $indent=self::issueSource((int)$r['indent_id']);if((int)$indent['pr_id']!==(int)$r['pr_id']||(int)$indent['project_id']!==(int)$r['project_id']||(int)$indent['warehouse_id']!==(int)$r['warehouse_id'])throw new HttpException(409,'Indent issue source mismatch.');
   $il=DB::one('SELECT * FROM material_indent_items WHERE id=? AND indent_id=? FOR UPDATE',[$l['indent_item_id'],$r['indent_id']]);
   if(!$il||(int)$il['pr_item_id']!==(int)$l['pr_item_id']||(int)$il['material_id']!==(int)$l['material_id']||$il['unit']!==$l['unit'])throw new HttpException(409,'Indent material identity mismatch.');
   $held=self::issueQty((int)$l['pr_item_id'],(int)$il['id'],(int)$r['id']);if(bccomp(bcadd($held,$l['qty'],3),$il['qty'],3)>0)throw new HttpException(409,'Issue exceeds the approved indent remainder, including pending vouchers.');
  }else{
   $pr=DB::one('SELECT requested_qty FROM purchase_request_items WHERE id=? FOR UPDATE',[$l['pr_item_id']]);$held=bcadd(self::planQty((int)$l['pr_item_id']),self::issueQty((int)$l['pr_item_id'],null,(int)$r['id']),3);
   if(bccomp(bcadd($held,$l['qty'],3),$pr['requested_qty'],3)>0)throw new HttpException(409,'This request quantity is already allocated to material indents or pending issues.');
  }
 }
 public static function progress(int $line): array {$l=DB::one('SELECT pr_item_id,qty FROM material_indent_items WHERE id=?',[$line])??throw new HttpException(404,'Indent line unavailable.');$held=self::issueQty((int)$l['pr_item_id'],$line);$posted='0';foreach(DB::all("SELECT l.qty,l.id FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE l.indent_item_id=? AND d.kind='issue' AND d.status='posted' AND d.deleted_at IS NULL AND l.deleted_at IS NULL",[$line]) as $issue){$qty=$issue['qty'];foreach(DB::all("SELECT l.qty FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE l.original_item_id=? AND d.kind='return' AND d.status='posted' AND d.deleted_at IS NULL AND l.deleted_at IS NULL",[$issue['id']]) as $ret)$qty=bcsub($qty,$ret['qty'],3);$posted=bcadd($posted,$qty,3);}return ['issued'=>$posted,'held'=>bcsub($held,$posted,3),'remaining'=>bcsub($l['qty'],$held,3)];}
 public static function vouchers(int $id): array {self::find($id)??throw new HttpException(404,'Indent unavailable.');[$q,$p]=\App\Modules\StoreIssues\StoreRepository::scope();return DB::all('SELECT r.* FROM '.\App\Modules\StoreIssues\StoreRepository::FROM." WHERE r.indent_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.id",[$id,...$p]);}
 public static function forWorkOrder(int $id): array {if(!can(self::PREFIX.'view'))return [];[$q,$p]=self::scope();return DB::all('SELECT r.* FROM '.self::FROM." WHERE r.work_order_id=? AND r.deleted_at IS NULL AND ($q) ORDER BY r.id",[$id,...$p]);}
 public static function contents(int $id): array {return array_column(DB::all("SELECT DISTINCT destination FROM material_indents WHERE work_order_id=? AND deleted_at IS NULL AND status<>'cancelled'",[$id]),'destination');}
 public static function authorization(array $r): array {$out=[['label'=>'Prepared by','name'=>DB::value('SELECT name FROM users WHERE id=?',[$r['created_by']]),'date'=>$r['created_at']]];if($r['approval_id'])foreach(DB::all('SELECT s.label,s.status,s.decided_at,u.name FROM approval_steps s LEFT JOIN users u ON u.id=s.decided_by WHERE s.approval_id=? ORDER BY s.step_no',[$r['approval_id']]) as $a)$out[]=['label'=>$a['label'],'name'=>$a['name']??'—','date'=>t(ucfirst($a['status'])).' · '.($a['decided_at']??'')];return $out;}
 public static function importInput(array $row): array {$id=(int)DB::value('SELECT id FROM material_indents WHERE number=? AND deleted_at IS NULL',[$row['indent_number']??'']);if(!self::find($id,'import')||!self::editable($id))throw new HttpException(422,'Editable indent in import scope required.');$line=(int)($row['line_id']??0);if(!DB::value('SELECT id FROM material_indent_items WHERE id=? AND indent_id=?',[$line,$id]))throw new HttpException(422,'Material line does not belong to this indent.');$reason=(string)($row['reason']??'');W::reason($reason);return [$id,$line,['qty'=>S::qty($row['qty']??'',true),'notes'=>$row['notes']??null],$reason];}
 public static function searchRow(array $r): array {return [(int)$r['id'],$r['number'],$r['location_ref'],$r['destination'].' · '.$r['status'],route('indents.show',['id'=>$r['id']]),self::PREFIX.'view'];}
 public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT * FROM material_indents WHERE deleted_at IS NULL'));}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT r.id FROM '.self::FROM." WHERE r.deleted_at IS NULL AND ($q))",$p];}
 public static function reindex(int $id): void {if($r=DB::one('SELECT * FROM material_indents WHERE id=? AND deleted_at IS NULL',[$id]))Search::index('material_indent',...self::searchRow($r));}
}
