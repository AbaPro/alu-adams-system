<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/workflow_fixtures.php';
use App\Core\{Approval,Attachments,Auth,DB,HttpException,Permission,Router,Storage};
use App\Modules\Mto\{MtoRepository as M,MtoPrerequisiteRepository as Links};
use App\Modules\Technical\SubmittalRepository as Sub;
use App\Modules\WorkOrders\WorkOrderRepository as W;
use App\Modules\Indents\IndentRepository as I;
use App\Modules\StoreIssues\StoreRepository as Store;
use App\Modules\Production\{ProductionRepository as Production,MaterialHandoverRepository as Handover};
use App\Modules\Orders\{CollectionRepository as Pickup,PurchaseOrderRepository as PO};

function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo "ok   $message\n";}
function rejects(callable $fn,int $status,string $message): void {
    DB::run('SAVEPOINT workflow_expected_failure');
    try{$fn();}catch(HttpException $e){DB::run('ROLLBACK TO SAVEPOINT workflow_expected_failure');check($e->status===$status,$message.' ('.$e->getMessage().')');return;}
    throw new RuntimeException('Expected rejection: '.$message);
}
Router::load();$reason='Fictional company workflow verification';$paths=[];
$act=function(int $id){$_SESSION=['user_id'=>$id];(new ReflectionClass(Auth::class))->getProperty('user')->setValue(null,null);(new ReflectionClass(Auth::class))->getProperty('loaded')->setValue(null,false);Permission::reset();};
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel'");$supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim'");
$proof=function(string $entity,int $id,string $category='document')use(&$paths){$tmp=tempnam('/tmp','workflow-proof-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<h1>Fictional signed workflow evidence</h1>');file_put_contents($tmp,$pdf->Output('','S'));try{[$aid]=Attachments::store(['name'=>'fictional-workflow.pdf','tmp_name'=>$tmp,'size'=>filesize($tmp),'error'=>UPLOAD_ERR_OK],$entity,$id,$category);$paths[]=DB::one('SELECT disk,path FROM attachments WHERE id=?',[$aid]);}finally{unlink($tmp);}};
$review=function(int $a,int $actor,int $steps=1)use($act,$admin,$reason){$act($actor);for($n=0;$n<$steps;$n++)Approval::decide($a,'approve',$reason);$act($admin);};
try{
 DB::pdo()->beginTransaction();$act($admin);
 $project=(int)DB::value("SELECT id FROM projects WHERE code='46' AND deleted_at IS NULL");
 $contract=(int)DB::value("SELECT id FROM contracts WHERE project_id=? AND status='signed'",[$project]);
 $m=M::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14']);M::saveLine($m,['section'=>'OTHER','description'=>'Fictional workflow line','unit'=>'pc','qty'=>'1','required_date'=>date('Y-m-d',strtotime('+7 days'))]);$proof('mto',$m);
 rejects(fn()=>M::submit($m),422,'MTO cannot release procurement without approved drawing links');
 $drawing=WorkflowFixtures::drawing($m);
 DB::update('contracts',['status'=>'draft'],'id=?',[$contract]);rejects(fn()=>M::submit($m),409,'MTO requires signed contract');
 $sub=Sub::save(['project_id'=>$project,'type'=>'shop_drawing','title'=>'Fictional unsigned-contract package','consultant'=>'Fictional consultant','response_due_at'=>date('Y-m-d',strtotime('+7 days'))]);$proof('submittal',$sub,'drawing');rejects(fn()=>Sub::review($sub),409,'Technical package cannot be released before contract signing');DB::update('contracts',['status'=>'signed'],'id=?',[$contract]);
 DB::update('submittals',['status'=>'rejected'],'id=?',[$drawing]);rejects(fn()=>M::submit($m),409,'Rejected consultant revision blocks MTO submission');DB::update('submittals',['status'=>'approved_as_noted'],'id=?',[$drawing]);
 $a=M::submit($m);$act($ops);Approval::decide($a,'approve',$reason);DB::update('submittals',['is_current'=>0],'id=?',[$drawing]);rejects(fn()=>Approval::decide($a,'approve',$reason),409,'Stale drawing blocks final MTO approval');check(DB::value('SELECT status FROM approvals WHERE id=?',[$a])==='pending','Stale prerequisite rolls back the actual approval decision');DB::update('submittals',['is_current'=>1],'id=?',[$drawing]);Approval::decide($a,'approve',$reason);$act($admin);$revision=M::revise($m,$reason);check(count(Links::links($revision))===1,'MTO revisions retain explicit consultant revision links');M::delete($revision,$reason);
 rejects(fn()=>Links::save($m,[[1]],$reason),409,'Approved MTO links cannot be changed even with malformed input');
 $foreign=Sub::save(['project_id'=>$project,'type'=>'calc','title'=>'Fictional unapproved link','consultant'=>'Fictional consultant','response_due_at'=>date('Y-m-d',strtotime('+7 days'))]);$draft=M::save(['project_id'=>$project,'date'=>date('Y-m-d'),'vat_rate'=>'14']);rejects(fn()=>Links::save($draft,[$foreign],$reason),422,'Draft consultant packages cannot be forged as approved MTO links');rejects(fn()=>Links::save($draft,[[1]],$reason),422,'Malformed nested link IDs are rejected without a server error');

 $pr=DB::one("SELECT pr.* FROM purchase_requests pr JOIN mtos m ON m.id=pr.mto_id WHERE pr.project_id=? AND pr.status='approved' AND m.is_current=1 AND m.status='approved' AND EXISTS(SELECT 1 FROM purchase_request_items pl JOIN stock_balances b ON b.material_id=pl.material_id AND b.warehouse_id=pr.warehouse_id WHERE pl.request_id=pr.id AND pl.requested_qty>0 AND b.avg_cost IS NOT NULL AND b.available>=0.100) ORDER BY pr.id",[$project]);
 $output=DB::one("SELECT * FROM project_items WHERE project_id=? AND qty>=2 AND deleted_at IS NULL ORDER BY id LIMIT 1",[$project]);
 $wo=W::save(['project_id'=>$project,'zone_id'=>$output['zone_id'],'discipline'=>'GI','date'=>date('Y-m-d'),'location_ref'=>'Fictional workflow factory batch','repeat_count'=>1,'order_type'=>'sample','routes'=>['assembly'],'deliver_to'=>'factory','expected_delivery'=>date('Y-m-d',strtotime('+7 days')),'mto_ids'=>[$pr['mto_id']]]);$wl=W::saveLine($wo,['project_item_id'=>$output['id'],'qty_per_location'=>2]);$review(W::submit($wo),$ops,2);
 $units=array_column(array_slice(Production::eligible($wo,$wl),0,2),'id');check(count($units)===2,'Two planned permanent identities available');$assignments=Production::assign($wo,$wl,$units,$reason);
 $before=(int)DB::value('SELECT COUNT(*) FROM production_logs');rejects(fn()=>Production::start($assignments[0],'cutting','Fictional bench','',$reason),409,'No factory handover blocks physical start');check((int)DB::value('SELECT COUNT(*) FROM production_logs')===$before,'Blocked start posts no progress');
 $indent=I::save(['work_order_id'=>$wo,'pr_id'=>$pr['id'],'destination'=>'factory','date'=>date('Y-m-d'),'required_date'=>date('Y-m-d',strtotime('+7 days')),'location_ref'=>'Fictional workflow bench']);
 $il=DB::one('SELECT l.* FROM material_indent_items l JOIN purchase_request_items p ON p.id=l.pr_item_id JOIN stock_balances b ON b.material_id=l.material_id WHERE l.indent_id=? AND b.avg_cost IS NOT NULL AND b.available>=0.100 ORDER BY l.id LIMIT 1',[$indent]);I::saveLine($indent,(int)$il['id'],['qty'=>'0.100'],$reason);rejects(fn()=>Handover::requireReady($wo),409,'Draft material plan cannot authorize production');$review(I::submit($indent),$ops,2);rejects(fn()=>Handover::requireReady($wo),409,'Approved indent and stock reservation alone cannot authorize production');
 $issue=function(string $qty)use($indent,$act,$supply,$proof,$review,$admin,$reason){$act($supply);$id=Store::save(['kind'=>'issue','indent_id'=>$indent,'date'=>date('Y-m-d'),'received_by_name'=>'Fictional factory receiver','notes'=>$reason]);$line=Store::lines($id)[0];Store::saveLine($id,['qty'=>$qty],(int)$line['id'],$reason);$proof('store_document',$id);$a=Store::submit($id);return [$id,$a,$line['id']];};
 [$issue1,$a,$issueLine]=$issue('0.050');$act($admin);rejects(fn()=>Handover::requireReady($wo),409,'Pending signed issue is insufficient');$review($a,$admin);rejects(fn()=>Handover::requireReady($wo),409,'Partial posted material handover is insufficient');
 [$issue2,$a]=$issue('0.050');$review($a,$admin);check(Handover::requireReady($wo)===$indent,'Two real partial approved issues complete the material handover');$log=Production::start($assignments[0],'cutting','Fictional bench','',$reason);check((int)Production::logRecord($log)['material_indent_id']===$indent,'Physical start retains its material release evidence');
 $act($supply);$ret=Store::save(['kind'=>'return','original_id'=>$issue1,'date'=>date('Y-m-d'),'received_by_name'=>'Fictional store receiver','notes'=>$reason]);$rl=Store::lines($ret)[0];Store::saveLine($ret,['qty'=>'0.025'],(int)$rl['id'],$reason);$proof('store_document',$ret);$a=Store::submit($ret);$review($a,$admin);rejects(fn()=>Production::start($assignments[1],'cutting','Fictional bench','',$reason),409,'Returned material no longer authorizes a new physical start');check(Production::logRecord($log)['status']==='active','Later return preserves already-started history');

 $po=DB::one("SELECT * FROM purchase_orders WHERE status='approved' AND deleted_at IS NULL LIMIT 1");check($po!==null,'Approved order fixture available');$pickup=Pickup::create((int)$po['id'],$supply,'Fictional supplier pickup',$reason,$reason);rejects(fn()=>Pickup::collect($pickup,$reason),422,'Pickup requires its own signed scan');$proof('purchase_order_collection',$pickup,'scan');$movements=(int)DB::value('SELECT COUNT(*) FROM stock_movements');Pickup::collect($pickup,$reason);check(Pickup::find($pickup)['status']==='collected'&&Pickup::find($pickup)['collected_at']!==null,'Representative pickup records actual collection');check((int)DB::value('SELECT COUNT(*) FROM stock_movements')===$movements,'Pickup does not invent a warehouse receipt');rejects(fn()=>Pickup::collect($pickup,$reason),409,'Duplicate collection blocked');rejects(fn()=>Pickup::lockDocuments($pickup),409,'Collected pickup papers are locked');rejects(fn()=>Pickup::delete($pickup,$reason),409,'Collected pickup history cannot be deleted');rejects(fn()=>PO::cancel((int)$po['id'],$reason),409,'Collected pickup prevents PO cancellation');
 $unused=Pickup::create((int)$po['id'],$supply,'Fictional unused pickup',$reason,$reason);Pickup::delete($unused,$reason);check(Pickup::find($unused)===null,'Unused assignment can be corrected through replacement');
 $act($ops);rejects(fn()=>Pickup::create((int)$po['id'],$supply,'Unauthorized pickup',$reason,$reason),404,'Pickup requires independent purchasing action scope');
 echo "All company workflow prerequisite checks passed.\n";
}finally{if(DB::pdo()->inTransaction())DB::pdo()->rollBack();foreach($paths as $file)Storage::disk($file['disk'])->delete($file['path']);}
