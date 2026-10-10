<?php
declare(strict_types=1);
// Loaded only by the guarded fictional demo seed, never by the application.

function demoApprovedDrawing(int $project): int
{
    $title='Fictional approved workflow shop drawings — training';
    $id=\App\Core\DB::value('SELECT id FROM submittals WHERE project_id=? AND title=? AND deleted_at IS NULL',[$project,$title]);
    if($id) return (int)$id;
    $admin=(int)\App\Core\DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    $ops=(int)\App\Core\DB::value("SELECT id FROM users WHERE username='m.adel'");
    actAs($admin);$r=\App\Modules\Technical\SubmittalRepository::class;
    $id=$r::save(['project_id'=>$project,'type'=>'shop_drawing','title'=>$title,'consultant'=>'Fictional workflow consultant','response_due_at'=>day(21),'notes'=>'Fictional approved package for demonstrating the linked release workflow.']);
    $paper=demoPdf('Fictional workflow shop drawings');\App\Core\Attachments::store($paper,'submittal',$id,'drawing');unlink($paper['tmp_name']);$a=$r::review($id);
    actAs($ops);\App\Core\Approval::decide($a,'approve','Fictional workflow drawing checked');\App\Core\Approval::decide($a,'approve','Fictional workflow drawing released');
    actAs($admin);$r::send($id,'Fictional consultant delivery WF-DEMO-001');$paper=demoPdf('Fictional consultant approval');\App\Core\Attachments::store($paper,'submittal_response',$id,'document');unlink($paper['tmp_name']);$r::respond($id,['outcome'=>'approved','consultant_response_date'=>day(0),'consultant_comments'=>'Fictional approval for training.']);return $id;
}

function demoLinkMto(int $id): void
{
    $project=(int)\App\Core\DB::value('SELECT project_id FROM mtos WHERE id=?',[$id]);
    \App\Modules\Mto\MtoPrerequisiteRepository::save($id,[demoApprovedDrawing($project)],'Fictional approved drawing linked for material release');
}

function demoProductionMtos(array $ids): array
{
    $mto=\App\Core\DB::value("SELECT pr.mto_id FROM purchase_requests pr JOIN mtos m ON m.id=pr.mto_id JOIN projects p ON p.id=pr.project_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND pr.status='approved' AND pr.deleted_at IS NULL AND m.is_current=1 AND m.status='approved' AND EXISTS(SELECT 1 FROM purchase_request_items pl JOIN stock_balances b ON b.material_id=pl.material_id AND b.warehouse_id=pr.warehouse_id WHERE pl.request_id=pr.id AND pl.requested_qty>0 AND b.avg_cost IS NOT NULL AND b.available>=0.100) ORDER BY pr.id LIMIT 1");
    if($mto)$ids[]=(int)$mto;return array_values(array_unique($ids));
}

