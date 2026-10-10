<?php
declare(strict_types=1);
namespace App\Modules\Sourcing;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Search,Validator};
use App\Modules\Technical\TechnicalRepository as T;
use App\Modules\Purchasing\PurchaseRequestRepository as PR;
use App\Modules\Inventory\StockRepository as Stock;
use App\Modules\Vendors\VendorRepository as Vendor;
final class RfqRepository
{
 public const PREFIX='purchases.rfq.';
 public const STATUSES=['draft'=>'Draft','open'=>'Awaiting supplier responses','selected'=>'Supplier selected','closed'=>'Closed','cancelled'=>'Cancelled'];
 public static function scope(string $permission='',string $alias='r'): array {return T::scope($permission?:self::PREFIX.'view',$alias);}
 public static function find(int $id,string $permission='',bool $lock=false): ?array {
  [$q,$p]=self::scope($permission);$sql="SELECT r.*,pr.number AS pr_number FROM rfqs r JOIN purchase_requests pr ON pr.id=r.pr_id JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q)";
  $r=DB::one($sql,[$id,...$p]);if($r && $lock){self::lockSource($r,false);$r=DB::one($sql.' FOR UPDATE',[$id,...$p]);}return $r;
 }
 // Project -> MTO series -> MTO -> PR -> RFQ. Also used by approval callbacks without granting HTTP visibility.
 public static function lockSource(array $r,bool $active=true): void {
  T::project((int)$r['project_id'],$active);
  $pr=DB::one('SELECT * FROM purchase_requests WHERE id=?',[$r['pr_id']])??throw new HttpException(409,'Source request unavailable.');
  DB::one('SELECT id FROM mto_series WHERE id=? FOR UPDATE',[$pr['series_id']]);
  $m=DB::one('SELECT * FROM mtos WHERE id=? FOR UPDATE',[$pr['mto_id']]);
  $pr=DB::one('SELECT * FROM purchase_requests WHERE id=? FOR UPDATE',[$r['pr_id']]);
  if($active && (!$pr || $pr['deleted_at'] || $pr['status']!=='approved' || !$m || $m['deleted_at'] || !$m['is_current'] || $m['status']!=='approved'))throw new HttpException(409,'Use an approved request from the current approved MTO.');
 }
 public static function change(int $id,string $verb,array $statuses,bool $active=true): array {
  $r=self::find($id,self::PREFIX.$verb,true)??throw new HttpException(404,'RFQ not found.');
  if(!in_array($r['status'],$statuses,true))throw new HttpException(409,'RFQ is locked for this action.');
  self::lockSource($r,$active);return $r;
 }
 public static function fields(bool $options=false): array {
  $f=['pr_id'=>['label'=>'Approved purchase request','rules'=>'required|int|min_value:1'], 'date'=>['label'=>'RFQ date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')], 'response_due_at'=>['label'=>'Supplier response due date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d',strtotime('+7 days'))], 'currency'=>['label'=>'Comparison currency','rules'=>'required|string|max:3','default'=>setting('finance.currency','EGP')], 'notes'=>['label'=>'RFQ notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
  if($options)$f['pr_id']['options']=self::requestOptions();return $f;
 }
 public static function validate(array $in,array $fields): array {
  foreach(['status','number_generated','project_id','sent_at','selected_quote_id','selected_at','selected_by','subtotal','total','received_at','received_by','response_requested_at','late_approval_id','is_current','revision','supersedes_id','vendor_id','invitation_id','rfq_id','vq_id'] as $k)if(array_key_exists($k,$in))throw new HttpException(422,'Source, calculated and workflow fields are server controlled.');
  [$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],$fields));if($e)throw new HttpException(422,implode(' ',$e));return $d;
 }
 public static function requestNumberSql(): string {
  [$q,$p]=PR::scope(PR::PREFIX.'view','pr');foreach($p as $v)$q=preg_replace('/\?/',(string)(int)$v,$q,1);
  return "(SELECT pr.number FROM purchase_requests pr WHERE pr.id=r.pr_id AND pr.deleted_at IS NULL AND ($q))";
 }
 public static function requestOptions(): array {
  [$q,$p]=PR::scope();return array_column(DB::all("SELECT r.id,r.number FROM purchase_requests r JOIN projects p ON p.id=r.project_id JOIN mtos m ON m.id=r.mto_id WHERE r.deleted_at IS NULL AND r.status='approved' AND p.deleted_at IS NULL AND p.status='active' AND m.deleted_at IS NULL AND m.status='approved' AND m.is_current=1 AND ($q) AND EXISTS(SELECT 1 FROM purchase_request_items l WHERE l.request_id=r.id AND l.deleted_at IS NULL AND l.ordering_qty>0) AND NOT EXISTS(SELECT 1 FROM rfqs f WHERE f.active_pr=r.id) ORDER BY r.number",$p),'number','id');
 }
 public static function create(array $in): int {
  if(!can(self::PREFIX.'create'))throw new HttpException(403,'RFQ creation permission required.');$d=self::validate($in,self::fields());self::dates($d);
  return DB::transaction(function()use($d){$pr=PR::find((int)$d['pr_id'],PR::PREFIX.'view',true)??throw new HttpException(404,'Purchase request unavailable.');$source=['pr_id'=>$pr['id'],'project_id'=>$pr['project_id']];self::lockSource($source);T::canCreate((int)$pr['project_id'],self::PREFIX.'create');
   if(DB::one('SELECT id FROM rfqs WHERE active_pr=? FOR UPDATE',[$pr['id']]))throw new HttpException(409,'This request already has an active RFQ.');
   $lines=DB::all('SELECT * FROM purchase_request_items WHERE request_id=? AND deleted_at IS NULL AND ordering_qty>0 ORDER BY line_no FOR UPDATE',[$pr['id']]);if(!$lines)throw new HttpException(422,'No quantity remains to purchase.');
   $d['number']=Numbering::next('rfq');if(mb_strlen($d['number'])>100)throw new HttpException(422,'RFQ number too long.');$id=DB::insert('rfqs',$d+['project_id'=>$pr['project_id'],'created_by'=>Auth::id()]);Audit::created('rfq',$id,$d);
   foreach($lines as $l){$x=['rfq_id'=>$id,'pr_item_id'=>$l['id'],'material_id'=>$l['material_id'],'line_no'=>$l['line_no'],'description'=>$l['description'],'unit'=>$l['unit'],'qty'=>$l['ordering_qty'],'required_date'=>$l['required_date'],'created_by'=>Auth::id()];$lid=DB::insert('rfq_items',$x);Audit::created('rfq_item',$lid,$x);}self::reindex($id);return $id;
  });
 }
 private static function dates(array &$d): void {$d['currency']=strtoupper($d['currency']);if(!preg_match('/^[A-Z]{3}$/',$d['currency']) || $d['date']>date('Y-m-d') || $d['response_due_at']<date('Y-m-d') || $d['response_due_at']<$d['date'])throw new HttpException(422,'Use a three-letter currency, today or earlier RFQ date, and a future or today response deadline.');}
 public static function update(int $id,array $in,string $reason): void {
  Stock::reason($reason);$f=self::fields();unset($f['pr_id']);if(array_key_exists('pr_id',$in))throw new HttpException(422,'Source request is fixed.');$d=self::validate($in,$f);self::dates($d);
  DB::transaction(function()use($id,$d,$reason){$r=self::change($id,'edit',['draft']);self::state($r,$d,$reason);});
 }
 public static function state(array $r,array $d,?string $reason=null): void {DB::update('rfqs',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]);Audit::updated('rfq',(int)$r['id'],$r,$d,$reason);self::reindex((int)$r['id']);}
 public static function lines(int $id): array {self::find($id)??throw new HttpException(404,'RFQ not found.');return DB::all('SELECT * FROM rfq_items WHERE rfq_id=? ORDER BY line_no',[$id]);}
 public static function vendors(int $id): array {self::find($id)??throw new HttpException(404,'RFQ not found.');return DB::all('SELECT i.*,v.code,v.name FROM rfq_vendors i JOIN vendors v ON v.id=i.vendor_id WHERE i.rfq_id=? AND i.deleted_at IS NULL ORDER BY v.name',[$id]);}
 public static function supplierOptions(): array {return array_column(DB::all('SELECT id,CONCAT(code," · ",name) AS label FROM vendors WHERE deleted_at IS NULL AND is_approved_supplier=1 ORDER BY name'),'label','id');}
 public static function addVendor(int $id,int $vendor): int {
  return DB::transaction(function()use($id,$vendor){self::change($id,'edit',['draft']);$v=Vendor::find($vendor,true);if(!$v || !$v['is_approved_supplier'])throw new HttpException(422,'Select an approved supplier.');if(DB::one('SELECT id FROM rfq_vendors WHERE rfq_id=? AND active_vendor=? FOR UPDATE',[$id,$vendor]))throw new HttpException(409,'Supplier already invited.');$d=['rfq_id'=>$id,'vendor_id'=>$vendor,'created_by'=>Auth::id()];$n=DB::insert('rfq_vendors',$d);Audit::created('rfq_vendor',$n,$d);return $n;});
 }
 public static function removeVendor(int $id,int $invite,string $reason): void {
  Stock::reason($reason);DB::transaction(function()use($id,$invite,$reason){self::change($id,'edit',['draft']);$v=DB::one('SELECT * FROM rfq_vendors WHERE id=? AND rfq_id=? AND deleted_at IS NULL FOR UPDATE',[$invite,$id])??throw new HttpException(404,'Invitation not found.');T::referenceGuard('rfq_vendors',$invite);DB::update('rfq_vendors',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$invite]);Audit::deleted('rfq_vendor',$invite,$v,$reason);});
 }
 public static function documents(string $entity,int $id,string $setting): void {foreach((array)setting($setting,['document']) as $category)if(!DB::one('SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND category=? AND deleted_at IS NULL FOR UPDATE',[$entity,$id,$category]))throw new HttpException(422,'Required evidence missing: '.$category);}
 public static function lockDocuments(int $id): void {DB::transaction(fn()=>self::change($id,'edit',['draft']));}
 public static function issue(int $id,string $reason): void {
  Stock::reason($reason);DB::transaction(function()use($id,$reason){$r=self::change($id,'issue',['draft']);if($r['response_due_at']<date('Y-m-d'))throw new HttpException(422,'Response deadline has passed.');self::documents('rfq',$id,'purchases.rfq.required_documents');
   $inv=DB::all('SELECT * FROM rfq_vendors WHERE rfq_id=? AND deleted_at IS NULL ORDER BY vendor_id FOR UPDATE',[$id]);if(!$inv)throw new HttpException(422,'Invite at least one approved supplier.');$at=date('Y-m-d H:i:s');foreach($inv as $i){$v=Vendor::find((int)$i['vendor_id'],true);if(!$v || !$v['is_approved_supplier'])throw new HttpException(409,'All invited suppliers must still be approved.');$d=['sent_at'=>$at,'updated_by'=>Auth::id()];DB::update('rfq_vendors',$d,'id=?',[$i['id']]);Audit::updated('rfq_vendor',(int)$i['id'],$i,$d,$reason);}self::state($r,['status'=>'open','sent_at'=>$at],$reason);
  });
 }
 public static function decline(int $id,int $invite,string $reason): void {
  Stock::reason($reason);DB::transaction(function()use($id,$invite,$reason){self::change($id,'manage_quotes',['open']);$i=DB::one('SELECT * FROM rfq_vendors WHERE id=? AND rfq_id=? AND deleted_at IS NULL FOR UPDATE',[$invite,$id])??throw new HttpException(404,'Invitation not found.');if($i['responded_at'] || DB::value('SELECT id FROM vendor_quotations WHERE invitation_id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$invite]))throw new HttpException(409,'An existing response or quotation prevents decline.');$d=['declined_at'=>date('Y-m-d H:i:s'),'decline_reason'=>$reason,'updated_by'=>Auth::id()];DB::update('rfq_vendors',$d,'id=?',[$invite]);Audit::updated('rfq_vendor',$invite,$i,$d,$reason);});
 }
 public static function close(int $id,string $status,string $reason): void {
  if(!in_array($status,['closed','cancelled'],true))throw new HttpException(422,'Invalid closing status.');Stock::reason($reason);DB::transaction(function()use($id,$status,$reason){$r=self::change($id,'close',['draft','open','selected'],false);if($r['status']==='selected')throw new HttpException(409,'Clear supplier selection before closing the RFQ.');if(DB::value("SELECT id FROM vendor_quotations WHERE rfq_id=? AND status='pending_late' AND deleted_at IS NULL LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Withdraw pending late-response approvals first.');\App\Modules\Orders\PurchaseOrderRepository::guardRfq($id);T::referenceGuard('rfqs',$id,['rfq_items','rfq_vendors','vendor_quotations','purchase_orders']);self::state($r,['status'=>$status,'closed_at'=>date('Y-m-d H:i:s')],$reason);});
 }
 public static function select(int $id,int $quote,string $reason): void {
  Stock::reason($reason);QuoteRepository::prices();DB::transaction(function()use($id,$quote,$reason){$r=self::change($id,'select',['open']);if(DB::value("SELECT id FROM vendor_quotations WHERE rfq_id=? AND status='pending_late' AND deleted_at IS NULL LIMIT 1 FOR UPDATE",[$id]))throw new HttpException(409,'Finish pending late responses before selection.');$q=QuoteRepository::raw($quote,true);if(!$q || (int)$q['rfq_id']!==$id || !$q['is_current'] || $q['status']!=='submitted' || $q['valid_until']<date('Y-m-d') || !QuoteRepository::complete($quote,true))throw new HttpException(409,'Select a current, valid, submitted offer covering every RFQ quantity.');$v=Vendor::find((int)$q['vendor_id'],true);if(!$v || !$v['is_approved_supplier'])throw new HttpException(409,'Selected supplier must remain approved.');self::state($r,['status'=>'selected','selected_quote_id'=>$quote,'selected_at'=>date('Y-m-d H:i:s'),'selected_by'=>Auth::id(),'selection_reason'=>$reason],$reason);});
 }
 public static function clearSelection(int $id,string $reason): void {Stock::reason($reason);QuoteRepository::prices();DB::transaction(function()use($id,$reason){$r=self::change($id,'select',['selected'],false);\App\Modules\Orders\PurchaseOrderRepository::guardRfq($id);T::referenceGuard('rfqs',$id,['rfq_items','rfq_vendors','vendor_quotations','purchase_orders']);T::referenceGuard('vendor_quotations',(int)$r['selected_quote_id'],['vendor_quotation_items','rfqs','vendor_quotations','purchase_orders']);self::state($r,['status'=>'open','selected_quote_id'=>null,'selected_at'=>null,'selected_by'=>null,'selection_reason'=>null],$reason);});}
 public static function delete(int $id,string $reason): void {Stock::reason($reason);DB::transaction(function()use($id,$reason){$r=self::change($id,'delete',['draft'],false);T::referenceGuard('rfqs',$id,['rfq_items','rfq_vendors']);self::state($r,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted('rfq',$id,$r,$reason);Search::remove('rfq',$id);});}
 public static function guardRequestCancellation(int $id): void {if(DB::one('SELECT id FROM rfqs WHERE active_pr=? FOR UPDATE',[$id]))throw new HttpException(409,'Close or cancel the active RFQ before cancelling its purchase request.');}
 private static function outstandingSql(): string {return "EXISTS(SELECT 1 FROM rfq_vendors i WHERE i.rfq_id=r.id AND i.deleted_at IS NULL AND i.responded_at IS NULL AND i.declined_at IS NULL)";}
 public static function deadlineRows(): array {[$q,$p]=self::scope();$missing=self::outstandingSql();return array_map(fn($r)=>['key'=>'rfq:'.$r['id'],'title'=>t('Supplier responses').': '.$r['number'],'date'=>$r['response_due_at'],'status'=>t('Awaiting supplier responses'),'url'=>route('rfqs.show',['id'=>$r['id']])],DB::all("SELECT r.* FROM rfqs r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND r.status='open' AND p.deleted_at IS NULL AND p.status='active' AND r.response_due_at<=? AND ($missing) AND ($q)",[date('Y-m-d',strtotime('+14 days')),...$p]));}
 public static function alarmItems(): array {$items=[];foreach(DB::all("SELECT r.*,i.id AS invite_id FROM rfqs r JOIN projects p ON p.id=r.project_id JOIN rfq_vendors i ON i.rfq_id=r.id WHERE r.deleted_at IS NULL AND r.status='open' AND p.deleted_at IS NULL AND p.status='active' AND r.response_due_at<CURRENT_DATE() AND i.deleted_at IS NULL AND i.responded_at IS NULL AND i.declined_at IS NULL") as $r){$to=T::recipients($r,self::PREFIX.'view');if($to)$items[]=['key'=>$r['id'].':'.$r['invite_id'].':'.$r['response_due_at'].':'.implode('-',$to),'title'=>t('Supplier response overdue').': '.$r['number'],'body'=>t('An invited supplier has not responded. Due date').': '.$r['response_due_at'],'severity'=>'info','recipients'=>$to,'url'=>route('rfqs.show',['id'=>$r['id']]),'entity_type'=>'rfq','entity_id'=>$r['id']];}return $items;}
 public static function searchRow(array $r): array {return [(int)$r['id'],$r['number'],t(self::STATUSES[$r['status']]),$r['notes']??'',route('rfqs.show',['id'=>$r['id']]),self::PREFIX.'view'];}
 public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT * FROM rfqs WHERE deleted_at IS NULL'));}
 public static function reindex(int $id): void {$r=DB::one('SELECT * FROM rfqs WHERE id=? AND deleted_at IS NULL',[$id]);if($r)Search::index('rfq',...self::searchRow($r));}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ["entity_id IN(SELECT r.id FROM rfqs r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q))",$p];}
}
