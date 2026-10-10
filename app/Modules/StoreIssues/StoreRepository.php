<?php
declare(strict_types=1);
namespace App\Modules\StoreIssues;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Permission,Search,Validator};
use App\Modules\Inventory\StockRepository as S;
use App\Modules\Materials\MaterialRepository as M;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Budgets\BudgetRepository as B;
use App\Modules\Purchasing\PurchaseRequestRepository as PR;
use App\Modules\Receiving\ReceiptRepository as GRN;
use App\Modules\Indents\IndentRepository as I;

final class StoreRepository
{
 public const PREFIX='inventory.issues.';
 public const KINDS=['issue'=>'Store issue','return'=>'Return to store','supplier_return'=>'Return to supplier'];
 public const FROM='store_documents r JOIN warehouses w ON w.id=r.warehouse_id LEFT JOIN projects p ON p.id=r.project_id LEFT JOIN departments d ON d.id=r.department_id';
 public static function scope(string $verb='view'): array {
  [$w,$wp]=S::warehouseScope(self::PREFIX.$verb);[$v,$vp]=S::warehouseScope('inventory.view');[$p,$pp]=P::scope('projects.view','p');
  [$m,$mp]=M::scope('materials.view','m');
  [$pr,$prp]=PR::scope('purchases.pr.view','pr');[$g,$gp]=GRN::scope();
  [$iq,$ip]=I::scope();$indentFrom=preg_replace('/(?<![A-Za-z0-9_])r\./','ir.',str_replace('material_indents r ','material_indents ir ',I::FROM));$iq=preg_replace('/(?<![A-Za-z0-9_])r\./','ir.',$iq);
  return ["(r.indent_id IS NULL OR EXISTS(SELECT 1 FROM $indentFrom WHERE ir.id=r.indent_id AND ir.deleted_at IS NULL AND ($iq))) AND w.deleted_at IS NULL AND ($w) AND ($v) AND (r.project_id IS NULL OR (p.deleted_at IS NULL AND ($p))) AND (r.pr_id IS NULL OR EXISTS(SELECT 1 FROM purchase_requests pr WHERE pr.id=r.pr_id AND pr.deleted_at IS NULL AND ($pr))) AND (r.grn_id IS NULL OR EXISTS(SELECT 1 FROM goods_receipts gr JOIN warehouses w ON w.id=gr.warehouse_id JOIN purchase_orders o ON o.id=gr.po_id JOIN projects p ON p.id=o.project_id WHERE gr.id=r.grn_id AND gr.deleted_at IS NULL AND ($g))) AND NOT EXISTS(SELECT 1 FROM store_document_items x JOIN materials m ON m.id=x.material_id WHERE x.document_id=r.id AND x.deleted_at IS NULL AND (m.deleted_at IS NOT NULL OR NOT ($m)))",[...$ip,...$wp,...$vp,...$pp,...$prp,...$gp,...$mp]];
 }
 public static function find(int $id,string $verb='view',bool $lock=false): ?array {
  [$q,$p]=self::scope($verb);return DB::one('SELECT r.*,w.name AS warehouse,p.code AS project_code,p.name AS project,d.name AS department FROM '.self::FROM." WHERE r.id=? AND r.deleted_at IS NULL AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);
 }
 private static function raw(int $id,bool $lock=false): array {return DB::one('SELECT * FROM store_documents WHERE id=? AND deleted_at IS NULL'.($lock?' FOR UPDATE':''),[$id])??throw new HttpException(404,'Store document unavailable.');}
 public static function rawLines(int $id,bool $lock=false): array {return DB::all(($lock?'SELECT l.* FROM store_document_items l':'SELECT l.*,m.code,m.name FROM store_document_items l JOIN materials m ON m.id=l.material_id').' WHERE l.document_id=? AND l.deleted_at IS NULL ORDER BY l.material_id,l.id'.($lock?' FOR UPDATE':''),[$id]);}
 public static function lines(int $id): array {self::find($id)??throw new HttpException(404,'Store document unavailable.');$rows=self::rawLines($id);if(!can('inventory.view_costs'))foreach($rows as &$l)unset($l['unit_cost']);return $rows;}
 public static function options(string $type): array {
  if($type==='issue'){[$q,$p]=self::scope();return array_column(DB::all('SELECT r.id,r.number FROM '.self::FROM." WHERE r.deleted_at IS NULL AND r.kind='issue' AND r.status='posted' AND ($q) ORDER BY r.number",$p),'number','id');}
  if($type==='pr'){[$q,$p]=PR::scope();return array_column(DB::all("SELECT r.id,r.number FROM purchase_requests r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND r.status='approved' AND ($q) ORDER BY r.number",$p),'number','id');}
  [$q,$p]=GRN::scope();return array_column(DB::all("SELECT r.id,r.number FROM goods_receipts r JOIN warehouses w ON w.id=r.warehouse_id JOIN purchase_orders o ON o.id=r.po_id JOIN projects p ON p.id=o.project_id WHERE r.deleted_at IS NULL AND r.status='posted' AND ($q) ORDER BY r.number",$p),'number','id');
 }
 public static function fields(bool $create=true): array {
  $common=['date'=>['label'=>'Document date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'received_by_name'=>['label'=>'Received by / handed over to','rules'=>'required|string|max:190'],'reference'=>['label'=>'Paper / work-order / indent reference','rules'=>'nullable|string|max:190'],'notes'=>['label'=>'Purpose / reason','rules'=>'required|string|min:15|max:2000','textarea'=>true]];
  if(!$create)return $common;
  [$q,$p]=P::scope();$projects=array_column(DB::all("SELECT p.id,CONCAT(p.code,' · ',p.name) AS label FROM projects p WHERE p.deleted_at IS NULL AND p.status='active' AND ($q) ORDER BY p.code",$p),'label','id');
  return ['kind'=>['label'=>'Document type','rules'=>'required|in:issue,return,supplier_return','options'=>self::KINDS,'default'=>'issue'],'warehouse_id'=>['label'=>'Warehouse (direct issues only)','rules'=>'nullable|int','options'=>S::warehouses(self::PREFIX.'create')],'project_id'=>['label'=>'Project cost centre (direct issues only)','rules'=>'nullable|int','options'=>$projects],'department_id'=>['label'=>'Department cost centre (direct issues only)','rules'=>'nullable|int','options'=>array_column(DB::all('SELECT id,name FROM departments WHERE deleted_at IS NULL ORDER BY name'),'name','id')],'sample_ref'=>['label'=>'Sample / showroom cost centre (direct issues only)','rules'=>'nullable|string|max:190'],'pr_id'=>['label'=>'Approved purchase request (copies project, store and material lines)','rules'=>'nullable|int','options'=>self::options('pr')],'indent_id'=>['label'=>'Approved factory / site indent (copies request and materials)','rules'=>'nullable|int','options'=>I::issueOptions()],'original_id'=>['label'=>'Original posted issue (returns to store only)','rules'=>'nullable|int','options'=>self::options('issue')],'grn_id'=>['label'=>'Original goods receipt (supplier returns only)','rules'=>'nullable|int','options'=>self::options('grn')]]+$common;
 }
 /** Project → PR/PO → original document → current document → warehouse/material → budget. */
 private static function parents(array $r,string $verb,bool $active=true): void {
  if($r['project_id']){P::find((int)$r['project_id'])??throw new HttpException(404,'Project outside your scope.');$p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['project_id']]);if(!$p || ($active && $r['kind']==='issue' && $p['status']!=='active'))throw new HttpException(409,'Issue project must be active.');}
  if($r['pr_id']){PR::find((int)$r['pr_id'])??throw new HttpException(404,'Request outside your scope.');$pr=DB::one('SELECT * FROM purchase_requests WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['pr_id']]);if(!$pr || $pr['status']!=='approved' || (int)$pr['project_id']!==(int)$r['project_id'] || (int)$pr['warehouse_id']!==(int)$r['warehouse_id'])throw new HttpException(409,'Original approved request is unavailable.');}
  if($r['grn_id']){$g=GRN::find((int)$r['grn_id'])??throw new HttpException(404,'Receipt outside your scope.');DB::one('SELECT id FROM purchase_orders WHERE id=? FOR UPDATE',[$g['po_id']]);$g=GRN::find((int)$r['grn_id'],'inventory.grn.view',true);if(!$g || $g['status']!=='posted' || (int)$g['warehouse_id']!==(int)$r['warehouse_id'])throw new HttpException(409,'Original posted receipt required.');}
  if($r['original_id']){$o=self::find((int)$r['original_id'],'view',true);if(!$o || $o['kind']!=='issue' || $o['status']!=='posted' || (int)$o['warehouse_id']!==(int)$r['warehouse_id'] || (int)$o['project_id']!==(int)$r['project_id'])throw new HttpException(409,'Original posted issue required.');}
  if(!empty($r['indent_id']))I::issueSource((int)$r['indent_id'],$active && $r['kind']==='issue');
  if(($r['date']??'')>date('Y-m-d'))throw new HttpException(422,'Future movement dates are not allowed.');if($r['original_id'] && $r['date']<$o['date'])throw new HttpException(422,'Return date precedes the original issue.');if($r['grn_id'] && $r['date']<$g['received_at'])throw new HttpException(422,'Return date precedes the original receipt.');
  S::warehouse((int)$r['warehouse_id'],'inventory.view');S::warehouse((int)$r['warehouse_id'],self::PREFIX.$verb);
 }
 private static function draft(int $id,string $verb='edit'): array {
  $r=self::find($id,$verb)??throw new HttpException(404,'Store document outside your scope.');self::parents($r,$verb,false);$r=self::find($id,$verb,true)??throw new HttpException(404,'Store document unavailable.');if($r['status']!=='draft')throw new HttpException(409,'Reviewed store documents are locked.');return $r;
 }
 public static function editable(int $id): bool {$r=self::find($id,'edit');return $r && $r['status']==='draft';}
 public static function lockDocuments(int $id): void {self::draft($id);}
 public static function save(array $input,?int $id=null,string $reason=''): int {
  return DB::transaction(function()use($input,$id,$reason){
   foreach(['status','number','currency','approval_id','posted_at','unit_cost','reserved_qty'] as $k)if(array_key_exists($k,$input))throw new HttpException(422,'Workflow and valuation fields are server controlled.');
   $old=$id?self::draft($id):null;if($old){S::reason($reason);foreach(['kind','warehouse_id','project_id','department_id','sample_ref','pr_id','original_id','grn_id','indent_id'] as $k)if(array_key_exists($k,$input))throw new HttpException(422,'Document source and cost centre are fixed.');}
   [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::fields(!$old)));if($e)throw new HttpException(422,implode(' ',$e));if($d['date']>date('Y-m-d'))throw new HttpException(422,'Future movements cannot be recorded.');
   if(!$old){
    $d['currency']=strtoupper((string)setting('finance.currency','EGP'));
    $type=$d['kind'];$sources=array_filter([$d['pr_id'],$d['original_id'],$d['grn_id'],$d['indent_id']]);
    if(count($sources)>1 || ($d['indent_id'] && $type!=='issue') || ($type==='issue' && ($d['original_id'] || $d['grn_id'])) || ($type==='return' && !$d['original_id']) || ($type==='supplier_return' && !$d['grn_id']))throw new HttpException(422,'Choose the original source for this document type.');
    $source=null;$indent=null;
    if($d['indent_id']){$indent=I::issueSource((int)$d['indent_id']);$d['pr_id']=$indent['pr_id'];$source=PR::find((int)$d['pr_id'])??throw new HttpException(404,'Original request unavailable.');}
    elseif($d['original_id'])$source=self::find((int)$d['original_id'])??throw new HttpException(404,'Original issue unavailable.');
    elseif($d['grn_id'])$source=GRN::find((int)$d['grn_id'])??throw new HttpException(404,'Original receipt unavailable.');
    elseif($d['pr_id'])$source=PR::find((int)$d['pr_id'])??throw new HttpException(404,'Original request unavailable.');
    if($source){if($d['warehouse_id'] || $d['project_id'] || $d['department_id'] || $d['sample_ref'])throw new HttpException(422,'Leave direct cost-centre fields empty when using an original source.');$d['warehouse_id']=$source['warehouse_id'];$d['project_id']=$source['project_id'];$d['department_id']=$type==='return'?$source['department_id']:null;$d['sample_ref']=$type==='return'?$source['sample_ref']:null;if($type==='return'){$d['indent_id']=$source['indent_id'];$d['pr_id']=$source['pr_id'];$d['currency']=$source['currency'];}}
    elseif(!$d['warehouse_id'] || count(array_filter([$d['project_id'],$d['department_id'],$d['sample_ref']]))!==1)throw new HttpException(422,'Choose one project, department or sample cost centre and a warehouse.');
    if($d['department_id'] && !DB::value('SELECT id FROM departments WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$d['department_id']]))throw new HttpException(422,'Department unavailable.');
    self::parents($d,'create');$id=DB::insert('store_documents',$d+['number'=>Numbering::next('store_document'),'created_by'=>Auth::id()]);Audit::created('store_document',$id,$d);
    if($source){
     if($type==='return')$rows=self::rawLines((int)$source['id'],true);
     elseif($type==='supplier_return')$rows=DB::all('SELECT * FROM goods_receipt_items WHERE grn_id=? ORDER BY material_id,id FOR UPDATE',[$source['id']]);
     else $rows=DB::all('SELECT * FROM purchase_request_items WHERE request_id=? AND deleted_at IS NULL AND requested_qty>0 ORDER BY material_id,id FOR UPDATE',[$source['id']]);
     $indentLines=$indent?array_column(I::rawLines((int)$indent['id'],true),null,'pr_item_id'):[];
     foreach($rows as $l){if($indent && (!isset($indentLines[$l['id']]) || bccomp($indentLines[$l['id']]['qty'],'0',3)===0))continue;M::find((int)$l['material_id'])??throw new HttpException(404,'Source material outside your scope.');$x=['document_id'=>$id,'indent_item_id'=>$indent?($indentLines[$l['id']]['id']??null):($type==='return'?($l['indent_item_id']??null):null),'material_id'=>$l['material_id'],'unit'=>$l['unit'],'qty'=>'0.000','budget_line_id'=>$type==='supplier_return'?null:$l['budget_line_id'],'pr_item_id'=>$type==='issue'?$l['id']:($type==='return'?$l['pr_item_id']:null),'original_item_id'=>$type==='return'?$l['id']:null,'grn_item_id'=>$type==='supplier_return'?$l['id']:null,'unit_cost'=>$type==='return'?$l['unit_cost']:null,'created_by'=>Auth::id()];$line=DB::insert('store_document_items',$x);Audit::created('store_document_item',$line,$x);}
    }
   }else{$id=(int)$old['id'];self::state($old,$d,$reason);}
   self::reindex($id);return $id;
  });
 }
 public static function lineFields(array $r,bool $new=false): array {
  $f=[];if($new){$f['material_id']=['label'=>'Material','rules'=>'required|int','options'=>B::materialOptions()];if($r['project_id']){[$q,$p]=B::scope(B::PREFIX.'consume');$f['budget_line_id']=['label'=>'Approved project budget line','rules'=>'required|int','options'=>array_column(DB::all("SELECT l.id,l.description FROM budget_lines l JOIN project_budgets b ON b.id=l.budget_id JOIN projects p ON p.id=b.project_id WHERE b.project_id=? AND b.status='approved' AND b.deleted_at IS NULL AND l.deleted_at IS NULL AND ($q)",[$r['project_id'],...$p]),'description','id')];}}
  return $f+['qty'=>['label'=>'Quantity in stock units (zero omits a copied line)','rules'=>'required|decimal','type'=>'number','step'=>'0.001','min'=>0]];
 }
 public static function saveLine(int $id,array $input,?int $line=null,string $reason=''): int {
  return DB::transaction(function()use($id,$input,$line,$reason){$r=self::draft($id);if($line)S::reason($reason);foreach(['unit','unit_cost','reserved_qty','pr_item_id','original_item_id','grn_item_id','indent_item_id'] as $k)if(array_key_exists($k,$input))throw new HttpException(422,'Copied identities and costs cannot be supplied.');
   $old=$line?DB::one('SELECT * FROM store_document_items WHERE id=? AND document_id=? AND deleted_at IS NULL FOR UPDATE',[$line,$id]):null;if($line && !$old)throw new HttpException(404,'Material line unavailable.');if(!$line && ($r['kind']!=='issue' || $r['pr_id']))throw new HttpException(409,'Source documents have fixed copied material lines.');
   if($old && (isset($input['material_id']) || isset($input['budget_line_id'])))throw new HttpException(422,'Line identity is fixed.');
   [$d,$e]=Validator::make($input,array_map(fn($f)=>$f['rules'],self::lineFields($r,!$old)));if($e)throw new HttpException(422,implode(' ',$e));$d['qty']=S::qty($d['qty'],true);
   if(!$old){$m=M::find((int)$d['material_id']);if(!$m || !$m['is_active'])throw new HttpException(422,'Accessible active material required.');if(DB::value('SELECT id FROM store_document_items WHERE document_id=? AND material_id=? AND deleted_at IS NULL FOR UPDATE',[$id,$m['id']]))throw new HttpException(422,'Material already appears on this voucher.');$d['unit']=DB::value('SELECT u.code FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.id=?',[$m['id']]);$d['budget_line_id']=$d['budget_line_id']??null;$line=DB::insert('store_document_items',$d+['document_id'=>$id,'created_by'=>Auth::id()]);Audit::created('store_document_item',$line,$d);}
   else{DB::update('store_document_items',$d+['updated_by'=>Auth::id()],'id=?',[$line]);Audit::updated('store_document_item',$line,$old,$d,$reason);}return $line;
  });
 }
 private static function budgetLine(array $r,array $l): void {
  if(!$r['project_id'] || $r['kind']==='supplier_return')return;
  $bl=B::line((int)$l['budget_line_id'],B::PREFIX.'consume',true)??throw new HttpException(404,'Budget line outside consumption scope.');$b=B::find((int)$bl['budget_id'],B::PREFIX.'consume',true);
  if(!$b || $b['status']!=='approved' || (int)$b['project_id']!==(int)$r['project_id'] || $bl['unit']!==$l['unit'] || ($bl['material_id'] && (int)$bl['material_id']!==(int)$l['material_id']))throw new HttpException(409,'A matching approved project budget line is required.');
 }
 public static function returned(int $item): array {
  $t=['qty'=>'0.000','reserved'=>'0.000'];foreach(DB::all("SELECT l.qty,l.reserved_qty FROM store_document_items l JOIN store_documents r ON r.id=l.document_id WHERE l.original_item_id=? AND l.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='posted' ORDER BY l.id FOR UPDATE",[$item]) as $l){$t['qty']=bcadd($t['qty'],$l['qty'],3);$t['reserved']=bcadd($t['reserved'],$l['reserved_qty'],3);}return $t;
 }
 /** Repeated at submission and final approval; final approval refuses changed valuation/reservation basis. */
 private static function checkLine(array $r,array $l): array {
  $m=M::find((int)$l['material_id']);if(!$m || ($r['kind']!=='return' && !$m['is_active']))throw new HttpException(404,'Material outside your scope.');
  I::checkIssue($r,$l);self::budgetLine($r,$l);$b=S::lockBalance((int)$l['material_id'],(int)$r['warehouse_id'],$r['kind']!=='return');$t=S::ledgerTotals((int)$l['material_id'],(int)$r['warehouse_id']);if(bccomp($b['on_hand'],$t['on_hand'],3)!==0 || bccomp($b['reserved'],$t['reserved'],3)!==0)throw new HttpException(409,'Reconcile stock before submitting or approving.');
  if(DB::value('SELECT u.code FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.id=? FOR UPDATE',[$l['material_id']])!==$l['unit'])throw new HttpException(409,'Material stock unit changed.');
  $held='0.000';$cost=$b['avg_cost'];
  if($r['kind']==='issue'){
   if($l['pr_item_id']){$pr=DB::one('SELECT * FROM purchase_request_items WHERE id=? AND request_id=? AND deleted_at IS NULL FOR UPDATE',[$l['pr_item_id'],$r['pr_id']]);if(!$pr || (int)$pr['material_id']!==(int)$l['material_id'] || (int)$pr['budget_line_id']!==(int)$l['budget_line_id'])throw new HttpException(409,'Request material allocation changed.');$used=IssueBudgetRepository::totals((int)$l['pr_item_id']);if(bccomp(bcadd($used['qty'],$l['qty'],3),$pr['requested_qty'],3)>0)throw new HttpException(409,'Issue exceeds the approved request remainder.');$sr=DB::one('SELECT * FROM stock_reservations WHERE mto_item_id=? AND warehouse_id=? FOR UPDATE',[$pr['mto_item_id'],$r['warehouse_id']]);$remaining=bcsub($pr['stock_qty'],$used['reserved'],3);if(bccomp($remaining,'0',3)<0 || bccomp($remaining,$sr['qty']??'0',3)!==0)throw new HttpException(409,'Original request reservation is inconsistent.');$held=bccomp($l['qty'],$remaining,3)<0?$l['qty']:$remaining;}
   if(bccomp($l['qty'],bcadd(bcsub($b['on_hand'],$b['reserved'],3),$held,3),3)>0)throw new HttpException(409,'Insufficient available stock. Other project reservations are protected.');
   if($r['project_id'] && $cost===null)throw new HttpException(409,'Project issues require a known stock cost. Establish valuation through approved stock records.');
  }elseif($r['kind']==='return'){
   $o=DB::one('SELECT * FROM store_document_items WHERE id=? AND document_id=? AND deleted_at IS NULL FOR UPDATE',[$l['original_item_id'],$r['original_id']])??throw new HttpException(409,'Original issue line unavailable.');$used=self::returned((int)$o['id']);if(bccomp($l['qty'],bcsub($o['qty'],$used['qty'],3),3)>0)throw new HttpException(409,'Return exceeds the original issued quantity remaining.');$left=bcsub($o['reserved_qty'],$used['reserved'],3);$held=bccomp($l['qty'],$left,3)<0?$l['qty']:$left;$cost=$o['unit_cost'];
  }else{
   $g=DB::one('SELECT * FROM goods_receipt_items WHERE id=? AND grn_id=? FOR UPDATE',[$l['grn_item_id'],$r['grn_id']])??throw new HttpException(409,'Original receipt line unavailable.');
   if(bccomp($l['qty'],bcsub($g['qty_received'],$g['returned_qty'],3),3)>0)throw new HttpException(409,'Supplier return exceeds the accepted receipt remainder.');if(bccomp($l['qty'],bcsub($b['on_hand'],$b['reserved'],3),3)>0)throw new HttpException(409,'Supplier return cannot use reserved stock.');
  }
  return ['unit_cost'=>$cost,'reserved_qty'=>$held];
 }
 public static function submit(int $id): int {
  return DB::transaction(function()use($id){$r=self::draft($id,'submit');self::parents($r,'submit');if($r['currency']!==strtoupper((string)setting('finance.currency','EGP')))throw new HttpException(409,'Document and stock costing currencies differ.');GRN::evidence($id,'store_document','inventory.issues.required_documents');$positive=false;
   foreach(self::rawLines($id,true) as $l){if(bccomp($l['qty'],'0',3)===0)continue;$positive=true;$d=self::checkLine($r,$l);DB::update('store_document_items',$d,'id=?',[$l['id']]);Audit::updated('store_document_item',(int)$l['id'],$l,$d,'Snapshot valuation and reserved stock for independent review');}
   if(!$positive)throw new HttpException(422,'Enter at least one positive material quantity.');
   $a=Approval::request('store_document','store_document',$id,$r['number'],['reason'=>$r['notes'],'url'=>route('store_documents.show',['id'=>$id]),'payload'=>['kind'=>self::KINDS[$r['kind']],'date'=>$r['date']]]);self::state($r,['status'=>'pending','approval_id'=>$a]);return $a;
  });
 }
 private static function reservation(array $r,array $l): void {
  if(!$l['pr_item_id'] || bccomp($l['reserved_qty'],'0',3)===0)return;
  $pr=DB::one('SELECT mto_item_id FROM purchase_request_items WHERE id=? FOR UPDATE',[$l['pr_item_id']]);$sr=DB::one('SELECT * FROM stock_reservations WHERE mto_item_id=? AND warehouse_id=? FOR UPDATE',[$pr['mto_item_id'],$r['warehouse_id']])??throw new HttpException(409,'Original reservation unavailable.');
  $qty=$r['kind']==='return'?bcadd($sr['qty'],$l['reserved_qty'],3):bcsub($sr['qty'],$l['reserved_qty'],3);$d=['qty'=>$qty,'status'=>bccomp($qty,'0',3)===0?'released':'active','version'=>(int)$sr['version']+1,'updated_by'=>Auth::id()];DB::update('stock_reservations',$d,'id=?',[$sr['id']]);Audit::updated('stock_reservation',(int)$sr['id'],$sr,$d,'Consume or restore original request allocation through approved store document');\App\Modules\Inventory\ReservationRepository::reindex((int)$sr['id']);
 }
 private static function directBudget(array $r,array $l): void {
  $used=self::returned((int)$l['id']);$qty=bcsub($l['qty'],$used['qty'],3);$amount=IssueBudgetRepository::round(bcmul($qty,$l['unit_cost'],8));$d=['source_type'=>'issue','source_id'=>$r['id'],'source_line'=>(string)$l['id'],'committed_qty'=>$qty,'actual_qty'=>$qty,'committed_amount'=>$amount,'actual_amount'=>$amount];
  B::recordConsumption((int)$l['budget_line_id'],$d,'Reconcile posted store issue and original-source returns');B::clearBlockedAttempts((int)$l['budget_line_id'],$d,'Reconcile posted store issue and original-source returns');
 }
 private static function supplier(array $r,array $l): void {
  $g=DB::one('SELECT * FROM goods_receipt_items WHERE id=? FOR UPDATE',[$l['grn_item_id']]);$po=DB::one('SELECT * FROM purchase_order_items WHERE id=? FOR UPDATE',[$g['po_item_id']]);if(bccomp($po['received_qty'],$l['qty'],3)<0)throw new HttpException(409,'Order received history is inconsistent.');
  $returned=bcadd($g['returned_qty'],$l['qty'],3);DB::update('goods_receipt_items',['returned_qty'=>$returned],'id=?',[$g['id']]);Audit::updated('goods_receipt_item',(int)$g['id'],$g,['returned_qty'=>$returned],'Approved supplier return');$net=bcsub($po['received_qty'],$l['qty'],3);DB::update('purchase_order_items',['received_qty'=>$net],'id=?',[$po['id']]);Audit::updated('purchase_order_item',(int)$po['id'],$po,['received_qty'=>$net],'Approved supplier return');
 }
 private static function checkReceiptBills(array $r): void {
  $value='0.000000';foreach(DB::all('SELECT g.qty_received,g.returned_qty,l.qty,l.gross_amount FROM goods_receipt_items g JOIN purchase_order_items l ON l.id=g.po_item_id WHERE g.grn_id=? FOR UPDATE',[$r['grn_id']]) as $l)$value=bcadd($value,bcdiv(bcmul(bcsub($l['qty_received'],$l['returned_qty'],3),$l['gross_amount'],8),$l['qty'],8),8);
  $billed='0.00';foreach(DB::all("SELECT total FROM vendor_bills WHERE grn_id=? AND deleted_at IS NULL AND status IN('pending','approved','partially_paid','paid') FOR UPDATE",[$r['grn_id']]) as $b)$billed=bcadd($billed,$b['total'],2);
  if(bccomp($billed,IssueBudgetRepository::round($value),2)>0)throw new HttpException(409,'Receipt-linked bills exceed the goods remaining after this return. Resolve the supplier accounting before returning these goods.');
 }
 public static function decide(array $a,bool $approved): void {
  $r=self::raw((int)$a['entity_id']);self::parents($r,$approved?'approve':'view',false);$r=self::raw((int)$r['id'],true);
  if($a['entity_type']!=='store_document' || $a['type']!=='store_document' || $r['status']!=='pending' || (int)$r['approval_id']!==(int)$a['id'])throw new HttpException(409,'Store approval is stale.');
  if(!$approved){self::state($r,['status'=>'draft'],$a['decision_note']??'Store approval withdrawn or rejected');return;}
  self::find((int)$r['id'],'approve')??throw new HttpException(404,'Store document outside approval scope.');self::parents($r,'approve');if($r['currency']!==strtoupper((string)setting('finance.currency','EGP')))throw new HttpException(409,'Stock costing currency changed.');GRN::evidence((int)$r['id'],'store_document','inventory.issues.required_documents');
  $lines=self::rawLines((int)$r['id'],true);
  foreach($lines as $l){if(bccomp($l['qty'],'0',3)===0)continue;$checked=self::checkLine($r,$l);if($checked['unit_cost']!==$l['unit_cost'] || bccomp($checked['reserved_qty'],$l['reserved_qty'],3)!==0)throw new HttpException(409,'Stock valuation or reservation changed during review. Withdraw and resubmit.');
   $return=$r['kind']==='return';S::documentMovement((int)$l['material_id'],(int)$r['warehouse_id'],$return?$l['qty']:bcsub('0',$l['qty'],3),$return?$l['reserved_qty']:bcsub('0',$l['reserved_qty'],3),$l['unit_cost'],$return?'issue_return':($r['kind']==='issue'?'issue':'vendor_return'),(int)$r['id'],(int)$l['id'],$r['project_id']?(int)$r['project_id']:null);self::reservation($r,$l);if($r['kind']==='supplier_return')self::supplier($r,$l);
  }
  self::state($r,['status'=>'posted','posted_at'=>date('Y-m-d H:i:s')]);
  if($r['kind']==='supplier_return'){
   self::checkReceiptBills($r);$po=DB::one('SELECT o.* FROM purchase_orders o JOIN goods_receipts g ON g.po_id=o.id WHERE g.id=? FOR UPDATE',[$r['grn_id']]);$any=DB::value('SELECT id FROM purchase_order_items WHERE po_id=? AND received_qty>0 LIMIT 1 FOR UPDATE',[$po['id']]);$status=$any?'partially_received':'approved';DB::update('purchase_orders',['status'=>$status],'id=?',[$po['id']]);Audit::updated('purchase_order',(int)$po['id'],$po,['status'=>$status],'Approved supplier return reopens physical delivery remainder');\App\Modules\Orders\PurchaseOrderRepository::reindex((int)$po['id']);
  }elseif($r['project_id'])foreach($lines as $l){if(bccomp($l['qty'],'0',3)===0)continue;if($l['pr_item_id'])IssueBudgetRepository::reconcile((int)$l['pr_item_id'],'Reconcile original request issue, return and payment totals');else {if($r['kind']==='return'){$original=self::raw((int)$r['original_id']);$line=DB::one('SELECT * FROM store_document_items WHERE id=? FOR UPDATE',[$l['original_item_id']]);self::directBudget($original,$line);}else self::directBudget($r,$l);}}
 }
 private static function state(array $r,array $d,?string $reason=null): void {DB::update('store_documents',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]);Audit::updated('store_document',(int)$r['id'],$r,$d,$reason);self::reindex((int)$r['id']);}
 public static function delete(int $id,string $reason): void {S::reason($reason);DB::transaction(function()use($id,$reason){$r=self::draft($id,'delete');if($r['approval_id'])throw new HttpException(409,'Reviewed store documents cannot be deleted.');self::state($r,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted('store_document',$id,$r,$reason);Search::remove('store_document',$id);});}

 public static function importInput(array $row): array {
  return DB::transaction(function()use($row){$id=(int)DB::value('SELECT id FROM store_documents WHERE number=? AND deleted_at IS NULL',[$row['voucher_number']??'']);self::find($id,'import')??throw new HttpException(422,'Voucher outside import scope.');$r=self::draft($id);$line=(int)($row['line_id']??0);if(!DB::value('SELECT id FROM store_document_items WHERE id=? AND document_id=? AND deleted_at IS NULL FOR UPDATE',[$line,$id]))throw new HttpException(422,'Material line does not belong to this draft.');$reason=(string)($row['reason']??'');S::reason($reason);return [$id,$line,['qty'=>S::qty($row['qty']??'',true)],$reason];});
 }
 public static function authorization(int $id): array {
  $r=self::find($id)??throw new HttpException(404,'Store document unavailable.');$rows=[['label'=>'Prepared by','name'=>(string)DB::value('SELECT name FROM users WHERE id=?',[$r['created_by']]),'decision'=>$r['created_at']]];
  if($r['approval_id'])foreach(DB::all('SELECT s.label,s.status,s.decided_at,u.name FROM approval_steps s LEFT JOIN users u ON u.id=s.decided_by WHERE s.approval_id=? ORDER BY s.step_no',[$r['approval_id']]) as $s)$rows[]=['label'=>$s['label'],'name'=>$s['name']??'—','decision'=>t(ucfirst($s['status'])).' · '.($s['decided_at']??'—')];return $rows;
 }
 public static function searchRows(): array {return array_map(fn($r)=>[(int)$r['id'],$r['number'],$r['reference'].' '.$r['notes'],t(self::KINDS[$r['kind']]),route('store_documents.show',['id'=>$r['id']]),self::PREFIX.'view'],DB::all('SELECT * FROM store_documents WHERE deleted_at IS NULL'));}
 public static function reindex(int $id): void {$r=DB::one('SELECT * FROM store_documents WHERE id=? AND deleted_at IS NULL',[$id]);if($r)Search::index('store_document',$id,$r['number'],$r['reference'].' '.$r['notes'],t(self::KINDS[$r['kind']]),route('store_documents.show',['id'=>$id]),self::PREFIX.'view');}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT r.id FROM '.self::FROM." WHERE r.deleted_at IS NULL AND ($q))",$p];}
}