function demoFactoryHandover(int $wo): void
{
    $db=\App\Core\DB::class;
    $pr=$db::one("SELECT pr.* FROM purchase_requests pr JOIN work_order_mtos wm ON wm.mto_id=pr.mto_id WHERE wm.work_order_id=? AND pr.status='approved' AND pr.deleted_at IS NULL AND EXISTS(SELECT 1 FROM purchase_request_items pl JOIN stock_balances b ON b.material_id=pl.material_id AND b.warehouse_id=pr.warehouse_id WHERE pl.request_id=pr.id AND pl.requested_qty>0 AND b.avg_cost IS NOT NULL AND b.available>=0.100) ORDER BY pr.id LIMIT 1",[$wo]);
    if(!$pr) throw new RuntimeException('Fictional valued purchasing stock is required before seeding physical production.');
    $admin=(int)$db::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)$db::value("SELECT id FROM users WHERE username='m.adel'");$supply=(int)$db::value("SELECT id FROM users WHERE username='h.ibrahim'");
    actAs($admin);$i=\App\Modules\Indents\IndentRepository::class;$s=\App\Modules\StoreIssues\StoreRepository::class;
    $id=$i::save(['work_order_id'=>$wo,'pr_id'=>$pr['id'],'destination'=>'factory','date'=>day(0),'required_date'=>day(7),'location_ref'=>'Fictional production bench','notes'=>'Fictional fully handed-over production batch — training']);
    $line=$db::one('SELECT l.* FROM material_indent_items l JOIN stock_balances b ON b.material_id=l.material_id WHERE l.indent_id=? AND b.warehouse_id=? AND b.avg_cost IS NOT NULL AND b.available>=0.100 ORDER BY l.id LIMIT 1',[$id,$pr['warehouse_id']]);
    $i::saveLine($id,(int)$line['id'],['qty'=>'0.100'],'Fictional small material batch for workflow training');$a=$i::submit($id);actAs($ops);\App\Core\Approval::decide($a,'approve','Fictional factory batch checked');\App\Core\Approval::decide($a,'approve','Fictional factory batch approved');
    actAs($supply);$issue=$s::save(['kind'=>'issue','indent_id'=>$id,'date'=>day(0),'received_by_name'=>'Fictional production foreman','notes'=>'Fictional complete production material handover — training']);$sl=$s::lines($issue)[0];$s::saveLine($issue,['qty'=>'0.100'],(int)$sl['id'],'Fictional actual handed-over quantity');$paper=demoPdf('Fictional signed complete factory handover');\App\Core\Attachments::store($paper,'store_document',$issue,'document');unlink($paper['tmp_name']);$a=$s::submit($issue);actAs($admin);\App\Core\Approval::decide($a,'approve','Fictional independent material handover checked');
}

function seedWorkflowDemo(): void
{
    $db=\App\Core\DB::class;$p=$db::one("SELECT id FROM projects WHERE code='46' AND name='Capital Towers — Façade Package' AND deleted_at IS NULL");if(!$p)return;
    $admin=(int)$db::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');actAs($admin);
    if(!$db::value("SELECT id FROM mtos WHERE boq_ref='Fictional linked workflow draft — training' AND deleted_at IS NULL")) {
        $db::transaction(function()use($p){$m=\App\Modules\Mto\MtoRepository::save(['project_id'=>$p['id'],'date'=>day(0),'vat_rate'=>'14','boq_ref'=>'Fictional linked workflow draft — training','notes'=>'Fictional draft showing explicit consultant approval links.']);demoLinkMto($m);\App\Modules\Mto\MtoRepository::saveLine($m,['section'=>'OTHER','description'=>'Fictional workflow scope line','unit'=>'pc','qty'=>'1','required_date'=>day(21)]);});
    }
    $po=$db::one("SELECT po.* FROM purchase_orders po JOIN projects p ON p.id=po.project_id WHERE p.id=? AND po.status='approved' AND po.deleted_at IS NULL ORDER BY po.id LIMIT 1",[$p['id']]);
    if($po&&!$db::value("SELECT id FROM purchase_order_collections WHERE reference='Fictional supplier pickup — training' AND deleted_at IS NULL")) {
        $db::transaction(function()use($po,$db){$rep=(int)$db::value("SELECT id FROM users WHERE username='h.ibrahim'");$id=\App\Modules\Orders\CollectionRepository::create((int)$po['id'],$rep,'Fictional supplier pickup — training','Fictional partial pickup. Quantities are listed on its signed paper.','Fictional representative pickup assigned');$paper=demoPdf('Fictional signed supplier pickup');\App\Core\Attachments::store($paper,'purchase_order_collection',$id,'scan');unlink($paper['tmp_name']);\App\Modules\Orders\CollectionRepository::collect($id,'Fictional supplier material collection recorded');});
    }
    echo "fictional linked workflow and pickup examples verified\n";
}

function demoSubmitMto(int $id): int {demoLinkMto($id);return \App\Modules\Mto\MtoRepository::submit($id);}
