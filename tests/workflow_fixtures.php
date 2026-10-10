<?php
declare(strict_types=1);

use App\Core\{Auth,DB};

/** Isolated database fixtures for suites testing downstream modules rather than upstream approval mechanics. */
final class WorkflowFixtures
{
    public static function contract(int $project): int
    {
        $id=DB::value("SELECT id FROM contracts WHERE project_id=? AND status='signed' AND deleted_at IS NULL",[$project]);
        if($id) return (int)$id;
        $r=DB::one("SELECT * FROM contracts WHERE status='signed' AND deleted_at IS NULL LIMIT 1")??throw new RuntimeException('Seed demo contract first.');
        foreach(['id','created_at','updated_at','deleted_at','active_project_id','active_quotation_id','active_number','active_project','active_quotation'] as $key) unset($r[$key]);
        $p=DB::one('SELECT * FROM projects WHERE id=?',[$project]);
        $r['project_id']=$project;$r['client_id']=$p['client_id'];$r['sub_client_id']=$p['sub_client_id'];$r['quotation_id']=null;$r['number']='WF-CON-'.bin2hex(random_bytes(6));$r['created_by']=Auth::id();
        return DB::insert('contracts',$r);
    }
    public static function drawing(int $mto): int
    {
        $project=(int)DB::value('SELECT project_id FROM mtos WHERE id=?',[$mto]);self::contract($project);
        $series=DB::insert('submittal_series',['project_id'=>$project,'type'=>'shop_drawing','number'=>'WF-SUB-'.bin2hex(random_bytes(6)),'created_by'=>Auth::id()]);
        $sub=DB::insert('submittals',['series_id'=>$series,'project_id'=>$project,'title'=>'Isolated approved workflow fixture','consultant'=>'Fictional consultant','response_due_at'=>date('Y-m-d',strtotime('+7 days')),'status'=>'approved','created_by'=>Auth::id()]);
        \App\Modules\Mto\MtoPrerequisiteRepository::save($mto,[$sub],'Link isolated approved workflow prerequisites');return $sub;
    }
    public static function handover(int $wo): int
    {
        $project=(int)DB::value('SELECT project_id FROM work_orders WHERE id=?',[$wo]);
        $base=DB::one("SELECT * FROM material_indents WHERE destination='factory' AND status='approved' AND deleted_at IS NULL LIMIT 1")??throw new RuntimeException('Seed demo indent first.');
        $line=DB::one('SELECT * FROM material_indent_items WHERE indent_id=? AND qty>0 LIMIT 1',[$base['id']]);
        $baseId=$base['id'];foreach(['id','created_at','updated_at','deleted_at','approval_id'] as $key)unset($base[$key]);
        $base['work_order_id']=$wo;$base['project_id']=$project;$base['number']='WF-IDF-'.bin2hex(random_bytes(6));$base['created_by']=Auth::id();
        $id=DB::insert('material_indents',$base);
        foreach(['id','created_at','updated_at'] as $key)unset($line[$key]);$line['indent_id']=$id;$line['qty']='0.100';$line['created_by']=Auth::id();$li=DB::insert('material_indent_items',$line);
        $doc=DB::insert('store_documents',['number'=>'WF-ISS-'.bin2hex(random_bytes(6)),'kind'=>'issue','warehouse_id'=>$base['warehouse_id'],'project_id'=>$project,'pr_id'=>$base['pr_id'],'indent_id'=>$id,'date'=>date('Y-m-d'),'currency'=>'EGP','received_by_name'=>'Fictional fixture receiver','notes'=>'Isolated posted material handover fixture','status'=>'posted','posted_at'=>date('Y-m-d H:i:s'),'created_by'=>Auth::id()]);
        DB::insert('store_document_items',['document_id'=>$doc,'material_id'=>$line['material_id'],'unit'=>$line['unit'],'qty'=>$line['qty'],'pr_item_id'=>$line['pr_item_id'],'indent_item_id'=>$li,'created_by'=>Auth::id()]);
        return $id;
    }
    public static function cleanProject(int $project): void
    {
        DB::run('DELETE l FROM mto_submittals l JOIN mtos m ON m.id=l.mto_id WHERE m.project_id=?',[$project]);
        // Only fixtures created by this helper, not a suite's own business scenarios.
        DB::run("DELETE FROM submittals WHERE project_id=? AND title='Isolated approved workflow fixture'",[$project]);
        DB::run("DELETE FROM submittal_series WHERE project_id=? AND number LIKE 'WF-SUB-%'",[$project]);
        DB::run("DELETE FROM contracts WHERE project_id=? AND number LIKE 'WF-CON-%'",[$project]);
    }
}
