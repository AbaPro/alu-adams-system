<?php
declare(strict_types=1);
/**
 * Demo data for local training and the user-guide screenshots (docs/USER-GUIDE.md).
 * Fictional company names and people. Never run on production.
 *
 *   docker compose exec -T --user www-data app php bin/seed-demo.php
 *
 * Safe to re-run: existing core demo data is retained; new project/technical examples are added only if missing.
 * Every demo user's password is printed at the end; they are not asked to change it.
 */
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__.'/demo-workflow.php';
require __DIR__.'/demo-finance-workflows.php';

use App\Core\{Alarms, Approval, Attachments, Auth, DB, Permission, Router, Search};
use App\Modules\Assets\AssetRepository;
use App\Modules\Budgets\BudgetRepository;
use App\Modules\Clients\ClientRepository;
use App\Modules\Commercial\{LeadRepository, QuotationRepository};
use App\Modules\Contacts\ContactRepository;
use App\Modules\Contracts\ContractRepository;
use App\Modules\Lookups\LookupRepository;
use App\Modules\Materials\MaterialRepository;
use App\Modules\Products\ProductRepository;
use App\Modules\Outputs\OutputRepository;
use App\Modules\Stages\StageRepository;
use App\Modules\Technical\{VisitRepository, SubmittalRepository};
use App\Modules\Projects\ProjectRepository;
use App\Modules\Users\UserRepository;
use App\Modules\Vendors\VendorRepository;

if (env('APP_ENV') === 'production') {
    fwrite(STDERR, "Refusing to load demo data in production.\n");
    exit(1);
}
if (DB::value("SELECT id FROM vendors WHERE code = 'V-DEMO-01' AND deleted_at IS NULL")) {
    Router::load();
    seedOutputDemo();
    seedTechnicalDemo();
    seedMtoDemo();
    seedInventoryDemo();
    seedPurchaseRequestDemo();
    seedPurchaseRequestDraftDemo();
    seedSourcingDemo();
    seedPurchaseOrderDemo();
    seedReceivingDemo();
    seedFinanceDemo();
    seedChequeDemo();
    seedTransferDemo();
    seedPaymentDemo();
    seedCustodyDemo();
    seedReceivableDemo();
    seedFinanceReportDemo();
    seedStoreDemo();
    seedProcessingDemo();
    seedWorkOrderDemo();
    seedIndentDemo();
    seedFabricationDemo();
    seedProductionDemo();
    seedDeliveryDemo();
    seedSiteWorkDemo();
    seedEmployeeDemo();
    seedResignationDemo();
    seedDashboardDemo();
    seedWorkflowDemo();
    seedFinanceWorkflowDemo();
    echo "Demo data already loaded; current project and technical examples verified.\n";
    exit(0);
}
Router::load();

const DEMO_PASSWORD = 'Demo#2026pass';

/** Run the following calls as another user (clears the cached user and permissions). */
function actAs(int $userId): void
{
    $_SESSION = ['user_id' => $userId];
    $auth = new ReflectionClass(Auth::class);
    $auth->setStaticPropertyValue('loaded', false);
    $auth->setStaticPropertyValue('user', null);
    Permission::reset();
}

function day(int $offset): string
{
    return date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days'));
}

function lookupId(string $table, string $column, string $value): int
{
    return (int) DB::value("SELECT id FROM $table WHERE $column = ? AND deleted_at IS NULL", [$value]);
}

/** Add only new fictional output/stage examples to an existing demo installation. */
function seedOutputDemo(): void
{
    $project=DB::one("SELECT p.* FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.deleted_at IS NULL AND p.status='active'");
    $product=DB::one("SELECT * FROM products WHERE code='TYPE 103' AND name='Casement window 1200x1500' AND deleted_at IS NULL");
    $zone=$project ? DB::value("SELECT id FROM project_zones WHERE project_id=? AND code='CL10-B02' AND deleted_at IS NULL",[$project['id']]) : null;
    if (!$project || !$product || !$zone) { echo "No matching fictional output example project.\n"; return; }
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1'); actAs($admin);
    DB::transaction(function () use ($project,$product,$zone) {
        foreach ([['TYPE 103',1200,1500,12],['TYPE 103-A',1500,1500,8]] as [$code,$w,$h,$qty]) {
            if (!DB::value('SELECT id FROM project_items WHERE project_id=? AND zone_id=? AND item_code=? AND deleted_at IS NULL',[$project['id'],$zone,$code])) {
                OutputRepository::save(['project_id'=>$project['id'],'zone_id'=>$zone,'product_id'=>$product['id'],'item_code'=>$code,'description'=>'Casement window — ' . $w . ' × ' . $h,'width_mm'=>$w,'height_mm'=>$h,'qty'=>$qty,'finish_id'=>$product['default_finish_id'],'glass_spec'=>$product['default_glass'],'notes'=>'Fictional staff training example. Assemble in factory.']);
            }
        }
        // Convert only unchanged fictional fixed glass/gasket quantities to dimension coefficients.
        foreach ([['GL-DG-24','1.800','1','area_m2'],['GSK-EPDM-1','10.800','2','perimeter_m']] as [$code,$old,$coefficient,$basis]) {
            $b=DB::one("SELECT b.* FROM product_bom b JOIN materials m ON m.id=b.material_id WHERE b.product_id=? AND m.code=? AND b.deleted_at IS NULL AND b.quantity_basis='fixed' AND b.qty_per_unit=?",[$product['id'],$code,$old]);
            if ($b) { ProductRepository::saveBom((int)$product['id'],['material_id'=>$b['material_id'],'qty_per_unit'=>$coefficient,'quantity_basis'=>$basis,'cut_angle'=>$b['cut_angle'],'notes'=>$b['notes']],(int)$b['id'],'Add dimension-based fictional training examples.'); }
        }
        $owner=(int)$project['project_manager_id'];
        foreach ([['production',-7,21],['delivery',22,45]] as [$key,$start,$due]) {
            if (!DB::value('SELECT id FROM project_stages WHERE project_id=? AND stage_key=? AND deleted_at IS NULL',[$project['id'],$key])) {
                $stage=StageRepository::save(['project_id'=>$project['id'],'stage_key'=>$key,'owner_user_id'=>$owner,'planned_start'=>day($start),'due_at'=>day($due),'notes'=>'Fictional training stage.']);
                if ($key==='production') { StageRepository::start($stage); }
            }
        }
    });
    echo "output items, units and stage examples ok\n";
}

/** Add fictional site/consultant examples, retaining any existing staff edits. */
function seedTechnicalDemo(): void
{
    $project=DB::one("SELECT p.* FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.deleted_at IS NULL AND p.status='active'");
    if (!$project) { return; }
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    $pm=(int)DB::value("SELECT id FROM users WHERE username='y.mostafa' AND name='Yasmin Mostafa' AND is_active=1 AND deleted_at IS NULL");
    $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    if (!$pm || !$ops || !isset(\App\Modules\Technical\TechnicalRepository::members((int)$project['id'])[$pm])) { return; }
    actAs($admin);
    DB::transaction(function () use ($project,$admin,$pm,$ops) {
        $zone=DB::value("SELECT id FROM project_zones WHERE project_id=? AND code='CL10-B02' AND deleted_at IS NULL",[$project['id']]);
        $output=DB::value("SELECT id FROM project_items WHERE project_id=? AND zone_id=? AND item_code='TYPE 103' AND deleted_at IS NULL",[$project['id'],$zone]);
        if (!DB::value('SELECT id FROM site_visits WHERE project_id=? AND findings=? AND deleted_at IS NULL',[$project['id'],'Fictional training survey: verify first-floor openings before fabrication.'])) {
            $v=VisitRepository::save(['project_id'=>$project['id'],'zone_id'=>$zone,'date'=>day(-3),'visited_by'=>$pm,'findings'=>'Fictional training survey: verify first-floor openings before fabrication.']);
            VisitRepository::saveMeasurement($v,['project_item_id'=>$output,'location'=>'B02-F01-W01','width_mm'=>'1185','height_mm'=>'1500','qty'=>1,'notes'=>'Opening narrower than the output drawing. Technical office to review.']);
            VisitRepository::saveMeasurement($v,['project_item_id'=>$output,'location'=>'B02-F01-W02','width_mm'=>'1200','height_mm'=>'1500','qty'=>1,'notes'=>'Matches expected drawing dimensions.']);
            $paper=demoPdf('Fictional site survey report'); Attachments::store($paper,'site_visit',$v,'document'); unlink($paper['tmp_name']);
        }
        foreach ([['shop_drawing','Capital Towers — facade shop drawings (training)'],['calc','Capital Towers — anchor calculations (training)']] as [$type,$title]) {
            if (DB::value('SELECT id FROM submittals WHERE project_id=? AND title=? AND deleted_at IS NULL',[$project['id'],$title])) { continue; }
            actAs($admin); $id=SubmittalRepository::save(['project_id'=>$project['id'],'type'=>$type,'title'=>$title,'consultant'=>'Horizon Engineering Review — fictional','response_due_at'=>day(7),'notes'=>'Fictional training example.']);
            $paper=demoPdf('Fictional technical ' . $type . ' package'); Attachments::store($paper,'submittal',$id,$type==='shop_drawing' ? 'drawing' : 'document'); unlink($paper['tmp_name']);
            if ($type==='shop_drawing') {
                actAs($pm); $a=SubmittalRepository::review($id); actAs($ops); Approval::decide($a,'approve','Dimensions and references checked for training.'); Approval::decide($a,'approve','Internal package approved for fictional submission.');
                actAs($pm); SubmittalRepository::send($id,'Fictional consultant portal submission reference DEMO-001.');
                $paper=demoPdf('Fictional consultant response awaiting recording'); Attachments::store($paper,'submittal_response',$id,'document'); unlink($paper['tmp_name']);
            }
        }
        actAs($admin);
    });
    echo "site visits, measurements and consultant submittals examples ok\n";
}

function seedMtoDemo(): void
{
    $p=DB::one("SELECT p.* FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.deleted_at IS NULL AND p.status='active'");
    if(!$p)return;
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    if(!$ops)return;
    actAs($admin);
    if(DB::value('SELECT id FROM mtos WHERE project_id=? AND boq_ref=? AND deleted_at IS NULL',[$p['id'],'Fictional facade takeoff — training']))return;
    DB::transaction(function()use($p,$admin,$ops){
        $zone=DB::value("SELECT id FROM project_zones WHERE project_id=? AND code='CL10-B02' AND deleted_at IS NULL",[$p['id']]);
        $output=DB::value("SELECT id FROM project_items WHERE project_id=? AND zone_id=? AND item_code='TYPE 103' AND deleted_at IS NULL",[$p['id'],$zone]);
        $id=\App\Modules\Mto\MtoRepository::save(['project_id'=>$p['id'],'zone_id'=>$zone,'date'=>day(0),'vat_rate'=>'14','boq_ref'=>'Fictional facade takeoff — training','notes'=>'Fictional training takeoff. Review waste, stock units and supplier pricing before use.']);
        if($output)\App\Modules\Mto\MtoRepository::fromOutput($id,(int)$output,day(21),'Fictional takeoff from the training output BOM');
        \App\Modules\Mto\MtoRepository::saveLine($id,['section'=>'ACC','description'=>'Fictional installation accessory allowance','art_no'=>'TRAIN-ACC','unit'=>'pc','qty'=>'24','unit_price'=>'12.50','required_date'=>day(21),'remarks'=>'Training allowance only; no stock or budget posting.']);
        $paper=demoPdf('Fictional material takeoff supporting sheet');Attachments::store($paper,'mto',$id,'document');unlink($paper['tmp_name']);
        $a=demoSubmitMto($id);actAs($ops);Approval::decide($a,'approve','Training quantities and stock units checked');Approval::decide($a,'approve','Fictional MTO approved for staff demonstration');actAs($admin);
    });
    echo "fictional MTO snapshot and approvals example ok\n";
}

function seedInventoryDemo(): void
{
    $w=DB::one("SELECT w.* FROM warehouses w JOIN users u ON u.id=w.manager_user_id WHERE w.name='Main factory store' AND u.username='n.kamal' AND w.deleted_at IS NULL");
    $mto=DB::one("SELECT r.* FROM mtos r JOIN projects p ON p.id=r.project_id WHERE r.boq_ref='Fictional facade takeoff — training' AND p.name='Capital Towers — Façade Package' AND r.is_current=1 AND r.status='approved' AND r.deleted_at IS NULL");
    $approver=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1 AND deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    if(!$w || !$mto || !$approver)return;
    if(DB::value('SELECT id FROM stock_openings WHERE reference=? AND deleted_at IS NULL',['Fictional warehouse opening — training']))return;
    actAs($admin);
    DB::transaction(function()use($w,$mto,$approver,$admin){
        $rows=DB::all('SELECT * FROM mto_items WHERE mto_id=? AND material_id IS NOT NULL AND deleted_at IS NULL ORDER BY material_id',[$mto['id']]);
        if(!$rows)return;
        foreach($rows as $l)if(DB::value('SELECT id FROM stock_balances WHERE warehouse_id=? AND material_id=?',[$w['id'],$l['material_id']]))return;
        $opening=\App\Modules\Inventory\OpeningRepository::save(['warehouse_id'=>$w['id'],'date'=>day(0),'reference'=>'Fictional warehouse opening — training','notes'=>'Fictional counted stock for staff training only.']);
        foreach($rows as $l)\App\Modules\Inventory\OpeningRepository::saveLine($opening,['material_id'=>$l['material_id'],'qty'=>bcadd($l['qty'],'50',3),'notes'=>'Training opening count; valuation intentionally unknown.']);
        $paper=demoPdf('Fictional warehouse opening count');Attachments::store($paper,'stock_opening',$opening,'document');unlink($paper['tmp_name']);
        $a=\App\Modules\Inventory\OpeningRepository::submit($opening);actAs($approver);Approval::decide($a,'approve','Fictional opening quantities verified for training');actAs($admin);
        $l=$rows[0];\App\Modules\Inventory\ReservationRepository::set((int)$l['id'],(int)$w['id'],$l['qty'],'Fictional allocation for Capital Towers training MTO');
    });
    echo "fictional warehouse opening and reservation example ok\n";
}

function seedPurchaseRequestDemo(): void
{
    $m=DB::one("SELECT r.* FROM mtos r JOIN projects p ON p.id=r.project_id WHERE r.boq_ref='Fictional facade takeoff — training' AND p.name='Capital Towers — Façade Package' AND r.is_current=1 AND r.status='approved' AND r.deleted_at IS NULL");
    $w=DB::one("SELECT w.* FROM warehouses w JOIN users u ON u.id=w.manager_user_id WHERE w.name='Main factory store' AND u.username='n.kamal' AND w.deleted_at IS NULL");
    $approver=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1 AND deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    if(!$m || !$w || !$approver || DB::value('SELECT id FROM purchase_requests WHERE series_id=? AND deleted_at IS NULL',[$m['series_id']]))return;
    actAs($admin);
    $b=BudgetRepository::forProject((int)$m['project_id']);if(!$b || $b['status']!=='approved')return;
    $lines=BudgetRepository::lines((int)$b['id']);
    DB::transaction(function()use($m,$w,$admin,$approver,$lines){
        $id=\App\Modules\Purchasing\PurchaseRequestRepository::create(['mto_id'=>$m['id'],'date'=>day(0),'notes'=>'Fictional purchase request — training. Existing stock covers one line; other materials remain available for later work.']);
        $coverage=[];
        foreach(\App\Modules\Purchasing\PurchaseRequestRepository::rawLines($id) as $l){
            $bl=array_values(array_filter($lines,fn($bl)=>(int)($bl['material_id']??0)===(int)$l['material_id'] && $bl['unit']===$l['unit']))[0]??null;
            $reserved=DB::value('SELECT qty FROM stock_reservations WHERE mto_item_id=? AND warehouse_id=?',[$l['mto_item_id'],$w['id']])??'0';
            if(!$bl && bccomp($reserved,'0',3)>0)throw new RuntimeException('Training reservation needs a matching training budget allocation.');
            $qty=$bl?$l['requested_qty']:'0';
            \App\Modules\Purchasing\PurchaseRequestRepository::updateLine($id,(int)$l['id'],['requested_qty'=>$qty,'budget_line_id'=>$bl['id']??null,'estimated_unit_cost'=>$bl?'100.00':null],'Fictional reviewed quantities and costing for staff training');
            $coverage[$l['id']]=$reserved;
        }
        \App\Modules\Purchasing\PurchaseRequestRepository::checkStock($id,(int)$w['id'],$coverage,'Fictional stock check using existing training MTO reservations');
        $paper=demoPdf('Fictional purchase request supporting sheet');Attachments::store($paper,'purchase_request',$id,'document');unlink($paper['tmp_name']);
        $a=\App\Modules\Purchasing\PurchaseRequestRepository::submit($id);actAs($approver);Approval::decide($a,'approve','Fictional purchasing quantities and budget checked');actAs($admin);
    });
    echo "fictional purchase request and budget commitments example ok\n";
}

function seedPurchaseRequestDraftDemo(): void
{
    $p=DB::one("SELECT p.* FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.deleted_at IS NULL AND p.status='active'");
    $material=DB::one("SELECT m.*,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.code='W50-1001' AND m.deleted_at IS NULL AND m.is_active=1");
    $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    if(!$p || !$material || !$ops || DB::value('SELECT id FROM mtos WHERE boq_ref=? AND deleted_at IS NULL',['Fictional purchasing stock check — training']))return;
    actAs($admin);$budget=BudgetRepository::forProject((int)$p['id']);if(!$budget || $budget['status']!=='approved')return;
    $bl=DB::one('SELECT id FROM budget_lines WHERE budget_id=? AND material_id=? AND unit=? AND deleted_at IS NULL',[$budget['id'],$material['id'],$material['unit']]);if(!$bl)return;
    DB::transaction(function()use($p,$material,$bl,$admin,$ops){
        $m=\App\Modules\Mto\MtoRepository::save(['project_id'=>$p['id'],'date'=>day(0),'vat_rate'=>'14','boq_ref'=>'Fictional purchasing stock check — training','notes'=>'Fictional demand for practising the stock-check form.']);
        \App\Modules\Mto\MtoRepository::saveLine($m,['section'=>'ALU','material_id'=>$material['id'],'budget_line_id'=>$bl['id'],'description'=>'Fictional additional mullion demand for stock-check practice','unit'=>$material['unit'],'qty'=>'10','required_date'=>day(21)]);
        $paper=demoPdf('Fictional stock-check practice takeoff');Attachments::store($paper,'mto',$m,'document');unlink($paper['tmp_name']);
        $a=demoSubmitMto($m);actAs($ops);Approval::decide($a,'approve','Fictional practice quantities checked');Approval::decide($a,'approve','Fictional practice takeoff approved');actAs($admin);
        $id=\App\Modules\Purchasing\PurchaseRequestRepository::create(['mto_id'=>$m,'date'=>day(0),'notes'=>'Fictional stock-check practice request — training']);
        $l=\App\Modules\Purchasing\PurchaseRequestRepository::rawLines($id)[0];\App\Modules\Purchasing\PurchaseRequestRepository::updateLine($id,(int)$l['id'],['requested_qty'=>'10','budget_line_id'=>$bl['id'],'estimated_unit_cost'=>'100'],'Fictional reviewed costing for stock-check practice');
        $paper=demoPdf('Fictional stock-check practice request');Attachments::store($paper,'purchase_request',$id,'document');unlink($paper['tmp_name']);
    });
    echo "fictional editable purchase request example ok\n";
}

/** Add fictional sourcing papers only; never overwrite edited examples. */
function seedSourcingDemo(): void
{
    $pr=DB::one("SELECT r.* FROM purchase_requests r JOIN projects p ON p.id=r.project_id WHERE r.notes LIKE 'Fictional purchase request — training.%' AND r.status='approved' AND r.deleted_at IS NULL AND p.name='Capital Towers — Façade Package'");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    if(!$pr || !$admin || DB::value('SELECT id FROM rfqs WHERE pr_id=? AND deleted_at IS NULL',[$pr['id']]))return;
    actAs($admin);
    DB::transaction(function()use($pr){
        $v1=DB::one("SELECT * FROM vendors WHERE code='V-DEMO-02' AND name='Delta Glass Processing' AND is_approved_supplier=1 AND deleted_at IS NULL");
        $v2=DB::one("SELECT * FROM vendors WHERE code='V-DEMO-03' AND name='Cairo Hardware & Accessories' AND is_approved_supplier=1 AND deleted_at IS NULL");
        if(!$v1 || !$v2)return;
        $v3=DB::one("SELECT * FROM vendors WHERE code='V-RFQ-DEMO' AND name='Fictional Canal Glass Supply' AND deleted_at IS NULL");
        if(!$v3){$vid=VendorRepository::save(['code'=>'V-RFQ-DEMO','name'=>'Fictional Canal Glass Supply','category'=>'Glass','commercial_register_no'=>'FICTIONAL-RFQ-CR','tax_card_no'=>'FICTIONAL-RFQ-TAX','city'=>'Ismailia','payment_terms_days'=>30,'notes'=>'Fictional supplier quotation training only']);VendorRepository::setApproved($vid,true,'Fictional approved glass supplier for sourcing practice');$v3=VendorRepository::find($vid);}
        if(!$v3['is_approved_supplier'])return;
        $rfq=\App\Modules\Sourcing\RfqRepository::create(['pr_id'=>$pr['id'],'date'=>day(0),'response_due_at'=>day(7),'currency'=>'EGP','notes'=>'Fictional glass RFQ — training. Compare full offers, delivery and payment terms before selecting.']);
        $inv=[];foreach([$v1,$v2,$v3] as $v)$inv[]=\App\Modules\Sourcing\RfqRepository::addVendor($rfq,(int)$v['id']);
        $paper=demoPdf('Fictional glass RFQ package');Attachments::store($paper,'rfq',$rfq,'document');unlink($paper['tmp_name']);
        \App\Modules\Sourcing\RfqRepository::issue($rfq,'Fictional RFQ manually delivered to invited training suppliers');
        $lines=\App\Modules\Sourcing\RfqRepository::lines($rfq);
        foreach($inv as $i=>$invite){
            $q=\App\Modules\Sourcing\QuoteRepository::create($rfq,$invite,['number'=>'FICTIONAL-GLASS-'.($i+1),'date'=>day(0),'valid_until'=>day(30),'delivery_days'=>[14,21,10][$i],'payment_terms'=>['30% advance; balance at delivery','Payment 30 days after delivery','50% advance; balance on dispatch'][$i],'discount'=>'0','vat_rate'=>'14','notes'=>$i===2?'Fictional draft supplier offer — training':'Fictional supplier offer — training']);
            foreach($lines as $l)\App\Modules\Sourcing\QuoteRepository::saveLine($q,['rfq_item_id'=>$l['id'],'qty'=>$l['qty'],'unit_price'=>['1450','1520','1490'][$i]],'Fictional unit prices in the requested stock unit');
            $paper=demoPdf('Fictional supplier glass offer '.($i+1));Attachments::store($paper,'supplier_quote',$q,'document');unlink($paper['tmp_name']);
            if($i<2)\App\Modules\Sourcing\QuoteRepository::submit($q);
        }
    });
    echo "fictional RFQ and supplier offer examples ok\n";
}

/** Add separate fictional order sources; keep earlier sourcing/stock-check practice editable. */
function seedPurchaseOrderDemo(): void
{
    $p=DB::one("SELECT p.* FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.status='active' AND p.deleted_at IS NULL");
    $warehouse=DB::one("SELECT * FROM warehouses WHERE name='Main factory store' AND deleted_at IS NULL");
    $v=DB::one("SELECT * FROM vendors WHERE code='V-DEMO-01' AND name='Nile Aluminium Extrusions' AND is_approved_supplier=1 AND deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    $supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1 AND deleted_at IS NULL");
    if(!$p || !$warehouse || !$v || !$admin || !$ops || !$supply)return;
    actAs($admin);$b=BudgetRepository::forProject((int)$p['id']);
    $material=DB::one("SELECT m.*,u.code AS unit FROM materials m JOIN units u ON u.id=m.unit_id WHERE m.code='W50-1001' AND m.name='Mullion 50x150 mm' AND m.deleted_at IS NULL");
    $line=$b && $material?DB::one('SELECT * FROM budget_lines WHERE budget_id=? AND material_id=? AND deleted_at IS NULL',[$b['id'],$material['id']]):null;
    if(!$b || $b['status']!=='approved' || !$line)return;
    foreach(['approved'=>'5','draft'=>'3','receiving'=>'6'] as $kind=>$qty){
        $ref='Fictional purchase order '.$kind.' — training';
        if(DB::value('SELECT id FROM mtos WHERE project_id=? AND boq_ref=?',[$p['id'],$ref]))continue;
        DB::transaction(function()use($p,$warehouse,$v,$admin,$ops,$supply,$material,$line,$kind,$qty,$ref){
            actAs($admin);
            $m=\App\Modules\Mto\MtoRepository::save(['project_id'=>$p['id'],'date'=>day(0),'boq_ref'=>$ref,'vat_rate'=>'14']);
            \App\Modules\Mto\MtoRepository::saveLine($m,['section'=>'ALU','material_id'=>$material['id'],'budget_line_id'=>$line['id'],'description'=>'Fictional mullion supply for purchase order '.$kind.' practice','unit'=>$material['unit'],'qty'=>$qty,'required_date'=>day(21)]);
            $paper=demoPdf('Fictional order source takeoff '.$kind);Attachments::store($paper,'mto',$m,'document');unlink($paper['tmp_name']);
            $a=demoSubmitMto($m);actAs($ops);Approval::decide($a,'approve','Fictional order source checked');Approval::decide($a,'approve','Fictional order source approved');actAs($admin);
            $pr=\App\Modules\Purchasing\PurchaseRequestRepository::create(['mto_id'=>$m,'date'=>day(0),'notes'=>$ref]);
            $l=\App\Modules\Purchasing\PurchaseRequestRepository::rawLines($pr)[0];\App\Modules\Purchasing\PurchaseRequestRepository::updateLine($pr,(int)$l['id'],['requested_qty'=>$qty,'budget_line_id'=>$line['id'],'estimated_unit_cost'=>'100'],'Fictional request estimate for purchase-order practice');
            \App\Modules\Purchasing\PurchaseRequestRepository::checkStock($pr,(int)$warehouse['id'],[$l['id']=>'0'],'Fictional order practice requires new material supply');
            $paper=demoPdf('Fictional order source request '.$kind);Attachments::store($paper,'purchase_request',$pr,'document');unlink($paper['tmp_name']);$a=\App\Modules\Purchasing\PurchaseRequestRepository::submit($pr);actAs($supply);Approval::decide($a,'approve','Fictional order practice request approved');actAs($admin);
            $rfq=\App\Modules\Sourcing\RfqRepository::create(['pr_id'=>$pr,'date'=>day(0),'response_due_at'=>day(7),'currency'=>'EGP','notes'=>$ref]);$invite=\App\Modules\Sourcing\RfqRepository::addVendor($rfq,(int)$v['id']);
            $paper=demoPdf('Fictional order sourcing package '.$kind);Attachments::store($paper,'rfq',$rfq,'document');unlink($paper['tmp_name']);\App\Modules\Sourcing\RfqRepository::issue($rfq,'Fictional order RFQ manually delivered for training');
            $q=\App\Modules\Sourcing\QuoteRepository::create($rfq,$invite,['number'=>'FICTIONAL-PO-'.strtoupper($kind),'date'=>day(0),'valid_until'=>day(30),'delivery_days'=>14,'payment_terms'=>'30 days after delivery','discount'=>'0','vat_rate'=>'14','notes'=>$ref]);
            $f=\App\Modules\Sourcing\RfqRepository::lines($rfq)[0];\App\Modules\Sourcing\QuoteRepository::saveLine($q,['rfq_item_id'=>$f['id'],'qty'=>$qty,'unit_price'=>'1850'],'Fictional supplier pricing in stock units');
            $paper=demoPdf('Fictional supplier order offer '.$kind);Attachments::store($paper,'supplier_quote',$q,'document');unlink($paper['tmp_name']);\App\Modules\Sourcing\QuoteRepository::submit($q);\App\Modules\Sourcing\RfqRepository::select($rfq,$q,'Fictional supplier selected for order training');
            $po=\App\Modules\Orders\PurchaseOrderRepository::create(['rfq_source'=>$rfq,'warehouse_id'=>$warehouse['id'],'date'=>day(0),'expected_delivery_at'=>day(14),'notes'=>$ref]);
            $paper=demoPdf('Fictional purchase order paper '.$kind);Attachments::store($paper,'purchase_order',$po,'document');unlink($paper['tmp_name']);
            if($kind!=='draft'){$a=\App\Modules\Orders\PurchaseOrderRepository::submit($po);actAs($supply);Approval::decide($a,'approve','Fictional purchase order checked for warehouse and finance');actAs($admin);}
        });
        echo "fictional purchase order $kind example ok\n";
    }
}

function seedReceivingDemo(): void
{
    $o=DB::one("SELECT o.* FROM purchase_orders o JOIN projects p ON p.id=o.project_id WHERE o.notes='Fictional purchase order receiving — training' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND o.status IN('approved','partially_received') AND o.deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    $keeper=(int)DB::value("SELECT id FROM users WHERE username='n.kamal' AND name='Nour Kamal' AND is_active=1 AND deleted_at IS NULL");
    $supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1 AND deleted_at IS NULL");
    if(!$o || !$admin || !$keeper || !$supply || DB::value("SELECT id FROM goods_receipts WHERE po_id=? AND notes='Fictional partial goods receipt — training'",[$o['id']]))return;
    DB::transaction(function()use($o,$admin,$keeper,$supply){
        actAs($keeper);
        $r=\App\Modules\Receiving\ReceiptRepository::save(['po_id'=>$o['id'],'received_at'=>day(0),'vendor_delivery_note_no'=>'FICTIONAL-DELIVERY-001','notes'=>'Fictional partial goods receipt — training']);
        $l=\App\Modules\Receiving\ReceiptRepository::lines($r)[0];
        \App\Modules\Receiving\ReceiptRepository::saveLine($r,(int)$l['id'],['qty_received'=>'2','qty_rejected'=>'1','reject_reason'=>'Fictional damaged bar rejected during training inspection'],'Fictional supplier delivery quantity inspection');
        $paper=demoPdf('Fictional supplier delivery note');Attachments::store($paper,'goods_receipt',$r,'document');unlink($paper['tmp_name']);
        \App\Modules\Receiving\ReceiptRepository::post($r);
        $draft=\App\Modules\Receiving\ReceiptRepository::save(['po_id'=>$o['id'],'received_at'=>day(0),'vendor_delivery_note_no'=>'FICTIONAL-DELIVERY-002','notes'=>'Fictional receipt draft — training']);
        $dl=\App\Modules\Receiving\ReceiptRepository::lines($draft)[0];
        \App\Modules\Receiving\ReceiptRepository::saveLine($draft,(int)$dl['id'],['qty_received'=>'1','qty_rejected'=>'0'],'Fictional draft delivery quantities for practice');
        $b=DB::one('SELECT * FROM stock_balances WHERE material_id=? AND warehouse_id=?',[$l['material_id'],$o['warehouse_id']]);
        $count=\App\Modules\Receiving\AdjustmentRepository::save(['warehouse_id'=>$o['warehouse_id'],'material_id'=>$l['material_id'],'date'=>day(0),'counted_qty'=>bcadd($b['on_hand'],'1',3),'reason'=>'Fictional approved stock correction — training']);
        $paper=demoPdf('Fictional stock count evidence');Attachments::store($paper,'stock_adjustment',$count,'document');unlink($paper['tmp_name']);
        $a=\App\Modules\Receiving\AdjustmentRepository::submit($count);actAs($supply);Approval::decide($a,'approve','Fictional second-person stock count verification');actAs($keeper);
        \App\Modules\Receiving\AdjustmentRepository::save(['warehouse_id'=>$o['warehouse_id'],'material_id'=>$l['material_id'],'date'=>day(0),'counted_qty'=>bcadd($b['on_hand'],'2',3),'reason'=>'Fictional draft stock correction — training']);
        actAs($admin);
    });
    echo "fictional receipts and stock corrections examples ok\n";
}

/** A tiny valid PDF so contracts can be signed (signing requires an uploaded contract document). */
function demoPdf(string $title): array
{
    $path = tempnam(sys_get_temp_dir(), 'demo') . '.pdf';
    $text = str_replace(['(', ')'], '', $title);
    $stream = "BT /F1 18 Tf 72 720 Td ($text) Tj ET";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n$stream\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $i => $body) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n$body\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $o) { $pdf .= sprintf("%010d 00000 n \n", $o); }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    file_put_contents($path, $pdf);
    return ['name' => preg_replace('/[^A-Za-z0-9]+/', '-', $title) . '.pdf', 'type' => 'application/pdf', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
}

$admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.is_active = 1 AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1');
if (!$admin) {
    fwrite(STDERR, "Run bin/install.php first (no full-access user found).\n");
    exit(1);
}
actAs($admin);

// Everything below runs in one transaction: a failed run leaves no partial demo data.
$people = [];
DB::transaction(function () use ($admin, &$people) {
    // --- Users --------------------------------------------------------------------------------------
    $people = [
        's.nabil'   => ['Sara Nabil', 'commercial_director', 'Commercial', 'Commercial Director'],
        'k.fawzy'   => ['Karim Fawzy', 'sales', 'Commercial', 'Sales Engineer'],
        'o.hassan'  => ['Omar Hassan', 'estimation', 'Technical Office', 'Estimation Engineer'],
        'y.mostafa' => ['Yasmin Mostafa', 'project_manager', 'Projects', 'Project Manager'],
        'm.adel'    => ['Mina Adel', 'operation_manager', 'Operations', 'Operation Manager'],
        'r.samir'   => ['Rania Samir', 'finance_manager', 'Finance', 'Finance Manager'],
        'h.ibrahim' => ['Hesham Ibrahim', 'supply_chain_manager', 'Supply Chain', 'Supply Chain Manager'],
        'n.kamal'   => ['Nour Kamal', 'storekeeper', 'Warehouse', 'Storekeeper'],
    ];
    $u = [];
    foreach ($people as $username => [$name, $role, $department, $title]) {
        $existing = DB::value('SELECT id FROM users WHERE username = ? AND deleted_at IS NULL', [$username]);
        $u[$username] = $existing ? (int) $existing : DB::insert('users', [
            'name' => $name, 'username' => $username, 'email' => $username . '@aluadams.local',
            'phone' => '010' . random_int(10000000, 99999999), 'job_title' => $title,
            'role_id' => lookupId('roles', 'slug', $role), 'department_id' => lookupId('departments', 'name', $department),
            'password_hash' => password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT), 'must_change_password' => 0,
            'is_active' => 1, 'created_by' => $admin,
        ]);
        UserRepository::reindex($u[$username]);
    }
    echo "users ok\n";

    // --- Vendors and lookups -------------------------------------------------------------------------
    $vendor = [];
    foreach ([
        ['V-DEMO-01', 'Nile Aluminium Extrusions', 'Aluminium', 'Cairo', 45, true],
        ['V-DEMO-02', 'Delta Glass Processing', 'Glass', '10th of Ramadan', 30, true],
        ['V-DEMO-03', 'Cairo Hardware & Accessories', 'Accessories', 'Cairo', 30, true],
        ['V-DEMO-04', 'Suez Steel Works', 'Steel', 'Suez', 60, false],
        ['V-DEMO-05', 'Sinai Transport Services', 'Services', 'Giza', 15, false],
    ] as $i => [$code, $name, $category, $city, $terms, $approved]) {
        $vendor[$code] = VendorRepository::save([
            'code' => $code, 'name' => $name, 'category' => $category, 'city' => $city,
            'commercial_register_no' => (string) (204500 + $i * 731), 'tax_card_no' => '5' . (31000000 + $i * 98765),
            'phone' => '022' . (4100000 + $i * 1111), 'email' => 'sales@' . strtolower(strtok($name, ' ')) . '-demo.example',
            'payment_terms_days' => $terms, 'rating' => 5 - ($i % 3), 'address' => 'Industrial Zone ' . ($i + 1) . ', ' . $city,
        ]);
        if ($approved) {
            VendorRepository::setApproved($vendor[$code], true, 'Qualified after sample order and factory visit.');
        }
    }

    foreach ([['RAL9016', 'Traffic white', 'powder'], ['RAL7016', 'Anthracite grey', 'powder'], ['RAL9005', 'Jet black matt', 'powder'], ['F1', 'Natural anodized silver', 'anodize'], ['MILL', 'Mill finish', 'mill']] as [$code, $name, $type]) {
        LookupRepository::save('finishes', ['code' => $code, 'name' => $name, 'type' => $type]);
    }
    $system = [];
    foreach ([['RAUSCH W50 curtain wall', 'V-DEMO-01'], ['RAUSCH S60 window', 'V-DEMO-01'], ['RAUSCH D70 door', 'V-DEMO-01'], ['Sliding M9660', 'V-DEMO-01']] as [$name, $v]) {
        $system[$name] = LookupRepository::save('systems', ['name' => $name, 'vendor_id' => $vendor[$v], 'notes' => 'Demo system']);
    }
    LookupRepository::save('warehouses', ['name' => 'Main factory store', 'location' => '6th of October, Industrial Zone 3', 'manager_user_id' => $u['n.kamal'], 'is_factory_store' => 1]);
    LookupRepository::save('warehouses', ['name' => 'New Capital site store', 'location' => 'New Administrative Capital, R7', 'manager_user_id' => $u['m.adel'], 'is_factory_store' => 0]);
    echo "vendors and lookups ok\n";

    // --- Clients and contacts ------------------------------------------------------------------------
    $client = [];
    $client['horizon'] = ClientRepository::save(['name' => 'Horizon Developments', 'type' => 'developer', 'phone' => '0223456789', 'email' => 'projects@horizon-demo.example', 'commercial_register_no' => '118822', 'address' => '90th Street, New Cairo']);
    $client['horizon-capital'] = ClientRepository::save(['name' => 'Horizon — Capital Towers', 'type' => 'developer', 'parent_client_id' => $client['horizon'], 'address' => 'New Administrative Capital, R7']);
    $client['horizon-bay'] = ClientRepository::save(['name' => 'Horizon — North Coast Bay', 'type' => 'developer', 'parent_client_id' => $client['horizon'], 'address' => 'Sidi Abdel Rahman, North Coast']);
    $client['nour'] = ClientRepository::save(['name' => 'Al Nour Contracting', 'type' => 'contractor', 'phone' => '0233344556', 'email' => 'info@alnour-demo.example', 'address' => 'Dokki, Giza']);
    $client['delta'] = ClientRepository::save(['name' => 'Delta Governorate Projects Unit', 'type' => 'government', 'address' => 'Tanta, Gharbia']);
    $client['fouad'] = ClientRepository::save(['name' => 'Eng. Tarek Fouad', 'type' => 'individual', 'phone' => '01001234567', 'address' => 'Villa 14, Sheikh Zayed']);

    foreach ([
        ['client', $client['horizon'], 'Ahmed Saber', 'Projects Director', '01011112222', true],
        ['client', $client['horizon-capital'], 'Laila Farouk', 'Site Manager', '01022223333', true],
        ['client', $client['nour'], 'Mostafa Ragab', 'Procurement Manager', '01033334444', true],
        ['vendor', $vendor['V-DEMO-01'], 'Hossam Wahba', 'Sales Manager', '01144445555', true],
        ['vendor', $vendor['V-DEMO-02'], 'Dina Lotfy', 'Key Account', '01155556666', true],
        ['vendor', $vendor['V-DEMO-03'], 'Samy Girgis', 'Owner', '01266667777', true],
    ] as [$type, $owner, $name, $position, $mobile, $primary]) {
        ContactRepository::save(['owner_type' => $type, 'owner_id' => $owner, 'name' => $name, 'position' => $position, 'mobile' => $mobile, 'whatsapp' => $mobile, 'email' => strtolower(str_replace(' ', '.', $name)) . '@demo.example', 'is_primary' => $primary ? 1 : 0]);
    }
    ContactRepository::save(['owner_type' => 'other', 'organization' => 'Façade Consult (consultant)', 'name' => 'Dr. Hany Zaki', 'position' => 'Façade consultant', 'mobile' => '01277778888']);
    echo "clients and contacts ok\n";

    // --- Materials, products, assets -----------------------------------------------------------------
    $cat = fn (string $n) => lookupId('material_categories', 'name', $n);
    $unit = fn (string $c) => lookupId('units', 'code', $c);
    $finish = fn (string $c) => lookupId('finishes', 'code', $c);
    $material = [];
    foreach ([
        ['W50-1001', 'Mullion 50x150 mm', 'Aluminium profile', 'BAR', 'V-DEMO-01', 'RAUSCH W50 curtain wall', 'RAL9016', ['length' => 6.5, 'weight_per_m' => 3.42, 'min_stock' => 40, 'reorder_qty' => 120, 'last_price' => 1850, 'price_unit' => 'per_unit']],
        ['W50-1002', 'Transom 50x90 mm', 'Aluminium profile', 'BAR', 'V-DEMO-01', 'RAUSCH W50 curtain wall', 'RAL9016', ['length' => 6.5, 'weight_per_m' => 2.18, 'min_stock' => 40, 'reorder_qty' => 100, 'last_price' => 1260, 'price_unit' => 'per_unit']],
        ['S60-2010', 'Window frame 60 mm', 'Aluminium profile', 'BAR', 'V-DEMO-01', 'RAUSCH S60 window', 'RAL7016', ['length' => 6, 'weight_per_m' => 1.35, 'min_stock' => 60, 'reorder_qty' => 150, 'last_price' => 780, 'price_unit' => 'per_unit']],
        ['S60-2020', 'Window sash 60 mm', 'Aluminium profile', 'BAR', 'V-DEMO-01', 'RAUSCH S60 window', 'RAL7016', ['length' => 6, 'weight_per_m' => 1.21, 'min_stock' => 60, 'reorder_qty' => 150, 'last_price' => 705, 'price_unit' => 'per_unit']],
        ['GL-DG-24', 'Double glazed unit 6+12+6 mm', 'Glass', 'M2', 'V-DEMO-02', null, null, ['glass_type' => 'double', 'thickness' => 24, 'min_stock' => 0, 'reorder_qty' => 0, 'last_price' => 1450, 'price_unit' => 'per_unit']],
        ['GL-LM-10', 'Laminated clear 5+5 mm', 'Glass', 'M2', 'V-DEMO-02', null, null, ['glass_type' => 'laminated', 'thickness' => 10.76, 'min_stock' => 0, 'reorder_qty' => 0, 'last_price' => 980, 'price_unit' => 'per_unit']],
        ['ACC-HNG-01', 'Window hinge set', 'Accessory', 'SET', 'V-DEMO-03', 'RAUSCH S60 window', null, ['min_stock' => 100, 'reorder_qty' => 300, 'last_price' => 145, 'price_unit' => 'per_unit']],
        ['ACC-HDL-02', 'Window handle, anthracite', 'Accessory', 'PCS', 'V-DEMO-03', null, 'RAL7016', ['min_stock' => 100, 'reorder_qty' => 300, 'last_price' => 95, 'price_unit' => 'per_unit']],
        ['GSK-EPDM-1', 'EPDM glazing gasket', 'Gasket', 'L/M', 'V-DEMO-03', null, null, ['min_stock' => 500, 'reorder_qty' => 1500, 'last_price' => 12.5, 'price_unit' => 'per_m']],
        ['STL-BRK-80', 'Steel anchor bracket 80 mm', 'Iron/steel', 'PCS', 'V-DEMO-04', 'RAUSCH W50 curtain wall', null, ['min_stock' => 200, 'reorder_qty' => 600, 'last_price' => 68, 'price_unit' => 'per_unit']],
    ] as [$code, $name, $category, $unitCode, $v, $sys, $fin, $extra]) {
        $material[$code] = MaterialRepository::save($extra + [
            'code' => $code, 'name' => $name, 'category_id' => $cat($category), 'unit_id' => $unit($unitCode),
            'default_vendor_id' => $vendor[$v], 'vendor_item_code' => 'NA-' . $code, 'system_id' => $sys ? $system[$sys] : null,
            'finish_id' => $fin ? $finish($fin) : null, 'vat_rate' => 14, 'is_active' => 1,
        ]);
    }
    MaterialRepository::saveSupplier($material['GL-DG-24'], ['vendor_id' => $vendor['V-DEMO-03'], 'vendor_item_code' => 'CHA-DG24', 'last_price' => 1520, 'price_unit' => 'per_unit', 'last_price_date' => day(-20), 'lead_time_days' => 21]);

    $product = [];
    foreach ([
        ['TYPE 103', 'Casement window 1200x1500', 'window', 'RAUSCH S60 window', 'RAL7016', 'Double glazed 6+12+6'],
        ['TYPE 104', 'Fixed window 900x1500', 'window', 'RAUSCH S60 window', 'RAL7016', 'Double glazed 6+12+6'],
        ['TYPE 201', 'Entrance door 1000x2400', 'door', 'RAUSCH D70 door', 'RAL9005', 'Laminated clear 5+5'],
        ['CW-01', 'Curtain wall unit 1500x3300', 'curtain_wall', 'RAUSCH W50 curtain wall', 'RAL9016', 'Double glazed 6+12+6'],
    ] as [$code, $name, $category, $sys, $fin, $glass]) {
        $product[$code] = ProductRepository::save(['code' => $code, 'name' => $name, 'category' => $category, 'system_id' => $system[$sys], 'default_finish_id' => $finish($fin), 'default_glass' => $glass, 'description' => $name . ', ' . $sys . '.']);
    }
    foreach ([['S60-2010', 1.1, '45°'], ['S60-2020', 1.0, '45°'], ['GL-DG-24', 1.8, null], ['ACC-HNG-01', 1, null], ['ACC-HDL-02', 1, null], ['GSK-EPDM-1', 10.8, null]] as [$m, $qty, $angle]) {
        ProductRepository::saveBom($product['TYPE 103'], ['material_id' => $material[$m], 'qty_per_unit' => $qty, 'cut_angle' => $angle]);
    }

    $assetCat = fn (string $n) => lookupId('asset_categories', 'name', $n);
    foreach ([
        ['Double-head cutting saw', 'Machine', 'Elumatec', 'DG 244', 'Factory — cutting line', 'n.kamal', -900, 485000, -170, 12],
        ['Corner crimping machine', 'Machine', 'Emmegi', 'Pressa 4', 'Factory — assembly line', 'n.kamal', -600, 320000, 120, 5],
        ['Isuzu half-truck', 'Vehicle', 'Isuzu', 'NPR', 'Factory yard', 'm.adel', -400, 1150000, 330, 20],
        ['Laptop — technical office', 'IT', 'Dell', 'Precision 3581', 'Head office, 2nd floor', 'o.hassan', -200, 78000, 160, 90],
    ] as [$name, $category, $brand, $model, $location, $custodian, $bought, $value, $warranty, $maint]) {
        AssetRepository::save(['name' => $name, 'category_id' => $assetCat($category), 'brand' => $brand, 'model' => $model, 'serial_no' => strtoupper(substr(md5($name), 0, 10)), 'location' => $location, 'custodian_user_id' => $u[$custodian], 'purchase_date' => day($bought), 'purchase_value' => $value, 'vendor_id' => null, 'warranty_until' => day($warranty), 'next_maintenance_at' => day($maint), 'status' => 'active']);
    }
    echo "materials, products and assets ok\n";

    // --- Projects ------------------------------------------------------------------------------------
    $project = [];
    $project['46'] = ProjectRepository::save(['code' => '46', 'name' => 'Capital Towers — Façade Package', 'client_id' => $client['horizon'], 'sub_client_id' => $client['horizon-capital'], 'project_manager_id' => $u['y.mostafa'], 'operation_manager_id' => $u['m.adel'], 'site_address' => 'Plot 12, R7, New Administrative Capital', 'location_map_url' => 'https://maps.google.com/?q=New+Administrative+Capital', 'start_date' => day(-120), 'planned_end_date' => day(240), 'stage' => 'production', 'status' => 'active', 'notes' => 'Two buildings, curtain wall and windows.']);
    $project['52'] = ProjectRepository::save(['code' => '52', 'name' => 'Al Nour Clinic — Windows', 'client_id' => $client['nour'], 'project_manager_id' => $u['y.mostafa'], 'operation_manager_id' => $u['m.adel'], 'site_address' => 'Dokki, Giza', 'start_date' => day(-30), 'planned_end_date' => day(110), 'stage' => 'shop_drawings', 'status' => 'active']);
    $project['57'] = ProjectRepository::save(['code' => '57', 'name' => 'Villa 14 Sheikh Zayed', 'client_id' => $client['fouad'], 'project_manager_id' => $u['m.adel'], 'site_address' => 'Villa 14, Sheikh Zayed', 'start_date' => day(-200), 'planned_end_date' => day(12), 'stage' => 'installation', 'status' => 'active']);
    $b1 = ProjectRepository::saveChild($project['46'], 'zones', ['code' => 'CL10-B01', 'name' => 'Cluster 10 — Building 01']);
    $b2 = ProjectRepository::saveChild($project['46'], 'zones', ['code' => 'CL10-B02', 'name' => 'Cluster 10 — Building 02']);
    foreach (['GF' => 'Ground floor', 'F01' => 'First floor', 'F02' => 'Second floor'] as $code => $name) {
        ProjectRepository::saveChild($project['46'], 'zones', ['code' => 'CL10-B02-' . $code, 'name' => $name, 'parent_id' => $b2]);
    }
    ProjectRepository::saveChild($project['46'], 'members', ['user_id' => $u['o.hassan'], 'role_in_project' => 'Technical office / MTO']);
    ProjectRepository::saveChild($project['46'], 'members', ['user_id' => $u['h.ibrahim'], 'role_in_project' => 'Procurement']);
    ProjectRepository::saveChild($project['52'], 'members', ['user_id' => $u['o.hassan'], 'role_in_project' => 'Shop drawings']);
    echo "projects ok\n";

    // --- Commercial: leads and quotations ------------------------------------------------------------
    $commercialApprover = $u['s.nabil'];
    $quote = function (int $lead, array $items, int $validDays = 30) {
        $q = QuotationRepository::create($lead, ['date' => day(-3), 'valid_until' => day($validDays), 'discount' => '0', 'vat_rate' => '14', 'notes' => "Prices valid for {$validDays} days. Delivery 10 weeks from advance payment."]);
        foreach ($items as [$product, $description, $unit, $qty, $price, $w, $h]) {
            // Pieces are priced per piece; sized m² lines are priced per area (qty = pieces); unsized lines stay manual.
            $basis = $unit === 'piece' ? 'piece' : ($unit === 'm2' && $w && $h ? 'area' : 'manual');
            QuotationRepository::saveItem($q, ['product_id' => $product, 'description' => $description, 'pricing_basis' => $basis, 'unit' => $basis === 'area' ? 'm²' : $unit,
                'pieces' => $basis === 'manual' ? null : $qty, 'qty' => $basis === 'manual' ? $qty : null, 'unit_price' => $price, 'width_mm' => $w, 'height_mm' => $h]);
        }
        return $q;
    };
    $approve = function (int $approvalId, int $approver, ?string $note = null) use ($admin) {
        actAs($approver);
        Approval::decide($approvalId, 'approve', $note);
        actAs($admin);
    };

    // 1) Won lead → accepted quotation → signed contract (project 46)
    $lead46 = LeadRepository::save(['name' => 'Capital Towers — Façade Package', 'client_id' => $client['horizon-capital'], 'sales_user_id' => $u['k.fawzy'], 'estimator_user_id' => $u['o.hassan'], 'location' => 'New Administrative Capital', 'scope' => 'Supply and install curtain wall and windows for buildings B01 and B02.', 'source' => 'Existing client', 'expected_value' => '18500000', 'due_at' => day(-100)]);
    $q46 = $quote($lead46, [
        [$product['CW-01'], 'Curtain wall, RAL 9016, double glazed', 'm2', '2400', '5200', null, null],
        [$product['TYPE 103'], 'Casement window TYPE 103', 'piece', '320', '9800', '1200', '1500'],
        [$product['TYPE 201'], 'Entrance door TYPE 201', 'piece', '12', '38500', '1000', '2400'],
    ]);
    $approve(QuotationRepository::submit($q46), $commercialApprover, 'Margins checked against the estimate.');
    QuotationRepository::send($q46);
    QuotationRepository::customerDecision($q46, 'accepted', 'Client signed the offer acceptance letter.');

    // 2) Quotation waiting for commercial approval (shows in the Approvals inbox)
    $lead52 = LeadRepository::save(['name' => 'Al Nour Clinic — Windows', 'client_id' => $client['nour'], 'sales_user_id' => $u['k.fawzy'], 'estimator_user_id' => $u['o.hassan'], 'location' => 'Dokki, Giza', 'scope' => 'Aluminium windows for a 4-floor clinic.', 'source' => 'Tender', 'expected_value' => '2100000', 'due_at' => day(-10)]);
    $q52 = $quote($lead52, [[$product['TYPE 103'], 'Casement window TYPE 103', 'piece', '140', '9600', '1200', '1500'], [$product['TYPE 104'], 'Fixed window TYPE 104', 'piece', '60', '6400', '900', '1500'], [null, 'Fixed glazing screen, lobby (fictional)', 'm2', '8', '3100', '2350', '2800']]);
    QuotationRepository::submit($q52);

    // 3) Sent quotation waiting for the client, expiring soon
    $leadBay = LeadRepository::save(['name' => 'North Coast Bay — Chalets', 'client_id' => $client['horizon-bay'], 'sales_user_id' => $u['k.fawzy'], 'estimator_user_id' => $u['o.hassan'], 'location' => 'North Coast', 'scope' => 'Sliding doors and windows for 40 chalets.', 'source' => 'Existing client', 'expected_value' => '6400000', 'due_at' => day(-5)]);
    $qBay = $quote($leadBay, [[null, 'Sliding door M9660, 2400x2400', 'piece', '80', '42000', '2400', '2400']], 6);
    $approve(QuotationRepository::submit($qBay), $commercialApprover);
    QuotationRepository::send($qBay);

    // 4) New enquiry still in estimation, due in 4 days
    LeadRepository::save(['name' => 'Delta Admin Building — Cladding', 'client_id' => $client['delta'], 'sales_user_id' => $u['k.fawzy'], 'estimator_user_id' => $u['o.hassan'], 'location' => 'Tanta', 'scope' => 'ACP cladding and curtain wall, about 1,800 m2.', 'source' => 'Tender', 'expected_value' => '9000000', 'due_at' => day(4)]);
    // 5) Prospect without a client record yet
    LeadRepository::save(['name' => 'Maadi Office Fit-out', 'client_snapshot' => 'Green Valley Offices (prospect)', 'sales_user_id' => $u['k.fawzy'], 'location' => 'Maadi, Cairo', 'scope' => 'Glass partitions and doors.', 'source' => 'Website', 'expected_value' => '750000']);
    // 6) Lost lead
    $lost = LeadRepository::save(['name' => 'Zayed Mall Skylight', 'client_snapshot' => 'Zayed Mall (prospect)', 'sales_user_id' => $u['k.fawzy'], 'location' => 'Sheikh Zayed', 'source' => 'Referral', 'expected_value' => '1200000']);
    LeadRepository::closeLost($lost, 'Client chose a cheaper steel skylight from another supplier.');
    echo "leads and quotations ok\n";

    // --- Contracts ------------------------------------------------------------------------------------
    $contract46 = ContractRepository::save(['project_id' => $project['46'], 'quotation_id' => $q46, 'value' => (string) DB::value('SELECT total FROM quotations WHERE id = ?', [$q46]), 'vat_rate' => '14', 'advance_payment_pct' => '20', 'retention_pct' => '5', 'start_date' => day(-110), 'end_date' => day(240), 'scope' => 'Supply, fabrication and installation of curtain wall, windows and entrance doors for Cluster 10 buildings B01 and B02, as per the accepted quotation.']);
    Attachments::store(demoPdf('Signed contract 46'), 'contract', $contract46, 'contract', 'Signed contract, scanned copy');
    ContractRepository::sign($contract46, ['signed_date' => day(-110)]);
    $ext = ContractRepository::saveExtension($contract46, ['type' => 'time', 'new_end_date' => day(300), 'reason' => 'Client delayed the structural handover of building B02 by eight weeks.']);
    ContractRepository::submitExtension($ext);

    ContractRepository::save(['project_id' => $project['57'], 'value' => '1650000', 'vat_rate' => '14', 'advance_payment_pct' => '30', 'retention_pct' => '5', 'start_date' => day(-200), 'end_date' => day(20), 'scope' => 'Windows, doors and pergola for a private villa.']);
    echo "contracts ok\n";

    // --- Budgets --------------------------------------------------------------------------------------
    $budget46 = BudgetRepository::create(['project_id' => $project['46'], 'notes' => 'Costing basis: estimate rev. 2.']);
    foreach ([
        ['aluminium', $material['W50-1001'], 'Curtain wall mullions', '700', 'BAR', '15561', '1295000', 80],
        ['aluminium', $material['S60-2010'], 'Window frames', '420', 'BAR', '3402', '327600', 80],
        ['glass', $material['GL-DG-24'], 'Double glazed units', '3100', 'M2', null, '4495000', 85],
        ['accessories', null, 'Hinges, handles and gaskets', '1', 'lot', null, '410000', 90],
        ['installation', null, 'Site installation crews', '1', 'lot', null, '1650000', 80],
        ['transport', null, 'Deliveries to site', '45', 'trip', null, '202500', 80],
    ] as [$category, $mat, $description, $qty, $unitName, $weight, $amount, $warn]) {
        BudgetRepository::saveLine($budget46, ['category' => $category, 'material_id' => $mat, 'description' => $description, 'qty' => $qty, 'unit' => $unitName, 'weight_kg' => $weight, 'amount' => $amount, 'warn_pct' => $warn]);
    }
    $approve(BudgetRepository::submit($budget46), $u['r.samir'], 'Within the contract margin.');

    $budget52 = BudgetRepository::create(['project_id' => $project['52']]);
    foreach ([['aluminium', $material['S60-2010'], 'Window frames and sashes', '260', 'BAR', '2106', '196000', 80], ['glass', $material['GL-DG-24'], 'Double glazed units', '380', 'M2', null, '551000', 85], ['installation', null, 'Installation', '1', 'lot', null, '180000', 80]] as [$category, $mat, $description, $qty, $unitName, $weight, $amount, $warn]) {
        BudgetRepository::saveLine($budget52, ['category' => $category, 'material_id' => $mat, 'description' => $description, 'qty' => $qty, 'unit' => $unitName, 'weight_kg' => $weight, 'amount' => $amount, 'warn_pct' => $warn]);
    }
    BudgetRepository::submit($budget52);
    echo "budgets ok\n";
});

seedOutputDemo();
seedTechnicalDemo();
seedMtoDemo();
seedInventoryDemo();
seedPurchaseRequestDemo();
seedPurchaseRequestDraftDemo();
seedSourcingDemo();
seedPurchaseOrderDemo();
seedReceivingDemo();
seedFinanceDemo();
seedChequeDemo();
seedTransferDemo();
seedPaymentDemo();
seedCustodyDemo();
seedReceivableDemo();
seedFinanceReportDemo();
seedStoreDemo();
seedProcessingDemo();
    seedWorkOrderDemo();
    seedIndentDemo();
    seedFabricationDemo();
    seedProductionDemo();
    seedDeliveryDemo();
    seedSiteWorkDemo();
    seedEmployeeDemo();
    seedResignationDemo();
    seedDashboardDemo();
    seedWorkflowDemo();
    seedFinanceWorkflowDemo();

// --- Alarms, notifications and search ------------------------------------------------------------
Alarms::scan();
Search::rebuild();
echo "alarms and search ok\n\n";

echo "Demo data loaded. Demo users (password " . DEMO_PASSWORD . "):\n";
foreach ($people as $username => [$name, $role]) {
    printf("  %-10s %-16s %s\n", $username, $name, $role);
}

function seedFinanceDemo(): void
{
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    if(!$admin || !$finance || DB::value("SELECT id FROM finance_accounts WHERE code='SAFE-DEMO-01'"))return;
    DB::transaction(function()use($admin,$finance){
        actAs($admin);
        $bank=\App\Modules\Finance\BankRepository::save(['name'=>'Horizon Training Bank','branch'=>'Fictional Cairo branch','swift'=>'DEMOEGXX','is_active'=>1]);
        $base=['kind'=>'safe','code'=>'SAFE-DEMO-01','name'=>'Office training safe','bank_id'=>'','account_no'=>'','iban'=>'','location'=>'Fictional training office','custodian_user_id'=>$finance,'currency'=>'EGP','min_balance'=>'5000','is_active'=>1,'notes'=>'Fictional finance account — training'];
        $safe=\App\Modules\Finance\AccountRepository::save($base);
        $bankAccount=\App\Modules\Finance\AccountRepository::save(array_replace($base,['kind'=>'bank','code'=>'BANK-DEMO-01','name'=>'Operating training account','bank_id'=>$bank,'account_no'=>'FICTIONAL-001','iban'=>'','location'=>'','min_balance'=>'10000']));
        foreach([$safe=>'25000',$bankAccount=>'100000'] as $id=>$amount){
            $adj=\App\Modules\Finance\AdjustmentRepository::save(['account_id'=>$id,'kind'=>'opening','date'=>day(0),'direction'=>'credit','amount'=>$amount,'reason'=>'Fictional opening balance verified from signed training papers']);
            $paper=demoPdf('Fictional finance opening evidence');Attachments::store($paper,'account_adjustment',$adj,'document');unlink($paper['tmp_name']);
            $a=\App\Modules\Finance\AdjustmentRepository::submit($adj);actAs($finance);Approval::decide($a,'approve','Fictional second-person finance verification');actAs($admin);
        }
        $adj=\App\Modules\Finance\AdjustmentRepository::save(['account_id'=>$safe,'kind'=>'adjustment','date'=>day(0),'direction'=>'debit','amount'=>'1500','reason'=>'Fictional approved balance adjustment — training']);
        $paper=demoPdf('Fictional cash adjustment evidence');Attachments::store($paper,'account_adjustment',$adj,'document');unlink($paper['tmp_name']);
        $a=\App\Modules\Finance\AdjustmentRepository::submit($adj);actAs($finance);Approval::decide($a,'approve','Fictional adjustment checked against supporting papers');actAs($admin);
        \App\Modules\Finance\AdjustmentRepository::save(['account_id'=>$safe,'kind'=>'adjustment','date'=>day(0),'direction'=>'credit','amount'=>'250','reason'=>'Fictional draft balance adjustment — training']);
    });
    echo "fictional finance accounts and approved ledger examples ok\n";
}

function seedChequeDemo(): void
{
    $account=DB::one("SELECT * FROM finance_accounts WHERE code='BANK-DEMO-01' AND name='Operating training account' AND notes='Fictional finance account — training' AND deleted_at IS NULL AND is_active=1 AND initialized_at IS NOT NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    if(!$account || !$admin || !$finance || DB::value("SELECT id FROM cheque_books WHERE reference='BOOK-DEMO-01'"))return;
    DB::transaction(function()use($account,$admin,$finance){
        actAs($admin);
        $book=\App\Modules\Cheques\BookRepository::create(['account_id'=>$account['id'],'reference'=>'BOOK-DEMO-01','first_serial'=>'003001','leaves_count'=>6,'received_at'=>day(-7)]);
        $leaves=\App\Modules\Cheques\BookRepository::leaves($book);
        $paper=function(int $id,string $title){$file=demoPdf($title);Attachments::store($file,'cheque',$id,'document');unlink($file['tmp_name']);};
        $approve=function(int $a)use($admin,$finance){actAs($finance);Approval::decide($a,'approve','Fictional second-person cheque verification');actAs($admin);};
        $base=['direction'=>'issued','counterparty'=>'Northline Aluminium Trading (fictional)','amount'=>'12500','issue_date'=>day(-2),'due_date'=>day(3),'purpose'=>'Fictional issued cheque — training'];
        $issued=\App\Modules\Cheques\ChequeRepository::save($base+['leaf_id'=>$leaves[0]['id']]);$paper($issued,'Fictional supplier cheque scan');$approve(\App\Modules\Cheques\ChequeRepository::request($issued,'activate',day(-2),'Fictional cheque prepared from signed supplier papers'));\App\Modules\Cheques\ChequeRepository::handover($issued,day(-1),'Fictional cheque delivered to the supplier representative');
        $cleared=\App\Modules\Cheques\ChequeRepository::save(array_replace($base,['leaf_id'=>$leaves[1]['id'],'amount'=>'5000','due_date'=>day(-1),'purpose'=>'Fictional cleared cheque — training']));$paper($cleared,'Fictional cleared cheque scan');$approve(\App\Modules\Cheques\ChequeRepository::request($cleared,'activate',day(-2),'Fictional issued cheque checked against signed papers'));\App\Modules\Cheques\ChequeRepository::handover($cleared,day(-1),'Fictional delivery of cheque to payee');$paper($cleared,'Fictional bank clearance advice');$approve(\App\Modules\Cheques\ChequeRepository::request($cleared,'clear',day(0),'Fictional bank clearance confirmed from statement'));
        $incoming=['direction'=>'received','account_id'=>$account['id'],'serial_no'=>'007501','payer_bank'=>'Horizon Client Training Bank','counterparty'=>'Horizon Developments (fictional)','amount'=>'30000','issue_date'=>day(-1),'due_date'=>day(7),'purpose'=>'Fictional received cheque — training'];
        $received=\App\Modules\Cheques\ChequeRepository::save($incoming);$paper($received,'Fictional client cheque scan');$approve(\App\Modules\Cheques\ChequeRepository::request($received,'activate',day(-1),'Fictional receipt of cheque from client'));\App\Modules\Cheques\ChequeRepository::handover($received,day(0),'Fictional cheque deposited with the bank');
        $bounced=\App\Modules\Cheques\ChequeRepository::save(array_replace($incoming,['serial_no'=>'007502','amount'=>'2500','due_date'=>day(0),'purpose'=>'Fictional bounced cheque — training']));$paper($bounced,'Fictional returned client cheque scan');$approve(\App\Modules\Cheques\ChequeRepository::request($bounced,'activate',day(-1),'Fictional received cheque recorded for training'));\App\Modules\Cheques\ChequeRepository::handover($bounced,day(0),'Fictional received cheque deposited at bank');$paper($bounced,'Fictional bank return advice');$approve(\App\Modules\Cheques\ChequeRepository::request($bounced,'bounce',day(0),'Fictional bank returned cheque without clearing'));
        \App\Modules\Cheques\ChequeRepository::save(array_replace($incoming,['serial_no'=>'007503','amount'=>'7500','due_date'=>day(10),'purpose'=>'Fictional draft received cheque — training']));
    });
    echo "fictional cheque books, lifecycle and clearance examples ok\n";
}

function seedTransferDemo(): void
{
    $admin=(int)DB::value("SELECT id FROM users WHERE username='admin' AND is_active=1");
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    $source=DB::one("SELECT * FROM finance_accounts WHERE code='BANK-DEMO-01' AND name='Operating training account' AND notes='Fictional finance account — training' AND is_active=1 AND deleted_at IS NULL AND initialized_at IS NOT NULL");
    $dest=DB::one("SELECT * FROM finance_accounts WHERE code='SAFE-DEMO-01' AND name='Office training safe' AND notes='Fictional finance account — training' AND is_active=1 AND deleted_at IS NULL AND initialized_at IS NOT NULL");
    if(!$admin || !$finance || !$source || !$dest || DB::value("SELECT id FROM beneficiaries WHERE notes='Fictional beneficiary — training'"))return;
    DB::transaction(function()use($admin,$finance,$source,$dest){
        actAs($admin);
        $beneficiary=\App\Modules\Transfers\BeneficiaryRepository::save(['name'=>'Northline Aluminium Trading (fictional)','bank_name'=>'Fictional Supplier Training Bank','account_no'=>'DEMO-SUPPLIER-001','iban'=>'','phone'=>'','national_id'=>'','type'=>'other','vendor_id'=>'','user_id'=>'','is_active'=>1,'notes'=>'Fictional beneficiary — training']);
        $base=['from_account_id'=>$source['id'],'destination'=>'beneficiary','to_account_id'=>'','beneficiary_id'=>$beneficiary,'amount'=>'2500','fees'=>'25','date'=>day(0),'reference'=>'DEMO-TRANSFER-01','project_id'=>'','purpose'=>'Fictional supplier transfer — training'];
        $id=\App\Modules\Transfers\TransferRepository::save($base);
        $file=demoPdf('Fictional supplier transfer advice');Attachments::store($file,'transfer',$id,'document');unlink($file['tmp_name']);
        $approval=\App\Modules\Transfers\TransferRepository::submit($id);actAs($finance);Approval::decide($approval,'approve','Fictional bank transfer checked against the attached advice');actAs($admin);
        $id=\App\Modules\Transfers\TransferRepository::save(array_replace($base,['destination'=>'internal','beneficiary_id'=>'','to_account_id'=>$dest['id'],'amount'=>'5000','fees'=>'10','reference'=>'DEMO-TRANSFER-02','purpose'=>'Fictional internal transfer — training']));
        $file=demoPdf('Fictional bank-to-safe transfer evidence');Attachments::store($file,'transfer',$id,'document');unlink($file['tmp_name']);
        $approval=\App\Modules\Transfers\TransferRepository::submit($id);actAs($finance);Approval::decide($approval,'approve','Fictional internal transfer and bank fee verified');actAs($admin);
        \App\Modules\Transfers\TransferRepository::save(array_replace($base,['amount'=>'1200','fees'=>'15','reference'=>'DEMO-TRANSFER-DRAFT','purpose'=>'Fictional transfer draft — training']));
    });
    echo "fictional beneficiaries and approved transfer examples ok\n";
}

function seedPaymentDemo(): void
{
    $admin=(int)DB::value("SELECT id FROM users WHERE username='admin' AND is_active=1");
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    $safe=DB::one("SELECT * FROM finance_accounts WHERE code='SAFE-DEMO-01' AND name='Office training safe' AND notes='Fictional finance account — training' AND deleted_at IS NULL AND is_active=1 AND initialized_at IS NOT NULL");
    $order=DB::one("SELECT o.*,v.name AS vendor_name FROM purchase_orders o JOIN vendors v ON v.id=o.vendor_id WHERE o.notes='Fictional purchase order approved — training' AND o.deleted_at IS NULL AND o.status IN('approved','partially_received','received')");
    if(!$admin || !$finance || !$safe || !$order || DB::value("SELECT id FROM vendor_bills WHERE bill_no='FICTIONAL-INVOICE-01'"))return;
    DB::transaction(function()use($admin,$finance,$safe,$order){
        actAs($admin);
        $paper=function(string $entity,int $id,string $title){$file=demoPdf($title);Attachments::store($file,$entity,$id,'document');unlink($file['tmp_name']);};
        $approve=function(int $id)use($admin,$finance){actAs($finance);Approval::decide($id,'approve','Fictional finance verification against signed payment papers');actAs($admin);};
        $base=['vendor_id'=>$order['vendor_id'],'po_id'=>$order['id'],'grn_id'=>'','bill_no'=>'FICTIONAL-INVOICE-01','date'=>day(0),'due_date'=>day(3),'currency'=>$order['currency'],'subtotal'=>'4000','vat_rate'=>'14','project_id'=>'','purpose'=>'Fictional supplier invoice — training'];
        $bill=\App\Modules\Payments\PaymentRepository::save('bills',$base);$paper('vendor_bill',$bill,'Fictional supplier invoice scan');$approve(\App\Modules\Payments\PaymentRepository::submit('bills',$bill));
        $payment=['account_id'=>$safe['id'],'vendor_bill_id'=>$bill,'po_id'=>'','project_id'=>'','budget_line_id'=>'','payee'=>$order['vendor_name'],'method'=>'cash','transfer_id'=>'','cheque_id'=>'','amount'=>'1000','date'=>day(0),'purpose'=>'Fictional partial supplier payment — training'];
        $voucher=\App\Modules\Payments\PaymentRepository::save('vouchers',$payment);$paper('payment_voucher',$voucher,'Fictional signed cash payment receipt');$approve(\App\Modules\Payments\PaymentRepository::submit('vouchers',$voucher));
        $draft=\App\Modules\Payments\PaymentRepository::save('vouchers',array_replace($payment,['amount'=>'500','purpose'=>'Fictional payment draft — training']));$paper('payment_voucher',$draft,'Fictional payment draft evidence');
        \App\Modules\Payments\PaymentRepository::save('bills',array_replace($base,['bill_no'=>'FICTIONAL-INVOICE-DRAFT','subtotal'=>'1000','purpose'=>'Fictional invoice draft — training']));
        $transfer=DB::one("SELECT r.* FROM transfers r JOIN finance_accounts a ON a.id=r.from_account_id WHERE r.reference='DEMO-TRANSFER-01' AND r.purpose='Fictional supplier transfer — training' AND r.status='posted' AND a.code='BANK-DEMO-01' AND a.notes='Fictional finance account — training'");
        if($transfer){$linked=\App\Modules\Payments\PaymentRepository::save('vouchers',array_replace($payment,['account_id'=>$transfer['from_account_id'],'vendor_bill_id'=>'','payee'=>$transfer['beneficiary_name'],'method'=>'transfer','transfer_id'=>$transfer['id'],'amount'=>$transfer['amount'],'purpose'=>'Fictional linked transfer voucher — training']));$paper('payment_voucher',$linked,'Fictional payment allocation and bank advice');$approve(\App\Modules\Payments\PaymentRepository::submit('vouchers',$linked));}
    });
    echo "fictional vendor invoice, partial cash payment and linked transfer voucher ok\n";
}

function seedCustodyDemo(): void
{
    $admin=(int)DB::value("SELECT id FROM users WHERE username='admin' AND is_active=1");
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    $holder=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    $safe=DB::one("SELECT * FROM finance_accounts WHERE code='SAFE-DEMO-01' AND name='Office training safe' AND notes='Fictional finance account — training' AND is_active=1 AND deleted_at IS NULL AND initialized_at IS NOT NULL");
    $line=DB::one("SELECT l.*,b.project_id FROM budget_lines l JOIN project_budgets b ON b.id=l.budget_id JOIN projects p ON p.id=b.project_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND p.deleted_at IS NULL AND b.status='approved' AND b.deleted_at IS NULL AND l.description='Deliveries to site' AND l.category='transport' AND l.deleted_at IS NULL");
    if(!$admin || !$finance || !$holder || !$safe || !$line || DB::value("SELECT id FROM custodies WHERE purpose='Fictional site transport advance — training'"))return;
    DB::transaction(function()use($admin,$finance,$holder,$safe,$line){
        actAs($admin);
        $paper=function(string $entity,int $id,string $title){$file=demoPdf($title);Attachments::store($file,$entity,$id,'document');unlink($file['tmp_name']);};
        $approve=function(int $id)use($admin,$finance){actAs($finance);Approval::decide($id,'approve','Fictional advance and settlement verified against signed receipts');actAs($admin);};
        $base=['user_id'=>$holder,'account_id'=>$safe['id'],'amount'=>'1500','given_at'=>day(-12),'settle_by'=>day(-8),'project_id'=>$line['project_id'],'budget_line_id'=>$line['id'],'purpose'=>'Fictional site transport advance — training'];
        $id=\App\Modules\Custody\CustodyRepository::save($base);$paper('custody',$id,'Fictional signed employee cash handover');$approve(\App\Modules\Custody\CustodyRepository::submit($id));
        $receipt=['kind'=>'expense','date'=>day(-5),'amount'=>'600','expense_category'=>'transport','description'=>'Fictional site transport expense receipts — training'];
        $expense=\App\Modules\Custody\CustodyRepository::saveSettlement($id,$receipt);$paper('custody_settlement',$expense,'Fictional transport receipts');$approve(\App\Modules\Custody\CustodyRepository::submitSettlement($id,$expense));
        $returned=\App\Modules\Custody\CustodyRepository::saveSettlement($id,['kind'=>'return','date'=>day(0),'amount'=>'200','expense_category'=>'','description'=>'Fictional cash returned to the safe — training']);$paper('custody_settlement',$returned,'Fictional signed cash return receipt');$approve(\App\Modules\Custody\CustodyRepository::submitSettlement($id,$returned));
        $draft=\App\Modules\Custody\CustodyRepository::saveSettlement($id,array_replace($receipt,['date'=>day(0),'amount'=>'150','description'=>'Fictional settlement draft — training']));$paper('custody_settlement',$draft,'Fictional receipt draft evidence');
        \App\Modules\Custody\CustodyRepository::save(array_replace($base,['amount'=>'250','given_at'=>day(0),'settle_by'=>day(30),'purpose'=>'Fictional employee advance draft — training']));
        $closed=\App\Modules\Custody\CustodyRepository::save(array_replace($base,['amount'=>'500','given_at'=>day(-5),'settle_by'=>day(20),'purpose'=>'Fictional fully settled advance — training']));$paper('custody',$closed,'Fictional settled advance handover');$approve(\App\Modules\Custody\CustodyRepository::submit($closed));
        $expense=\App\Modules\Custody\CustodyRepository::saveSettlement($closed,array_replace($receipt,['date'=>day(0),'amount'=>'300','description'=>'Fictional closed advance expense — training']));$paper('custody_settlement',$expense,'Fictional verified closed advance receipt');$approve(\App\Modules\Custody\CustodyRepository::submitSettlement($closed,$expense));
        $returned=\App\Modules\Custody\CustodyRepository::saveSettlement($closed,['kind'=>'return','date'=>day(0),'amount'=>'200','expense_category'=>'','description'=>'Fictional final cash return — training']);$paper('custody_settlement',$returned,'Fictional final return receipt');$approve(\App\Modules\Custody\CustodyRepository::submitSettlement($closed,$returned));
    });
    echo "fictional employee advances, partial expenses, cash returns and settled example ok\n";
}

function seedReceivableDemo(): void
{
    $admin=(int)DB::value("SELECT id FROM users WHERE username='admin' AND is_active=1");
    $finance=(int)DB::value("SELECT id FROM users WHERE username='r.samir' AND name='Rania Samir' AND is_active=1 AND deleted_at IS NULL");
    $project=DB::one("SELECT p.* FROM projects p JOIN contracts c ON c.project_id=p.id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND p.deleted_at IS NULL AND p.status='active' AND c.status='signed' AND c.currency='EGP' AND c.deleted_at IS NULL");
    $safe=DB::one("SELECT * FROM finance_accounts WHERE code='SAFE-DEMO-01' AND name='Office training safe' AND notes='Fictional finance account — training' AND is_active=1 AND deleted_at IS NULL AND initialized_at IS NOT NULL");
    if(!$admin || !$finance || !$project || !$safe || DB::value("SELECT id FROM progress_billings WHERE description='Fictional certified progress billing — training'"))return;
    DB::transaction(function()use($admin,$finance,$project,$safe){
        actAs($admin);
        $paper=function(string $entity,int $id,string $title){$file=demoPdf($title);Attachments::store($file,$entity,$id,'document');unlink($file['tmp_name']);};
        $approve=function(int $id)use($admin,$finance){actAs($finance);Approval::decide($id,'approve','Fictional client billing checked against signed training papers');actAs($admin);};
        $r=\App\Modules\Receivables\ReceivableRepository::class;
        $base=['project_id'=>$project['id'],'currency'=>'EGP','period_from'=>day(-30),'period_to'=>day(-20),'submission_due_at'=>day(-10),'gross_amount'=>'10000','advance_recovery'=>'1000','description'=>'Fictional certified progress billing — training'];
        $ipc=$r::save('ipcs',$base);$paper('progress_billing',$ipc,'Fictional measured progress statement');$approve($r::submit('ipcs',$ipc));$paper('progress_billing',$ipc,'Fictional client submission receipt');$r::send($ipc);$paper('progress_billing',$ipc,'Fictional full client certification');$r::clientDecision($ipc,'certified',day(0),'Fictional client certified the period in full against the attached statement');
        $invoice=$r::save('invoices',['project_id'=>$project['id'],'progress_billing_id'=>$ipc,'date'=>day(0),'due_date'=>day(0),'currency'=>'EGP','subtotal'=>'0','vat_rate'=>'0','description'=>'Fictional IPC client invoice — training']);$paper('client_invoice',$invoice,'Fictional client tax invoice');$approve($r::submit('invoices',$invoice));
        $receipt=['client_invoice_id'=>$invoice,'account_id'=>$safe['id'],'method'=>'cash','cheque_id'=>'','date'=>day(0),'reference'=>'RCPT-DEMO-01','amount'=>'3000','description'=>'Fictional partial client collection — training'];
        $cash=$r::save('receipts',$receipt);$paper('receipt',$cash,'Fictional signed client cash receipt');$approve($r::submit('receipts',$cash));
        $r::save('receipts',array_replace($receipt,['reference'=>'RCPT-DEMO-DRAFT','amount'=>'500','description'=>'Fictional collection draft — training']));
        $r::save('ipcs',array_replace($base,['period_from'=>day(-19),'period_to'=>day(-5),'submission_due_at'=>day(-1),'gross_amount'=>'15000','advance_recovery'=>'500','description'=>'Fictional progress billing draft — training']));
        $next=$r::save('ipcs',array_replace($base,['period_from'=>day(-19),'period_to'=>day(-5),'submission_due_at'=>day(7),'gross_amount'=>'20000','advance_recovery'=>'1000','description'=>'Fictional submitted progress billing — training']));$paper('progress_billing',$next,'Fictional next progress statement');$approve($r::submit('ipcs',$next));$paper('progress_billing',$next,'Fictional next client submission receipt');$r::send($next);
    });
    echo "fictional certified IPC, client invoice and partial collection ok\n";
}

/** Reports reuse the fictional posted documents; never manufacture money for a report. */
function seedFinanceReportDemo(): void
{
    $admin=(int)DB::value("SELECT id FROM users WHERE username='admin' AND is_active=1");
    if(!$admin)return;
    actAs($admin);
    foreach(['accounts','cash','payables','receivables','advances'] as $kind){
        $def=\App\Core\ListQuery::definition('finance_report_'.$kind);
        \App\Core\ListQuery::run($def,['length'=>5]);
    }
    echo "fictional finance report examples verified (existing posted papers retained)\n";
}


/** Fictional signed store vouchers; every write uses the ordinary approval workflow. */
function seedStoreDemo(): void
{
    $g=DB::one("SELECT g.*,o.pr_id FROM goods_receipts g JOIN purchase_orders o ON o.id=g.po_id WHERE g.notes='Fictional partial goods receipt — training' AND g.status='posted' AND g.deleted_at IS NULL");
    if(!$g || DB::value("SELECT id FROM store_documents WHERE notes='Fictional project store issue — training'"))return;
    $keeper=(int)DB::value("SELECT id FROM users WHERE username='n.kamal' AND name='Nour Kamal'");
    $supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim'");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    if(!$keeper || !$supply || !$admin)return;
    DB::transaction(function()use($g,$keeper,$supply,$admin){
        $repo=\App\Modules\StoreIssues\StoreRepository::class;
        actAs($keeper);
        $base=['kind'=>'issue','pr_id'=>$g['pr_id'],'date'=>day(0),'received_by_name'=>'Fictional factory foreman','reference'=>'WO-DEMO-STORE-01','notes'=>'Fictional project store issue — training'];
        $post=function(int $id)use($repo,$keeper,$supply){
            actAs($keeper);$paper=demoPdf('Fictional signed warehouse handover');Attachments::store($paper,'store_document',$id,'document');unlink($paper['tmp_name']);
            $a=$repo::submit($id);actAs($supply);Approval::decide($a,'approve','Fictional independent quantity and stock review');actAs($keeper);
        };
        $issue=$repo::save($base);$l=$repo::lines($issue)[0];$repo::saveLine($issue,['qty'=>'1'],(int)$l['id'],'Fictional material handover quantity checked');$post($issue);
        $return=$repo::save(['kind'=>'return','original_id'=>$issue,'date'=>day(0),'received_by_name'=>'Fictional warehouse receiver','reference'=>'RETURN-DEMO-01','notes'=>'Fictional unused material returned — training']);
        $l=$repo::lines($return)[0];$repo::saveLine($return,['qty'=>'0.250'],(int)$l['id'],'Fictional unused material quantity checked');$post($return);
        $supplier=$repo::save(['kind'=>'supplier_return','grn_id'=>$g['id'],'date'=>day(0),'received_by_name'=>'Fictional supplier driver','reference'=>'SUPPLIER-RETURN-DEMO-01','notes'=>'Fictional material returned to supplier — training']);
        $l=$repo::lines($supplier)[0];$repo::saveLine($supplier,['qty'=>'0.250'],(int)$l['id'],'Fictional supplier return quantity checked');$post($supplier);
        $dept=(int)DB::value("SELECT id FROM departments WHERE name='Warehouse' AND deleted_at IS NULL");
        $material=DB::value('SELECT material_id FROM goods_receipt_items WHERE grn_id=? LIMIT 1',[$g['id']]);
        $department=$repo::save(['kind'=>'issue','warehouse_id'=>$g['warehouse_id'],'department_id'=>$dept,'date'=>day(0),'received_by_name'=>'Fictional maintenance employee','reference'=>'OVERHEAD-DEMO-01','notes'=>'Fictional departmental store issue — training']);
        $repo::saveLine($department,['material_id'=>$material,'qty'=>'0.250']);$post($department);
        $draft=$repo::save(array_replace($base,['notes'=>'Fictional store issue draft — training']));$l=$repo::lines($draft)[0];$repo::saveLine($draft,['qty'=>'0.250'],(int)$l['id'],'Fictional draft quantity for training');
        actAs($admin);
    });
    echo "fictional store issues and returns examples ok\n";
}


/** Fictional processing conversion and partial return; production data is never touched. */
function seedProcessingDemo(): void
{
    $g=DB::one("SELECT g.* FROM goods_receipts g JOIN purchase_orders o ON o.id=g.po_id JOIN projects p ON p.id=o.project_id WHERE g.notes='Fictional partial goods receipt — training' AND g.status='posted' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND g.deleted_at IS NULL");
    if(!$g || DB::value("SELECT id FROM processing_orders WHERE notes='Fictional painting order — training'"))return;
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
    $supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1");
    if(!$admin || !$supply)return;
    DB::transaction(function()use($g,$admin,$supply){
        $repo=\App\Modules\Processing\ProcessingRepository::class;actAs($admin);
        $source=(int)DB::value('SELECT material_id FROM goods_receipt_items WHERE grn_id=? LIMIT 1',[$g['id']]);
        $m=MaterialRepository::find($source);$target=(int)DB::value("SELECT id FROM materials WHERE code='PAINT-DEMO-01' AND name='Fictional painted mullion — training' AND deleted_at IS NULL");
        if(!$target){$d=array_intersect_key($m,MaterialRepository::fields());$d['code']='PAINT-DEMO-01';$d['name']='Fictional painted mullion — training';$d['notes']='Fictional converted SKU for external processing training only.';$target=MaterialRepository::save($d);}
        $vendor=(int)DB::value("SELECT id FROM vendors WHERE code='V-PROCESS-DEMO-01' AND name='Fictional Colour Workshop — training' AND deleted_at IS NULL");
        if(!$vendor){$vendor=VendorRepository::save(['code'=>'V-PROCESS-DEMO-01','name'=>'Fictional Colour Workshop — training','category'=>'Services','commercial_register_no'=>'FICTIONAL-PROCESS-CR','tax_card_no'=>'FICTIONAL-PROCESS-TAX','payment_terms_days'=>30]);VendorRepository::setApproved($vendor,true,'Fictional processor registration checked for training');}
        $post=function(int $id,bool $receipt=false)use($repo,$admin,$supply){actAs($supply);$paper=demoPdf($receipt?'Fictional signed processed return inspection':'Fictional signed processing dispatch and quote');Attachments::store($paper,$receipt?'processing_receipt':'processing_order',$id,'document');unlink($paper['tmp_name']);$a=$receipt?$repo::submitReceipt($id):$repo::submit($id);actAs($admin);Approval::decide($a,'approve','Fictional independent processing handover reviewed');actAs($supply);};
        $base=['warehouse_id'=>$g['warehouse_id'],'vendor_id'=>$vendor,'process'=>'painting','date'=>day(0),'due_at'=>day(7),'reference'=>'PAINT-DEMO-QUOTATION-01','notes'=>'Fictional painting order — training'];actAs($supply);
        $order=$repo::save($base);$line=$repo::saveLine($order,['material_id'=>$source,'target_material_id'=>$target,'qty'=>'0.500','cost_limit'=>'10.00']);$post($order);
        $receipt=$repo::saveReceipt($order,$line,['date'=>day(0),'qty'=>'0.200','scrap_qty'=>'0.050','cost'=>'5.00','notes'=>'Fictional partial painted return and confirmed scrap — training']);$post($receipt,true);
        $repo::saveReceipt($order,$line,['date'=>day(0),'qty'=>'0.250','scrap_qty'=>'0','cost'=>'5.00','notes'=>'Fictional processing return draft — training']);
        $complete=$repo::save(array_replace($base,['process'=>'stripping','notes'=>'Fictional completed stripping order — training']));$cl=$repo::saveLine($complete,['material_id'=>$source,'target_material_id'=>$source,'qty'=>'0.250','cost_limit'=>'1.00']);$post($complete);
        $cr=$repo::saveReceipt($complete,$cl,['date'=>day(0),'qty'=>'0.250','scrap_qty'=>'0','cost'=>'1.00','notes'=>'Fictional complete same-SKU return — training']);$post($cr,true);
        $draft=$repo::save(array_replace($base,['notes'=>'Fictional processing order draft — training']));$repo::saveLine($draft,['material_id'=>$source,'target_material_id'=>$target,'qty'=>'0.250','cost_limit'=>'2.00']);
        actAs($admin);
    });
    echo "fictional processing conversion and returns examples ok\n";
}


/** Fictional work-order covers and output lists; never overwrite staff edits. */
function seedWorkOrderDemo(): void
{
    $p=DB::one("SELECT * FROM projects WHERE code='46' AND name='Capital Towers — Façade Package' AND deleted_at IS NULL AND status='active'");
    if(!$p)return;
    $m=DB::value("SELECT id FROM mtos WHERE project_id=? AND boq_ref='Fictional facade takeoff — training' AND is_current=1 AND status='approved' AND deleted_at IS NULL",[$p['id']]);
    $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1 AND deleted_at IS NULL");
    $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    if(!$m||!$ops)return;
    actAs($admin);
    DB::transaction(function()use($p,$m,$ops,$admin){
        $repo=\App\Modules\WorkOrders\WorkOrderRepository::class;
        $zone=DB::value("SELECT id FROM project_zones WHERE project_id=? AND code='CL10-B02' AND deleted_at IS NULL",[$p['id']]);
        foreach([['AL','Fictional approved work order — training','TYPE 103',3,2],['GL','Fictional work order draft — training','TYPE 103-A',2,2]] as [$discipline,$notes,$code,$repeat,$qty]){
            if(DB::value('SELECT id FROM work_orders WHERE notes=? AND deleted_at IS NULL',[$notes]))continue;
            $output=DB::value('SELECT id FROM project_items WHERE project_id=? AND zone_id=? AND item_code=? AND deleted_at IS NULL',[$p['id'],$zone,$code]);if(!$output)continue;
            $id=$repo::save(['project_id'=>$p['id'],'zone_id'=>$zone,'discipline'=>$discipline,'date'=>day(0),'attention_to'=>'Factory production team','location_ref'=>'Building B02 · identical floors 1–'.$repeat,'repeat_count'=>$repeat,'order_type'=>'new','routes'=>$discipline==='AL'?['fab_aluminium','assembly','site']:['glass_fabrication','site'],'deliver_to'=>'site','expected_start'=>day(1),'expected_delivery'=>day(14),'expected_installation'=>day(16),'notes'=>$notes,'mto_ids'=>[$m]]);
            $repo::saveLine($id,['project_item_id'=>$output,'qty_per_location'=>$qty,'notes'=>'Fictional casement window output for staff training.']);
            if($discipline==='AL'){$a=$repo::submit($id);actAs($ops);Approval::decide($a,'approve','Fictional output quantities and route reviewed');Approval::decide($a,'approve','Fictional work order approved for training');actAs($admin);}
        }
    });
    echo "fictional work orders and output lists verified\n";
}

/** Fictional factory demand and partial physical handover, using the existing PR allocation. */
function seedIndentDemo(): void
{
 $pr=DB::one("SELECT p.* FROM purchase_requests p JOIN purchase_orders o ON o.pr_id=p.id JOIN projects j ON j.id=p.project_id WHERE o.notes='Fictional purchase order approved — training' AND j.code='46' AND j.name='Capital Towers — Façade Package' AND p.status='approved' AND p.deleted_at IS NULL LIMIT 1");
 if(!$pr || DB::value("SELECT id FROM material_indents WHERE notes='Fictional factory material indent — training'"))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
 $ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel' AND is_active=1");
 $supply=(int)DB::value("SELECT id FROM users WHERE username='h.ibrahim' AND name='Hesham Ibrahim' AND is_active=1");
 if(!$admin||!$ops||!$supply)return;
 DB::transaction(function()use($pr,$admin,$ops,$supply){
  $w=\App\Modules\WorkOrders\WorkOrderRepository::class;$i=\App\Modules\Indents\IndentRepository::class;$store=\App\Modules\StoreIssues\StoreRepository::class;
  actAs($admin);$output=DB::one("SELECT * FROM project_items WHERE project_id=? AND item_code='TYPE 103-A' AND deleted_at IS NULL",[$pr['project_id']]);
  $wo=$w::save(['project_id'=>$pr['project_id'],'zone_id'=>$output['zone_id'],'discipline'=>'AL','date'=>day(0),'attention_to'=>'Factory material planning','location_ref'=>'Building B02 · first-floor workshop batch','repeat_count'=>1,'order_type'=>'new','routes'=>['store','assembly','site'],'deliver_to'=>'site','expected_delivery'=>day(14),'notes'=>'Fictional indent work order — training','mto_ids'=>[$pr['mto_id']]]);
  $w::saveLine($wo,['project_item_id'=>$output['id'],'qty_per_location'=>1]);$a=$w::submit($wo);actAs($ops);Approval::decide($a,'approve','Fictional linked output and material plan reviewed');Approval::decide($a,'approve','Fictional work order approved for indent training');actAs($admin);
  $base=['work_order_id'=>$wo,'pr_id'=>$pr['id'],'destination'=>'factory','date'=>day(0),'required_date'=>day(7),'location_ref'=>'Building B02 · first-floor workshop batch','notes'=>'Fictional factory material indent — training'];
  $indent=$i::save($base);$line=$i::lines($indent)[0];$i::saveLine($indent,(int)$line['id'],['qty'=>'0.500','notes'=>'Fictional mill-finish profile for workshop training'],'Fictional requested stock quantity checked');$a=$i::submit($indent);actAs($ops);Approval::decide($a,'approve','Fictional material plan and destination reviewed');Approval::decide($a,'approve','Fictional factory indent approved');actAs($admin);
  $draft=$i::save(array_replace($base,['destination'=>'site','notes'=>'Fictional site indent draft — training']));$dl=$i::lines($draft)[0];$i::saveLine($draft,(int)$dl['id'],['qty'=>'0.250','notes'=>'Fictional installation material quantity'],'Fictional site material quantity checked');
  $post=function(int $id)use($store,$admin,$supply){actAs($supply);$paper=demoPdf('Fictional signed indent handover');Attachments::store($paper,'store_document',$id,'document');unlink($paper['tmp_name']);$a=$store::submit($id);actAs($admin);Approval::decide($a,'approve','Fictional independent indent handover checked');actAs($supply);};
  actAs($supply);$issue=$store::save(['kind'=>'issue','indent_id'=>$indent,'date'=>day(0),'received_by_name'=>'Fictional factory foreman','reference'=>'INDENT-DEMO-HANDOVER','notes'=>'Fictional partial indent issue — training']);$sl=$store::lines($issue)[0];$store::saveLine($issue,['qty'=>'0.250'],(int)$sl['id'],'Fictional partial handover quantity checked');$post($issue);
  $ret=$store::save(['kind'=>'return','original_id'=>$issue,'date'=>day(0),'received_by_name'=>'Fictional store receiver','reference'=>'INDENT-DEMO-RETURN','notes'=>'Fictional indent material return — training']);$rl=$store::lines($ret)[0];$store::saveLine($ret,['qty'=>'0.100'],(int)$rl['id'],'Fictional unused indent material checked');$post($ret);actAs($admin);
 });
 echo "fictional factory/site indents and partial issue/return examples ok\n";
}

/** Fictional reviewed fabrication instructions; never posts stock or physical progress. */
function seedFabricationDemo(): void
{
 $wo=DB::one("SELECT w.* FROM work_orders w JOIN projects p ON p.id=w.project_id WHERE w.notes='Fictional approved work order — training' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND w.status='approved' AND w.deleted_at IS NULL");
 if(!$wo)return;if(DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional approved cutting list — training'")){seedFabricationDrawingDemo();return;}
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel'");if(!$admin||!$ops)return;
 DB::transaction(function()use($wo,$admin,$ops){
  $r=\App\Modules\Fabrication\FabricationRepository::class;$cr=\App\Modules\Fabrication\CutRuleRepository::class;$w=\App\Modules\WorkOrders\WorkOrderRepository::class;actAs($admin);
  $line=$w::lines((int)$wo['id'])[0];$product=(int)DB::value('SELECT product_id FROM project_items WHERE id=?',[$line['project_item_id']]);$material=(int)DB::value("SELECT id FROM materials WHERE code='W50-1001' AND deleted_at IS NULL");
  $rule=['kind'=>'profile','tag'=>'FRAME-W-DEMO','description'=>'Fictional frame horizontal','material_id'=>$material,'length_basis'=>'width','allowance_mm'=>'-20','pieces_per_unit'=>2,'bar_length_mm'=>'6000','cut_angle'=>'45-45','notes'=>'Fictional engineering rule for training only'];
  $cr::save($product,$rule);$cr::save($product,array_replace($rule,['tag'=>'FRAME-H-DEMO','description'=>'Fictional frame vertical','length_basis'=>'height']));
  $approve=function(int $a)use($ops,$admin){actAs($ops);Approval::decide($a,'approve','Fictional fabrication dimensions and instructions reviewed');Approval::decide($a,'approve','Fictional fabrication instructions approved for training');actAs($admin);};
  $cut=$r::save('cutting',['work_order_id'=>$wo['id'],'work_order_item_id'=>$line['id'],'date'=>day(0),'finish'=>'Fictional RAL 8040','actual_width_mm'=>$line['width_mm'],'actual_height_mm'=>$line['height_mm'],'kerf_mm'=>'3','trim_mm'=>'10','notes'=>'Fictional approved cutting list — training']);$r::generate($cut,'Fictional frame rules generated for training');
  $paper=demoPdf('Fictional fabrication drawing reference');Attachments::store($paper,'fabrication_plan',$cut,'drawing');unlink($paper['tmp_name']);$approve($r::submit($cut));
  $draft=$r::revise($cut,'Fictional replacement cutting instructions for training');$r::save('cutting',['date'=>day(0),'finish'=>'Fictional RAL 8040','actual_width_mm'=>$line['width_mm'],'actual_height_mm'=>$line['height_mm'],'kerf_mm'=>'3','trim_mm'=>'10','notes'=>'Fictional cutting revision draft — training'],$draft,'Fictional draft instructions retained for training');
  $glassWoId=$w::save(['project_id'=>$wo['project_id'],'zone_id'=>$wo['zone_id'],'discipline'=>'GL','date'=>day(0),'location_ref'=>'Fictional glass fabrication training batch','repeat_count'=>1,'order_type'=>'new','routes'=>['glass_fabrication','site'],'deliver_to'=>'site','expected_delivery'=>day(14),'notes'=>'Fictional glass fabrication work order — training','mto_ids'=>array_column($w::mtos((int)$wo['id']),'mto_id')]);
  $w::saveLine($glassWoId,['project_item_id'=>$line['project_item_id'],'qty_per_location'=>2]);$approve($w::submit($glassWoId));$glassWo=$w::find($glassWoId);
  $gl=$w::lines($glassWoId)[0];$material=(int)DB::value("SELECT m.id FROM materials m JOIN material_categories c ON c.id=m.category_id WHERE LOWER(c.name)='glass' AND m.deleted_at IS NULL AND m.is_active=1 ORDER BY m.id LIMIT 1");
  $glass=$r::save('glass',['work_order_id'=>$glassWo['id'],'date'=>day(0),'finish'=>'Fictional clear glass','material_id'=>$material,'glass_description'=>'Fictional double glass 6 / 12 / 6','glass_type'=>'double','outer_thickness_mm'=>'6','spacer_mm'=>'12','inner_thickness_mm'=>'6','outer_treatment'=>'Fully tempered — fictional','inner_treatment'=>'Annealed — fictional','notes'=>'Fictional approved glass order — training']);
  $r::saveLine($glass,['work_order_item_id'=>$gl['id'],'tag'=>'TYPE103-A (OP-01)','description'=>'Fictional glazing panel','pieces_per_unit'=>2,'width_mm'=>'700','height_mm'=>'1400','inner_width_mm'=>'698','inner_height_mm'=>'1398','notes'=>'Fictional Type B panel for training'],'Fictional glazing dimensions checked for training');$approve($r::submit($glass));
  $gd=$r::revise($glass,'Fictional glass revision draft for training');$gr=$r::raw($gd);$input=array_intersect_key($gr,$r::fields('glass',(int)$glassWo['id'],false));$input['notes']='Fictional glass revision draft — training';$r::save('glass',$input,$gd,'Fictional glass draft retained for training');
 });seedFabricationDrawingDemo();echo "fictional cutting, optimization and glass examples ok\n";
}

/** Simple fictional window elevation for the new draft's protected drawing attachment. */
function seedFabricationDrawingDemo(): void
{
 $id=(int)DB::value("SELECT id FROM fabrication_plans WHERE notes='Fictional cutting revision draft — training' AND status='draft' AND deleted_at IS NULL");if(!$id||Attachments::count('fabrication_plan',$id,'drawing'))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');actAs($admin);
 $im=imagecreatetruecolor(900,550);$white=imagecolorallocate($im,255,255,255);$black=imagecolorallocate($im,30,30,30);imagefill($im,0,0,$white);imagesetthickness($im,3);imagerectangle($im,220,80,650,460,$black);imagerectangle($im,240,100,630,440,$black);imageline($im,240,100,630,270,$black);imageline($im,630,270,240,440,$black);imagestring($im,5,210,25,'FICTIONAL TRAINING DRAWING - VIEW INSIDE',$black);imagestring($im,5,360,485,'WIDTH 1200 mm',$black);imagestring($im,5,25,260,'HEIGHT 1500 mm',$black);$path=tempnam(sys_get_temp_dir(),'fictional-cut-drawing-');imagepng($im,$path);imagedestroy($im);
 Attachments::store(['name'=>'Fictional-window-elevation.png','type'=>'image/png','tmp_name'=>$path,'size'=>filesize($path),'error'=>UPLOAD_ERR_OK],'fabrication_plan',$id,'drawing');unlink($path);
}

/** Fictional physical progress, isolated from the earlier WO/fabrication training examples. */
function seedProductionDemo(): void
{
 $base=DB::one("SELECT w.* FROM work_orders w JOIN projects p ON p.id=w.project_id WHERE w.notes='Fictional approved work order — training' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND w.status='approved' AND w.deleted_at IS NULL");
 if(!$base||DB::value("SELECT id FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL"))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel'");if(!$admin||!$ops)return;
 DB::transaction(function()use($base,$admin,$ops){actAs($admin);$w=\App\Modules\WorkOrders\WorkOrderRepository::class;$r=\App\Modules\Production\ProductionRepository::class;$f=\App\Modules\Fabrication\FabricationRepository::class;$line=$w::lines((int)$base['id'])[0];
  $id=$w::save(['project_id'=>$base['project_id'],'zone_id'=>$base['zone_id'],'discipline'=>'ST','date'=>day(0),'location_ref'=>'Fictional factory training bench','repeat_count'=>1,'order_type'=>'sample','routes'=>['fab_steel_sheet','assembly'],'deliver_to'=>'factory','expected_delivery'=>day(14),'notes'=>'Fictional production work order — training','mto_ids'=>demoProductionMtos(array_column($w::mtos((int)$base['id']),'mto_id'))]);
  $wl=$w::saveLine($id,['project_item_id'=>$line['project_item_id'],'qty_per_location'=>3,'notes'=>'Fictional workflow sample; engineering specification must be reviewed before manufacture.'],'Fictional training allocation');$a=$w::submit($id);actAs($ops);Approval::decide($a,'approve','Fictional production output reviewed');Approval::decide($a,'approve','Fictional production work order approved');actAs($admin);
  $cut=$f::save('cutting',['work_order_id'=>$id,'work_order_item_id'=>$wl,'date'=>day(0),'finish'=>'Fictional training finish','actual_width_mm'=>$line['width_mm'],'actual_height_mm'=>$line['height_mm'],'kerf_mm'=>'3','trim_mm'=>'10','notes'=>'Fictional production cutting instructions — training']);$f::generate($cut,'Fictional explicit engineering instructions');$a=$f::submit($cut);actAs($ops);Approval::decide($a,'approve','Fictional cutting instructions reviewed');Approval::decide($a,'approve','Fictional cutting instructions approved');actAs($admin);
  demoFactoryHandover($id);$units=array_column(array_slice($r::eligible($id,$wl),0,3),'id');$assigned=$r::assign($id,$wl,$units,'Fictional physical units assigned for training');
  foreach(array_keys($r::STAGES) as $stage){$log=$r::start($assigned[0],$stage,'Fictional factory bench A','Fictional completed stage for staff training','Fictional production start recorded');$r::complete($assigned[0],$log,'Fictional production completion recorded');}
  $r::start($assigned[1],'cutting','Fictional factory bench B','Fictional active cutting example','Fictional production start recorded');
  $r::labelBatch($id,[$assigned[0],$assigned[1]],1,'Fictional initial unit labels — training');
 });echo "fictional production progress and labels examples ok\n";
}

function seedDeliveryDemo(): void
{
 $base=DB::one("SELECT w.* FROM work_orders w JOIN projects p ON p.id=w.project_id WHERE w.notes='Fictional approved work order — training' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND w.status='approved' AND w.deleted_at IS NULL");
 if(!$base||DB::value("SELECT id FROM delivery_notes WHERE notes='Fictional delivery dispatch — training' AND deleted_at IS NULL"))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel'");if(!$admin||!$ops)return;
 DB::transaction(function()use($base,$admin,$ops){actAs($admin);$w=\App\Modules\WorkOrders\WorkOrderRepository::class;$p=\App\Modules\Production\ProductionRepository::class;$r=\App\Modules\Delivery\DeliveryRepository::class;$line=$w::lines((int)$base['id'])[0];
  $wo=$w::save(['project_id'=>$base['project_id'],'zone_id'=>$base['zone_id'],'discipline'=>'SP','date'=>day(0),'location_ref'=>'Fictional tower delivery training','repeat_count'=>1,'order_type'=>'sample','routes'=>['assembly'],'deliver_to'=>'site','expected_delivery'=>day(14),'notes'=>'Fictional delivery work order — training','mto_ids'=>demoProductionMtos(array_column($w::mtos((int)$base['id']),'mto_id'))]);
  $wl=$w::saveLine($wo,['project_item_id'=>$line['project_item_id'],'qty_per_location'=>4,'notes'=>'Fictional finished unit delivery examples'],'Fictional delivery training allocation');$a=$w::submit($wo);actAs($ops);Approval::decide($a,'approve','Fictional delivery outputs reviewed');Approval::decide($a,'approve','Fictional delivery work order approved');actAs($admin);
  demoFactoryHandover($wo);$eligible=array_filter($p::eligible($wo,$wl),fn($u)=>!DB::value('SELECT id FROM production_units WHERE project_item_unit_id=? AND deleted_at IS NULL',[$u['id']]));$uids=array_column(array_slice(array_values($eligible),0,4),'id');if(count($uids)!==4)throw new RuntimeException('Four unassigned fictional units required for delivery training.');$assign=$p::assign($wo,$wl,$uids,'Fictional delivery production allocation');
  foreach($assign as $id)foreach(array_keys($p::STAGES) as $stage){$log=$p::start($id,$stage,'Fictional dispatch staging area','Fictional finished-unit training stage','Fictional delivery production stage started');$p::complete($id,$log,'Fictional delivery production stage completed');}
  $paper=function(string $entity,int $id,string $title){$file=demoPdf($title);Attachments::store($file,$entity,$id,'scan');unlink($file['tmp_name']);};
  $header=['work_order_id'=>$wo,'date'=>day(0),'expected_at'=>day(1).' 12:00:00','destination'=>'Fictional Capital Towers — east site gate','vehicle'=>'DEMO-46','driver_name'=>'Fictional training driver','driver_phone'=>'00000000000'];
  $dn=$r::create($header+['notes'=>'Fictional delivery dispatch — training'],'Fictional finished units sent to site');$r::add($dn,array_slice($uids,0,3),'Fictional ready identities selected for dispatch');$paper('delivery_note',$dn,'Fictional signed dispatch paper — training');$a=$r::submit($dn,'Fictional signed delivery dispatch submitted');actAs($ops);Approval::decide($a,'approve','Fictional independent dispatch review');actAs($admin);$items=$r::items($dn);
  foreach([0=>'accepted',1=>'disputed'] as $n=>$outcome){$c=$r::createReceipt($dn,[$items[$n]['id']],$outcome,'Fictional site receiver',$n?'Fictional damaged wrapping; inspect before acceptance':'Fictional unit received intact for training','Fictional site receiving recorded');$paper('delivery_receipt',$c,'Fictional signed site '.$outcome.' paper — training');$a=$r::submitReceipt($c,'Fictional signed site report submitted');actAs($ops);Approval::decide($a,'approve','Fictional independent site report review');actAs($admin);}
  $r::createReceipt($dn,[$items[1]['id']],'accepted','Fictional site receiver','Fictional inspection resolved the wrapping damage; attach fresh signed acceptance before submitting.','Fictional dispute resolution draft for training');
  $draft=$r::create($header+['notes'=>'Fictional delivery draft — training'],'Fictional draft delivery awaiting signed evidence');$r::add($draft,[$uids[3]],'Fictional remaining ready physical unit selected');
 });echo "fictional delivery and site receiving examples ok\n";
}

function seedSiteWorkDemo(): void
{
 $base=DB::one("SELECT w.* FROM work_orders w JOIN projects p ON p.id=w.project_id WHERE w.notes='Fictional approved work order — training' AND p.code='46' AND p.name='Capital Towers — Façade Package' AND w.status='approved' AND w.deleted_at IS NULL");
 if(!$base||DB::value("SELECT id FROM site_work_records WHERE notes='Fictional approved installation — training' AND deleted_at IS NULL"))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$ops=(int)DB::value("SELECT id FROM users WHERE username='m.adel' AND name='Mina Adel'");if(!$admin||!$ops)return;
 DB::transaction(function()use($base,$admin,$ops){actAs($admin);$w=\App\Modules\WorkOrders\WorkOrderRepository::class;$p=\App\Modules\Production\ProductionRepository::class;$d=\App\Modules\Delivery\DeliveryRepository::class;$r=\App\Modules\SiteWorks\SiteWorkRepository::class;$o=\App\Modules\Outputs\OutputRepository::class;$source=$w::lines((int)$base['id'])[0];$original=$o::find((int)$source['project_item_id']);$input=array_intersect_key($original,$o::fields());$input['item_code']='SITE-DEMO';$input['qty']=3;$input['notes']='Fictional site installation units — training';$output=$o::save($input);$uids=array_column($o::units($output),'id');
  $wo=$w::save(['project_id'=>$base['project_id'],'zone_id'=>$base['zone_id'],'discipline'=>'BR','date'=>day(0),'location_ref'=>'Fictional site training elevation','repeat_count'=>1,'order_type'=>'sample','routes'=>['assembly'],'deliver_to'=>'site','expected_delivery'=>day(14),'expected_installation'=>day(21),'notes'=>'Fictional site installation work order — training','mto_ids'=>demoProductionMtos(array_column($w::mtos((int)$base['id']),'mto_id'))]);$wl=$w::saveLine($wo,['project_item_id'=>$output,'qty_per_location'=>3],'Fictional site training output allocation');$a=$w::submit($wo);actAs($ops);Approval::decide($a,'approve','Fictional site outputs reviewed');Approval::decide($a,'approve','Fictional site work order approved');actAs($admin);
  demoFactoryHandover($wo);$assigned=$p::assign($wo,$wl,$uids,'Fictional site physical identities assigned');foreach($assigned as $id)foreach(array_keys($p::STAGES) as $stage){$log=$p::start($id,$stage,'Fictional site training factory bench','Fictional completed training stage','Fictional site production started');$p::complete($id,$log,'Fictional site production stage complete');}
  $paper=function(string $entity,int $id,string $title){$file=demoPdf($title);Attachments::store($file,$entity,$id,'scan');unlink($file['tmp_name']);};$review=function(int $a)use($admin,$ops){actAs($ops);Approval::decide($a,'approve','Fictional independent site review');actAs($admin);};
  $dn=$d::create(['work_order_id'=>$wo,'date'=>day(0),'expected_at'=>day(1).' 12:00:00','destination'=>'Fictional Capital Towers — site training elevation','vehicle'=>'DEMO-SITE','driver_name'=>'Fictional training driver','notes'=>'Fictional installation delivery — training'],'Fictional installation units delivered');$d::add($dn,$uids,'Fictional site training shipment identities');$paper('delivery_note',$dn,'Fictional signed installation delivery');$review($d::submit($dn,'Fictional site training dispatch submitted'));$c=$d::createReceipt($dn,array_column($d::items($dn),'id'),'accepted','Fictional site receiver','Fictional units received intact for installation training','Fictional site training acceptance recorded');$paper('delivery_receipt',$c,'Fictional signed installation site acceptance');$review($d::submitReceipt($c,'Fictional signed installation site receipt submitted'));
  $header=['project_id'=>$base['project_id'],'kind'=>'installation','handover_type'=>'partial','due_at'=>day(14),'team'=>'Fictional installation team A','client_rep'=>'Fictional client representative'];
  $ins=$r::save($header+['notes'=>'Fictional approved installation — training'],'Fictional installation record prepared');$r::add($ins,[$uids[0]],'Fictional accepted unit selected for installation');$r::start($ins,'Fictional site installation started');$paper('site_work_record',$ins,'Fictional signed installation inspection');$review($r::submit($ins,'Fictional site inspector','Fictional installation inspection submitted'));
  $ho=$r::save(array_replace($header,['kind'=>'handover','notes'=>'Fictional partial handover — training']),'Fictional partial site handover prepared');$r::add($ho,[$uids[0]],'Fictional inspected installation selected');$paper('site_work_record',$ho,'Fictional signed partial client acceptance');$review($r::submit($ho,'Fictional client inspector','Fictional client handover acceptance submitted'));
  $active=$r::save($header+['notes'=>'Fictional installation in progress — training'],'Fictional second installation prepared');$r::add($active,[$uids[1]],'Fictional second unit selected for installation');$r::start($active,'Fictional second site installation started');
  $draft=$r::save($header+['notes'=>'Fictional installation draft — training'],'Fictional third installation draft prepared');$r::add($draft,[$uids[2]],'Fictional third accepted unit selected');
  $final=$r::save(array_replace($header,['kind'=>'handover','handover_type'=>'final','notes'=>'Fictional final handover draft — training']),'Fictional final project certificate draft');$r::add($final,[$uids[0]],'Fictional earlier partial handover included in final draft');
 });echo "fictional installation and partial handover examples ok\n";
}

function seedEmployeeDemo(): void
{
 $r=\App\Modules\Employees\EmployeeRepository::class;
 if(DB::value("SELECT id FROM employees WHERE code='DEMO-EMP-001'"))return;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');actAs($admin);
 DB::transaction(function()use($r){
  $employee=$r::save(['code'=>'DEMO-EMP-001','name'=>'Fictional training employee','national_id'=>'DEMO-NOT-REAL','position'=>'Site technician','hire_date'=>day(-200),'notes'=>'Fictional HR record — training'],'Fictional employee prepared for training');
  $c=$r::saveContract($employee,['type'=>'fixed_term','start_date'=>day(-90),'end_date'=>day(20),'salary'=>'12500.00','currency'=>'EGP','notes'=>'Fictional signed employment terms — training'],'Fictional employment draft prepared');
  $tmp=tempnam('/tmp','hr-demo-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<h1>Fictional signed employment paper — training only</h1>');file_put_contents($tmp,$pdf->Output('','S'));
  Attachments::store(['name'=>'Fictional-signed-employment-paper.pdf','tmp_name'=>$tmp,'size'=>filesize($tmp),'error'=>UPLOAD_ERR_OK],'employee_contract',$c,'scan');unlink($tmp);
  $r::sign($c,day(-90),'Fictional signed employment paper recorded');
  $r::saveContract($employee,['type'=>'fixed_term','start_date'=>day(21),'end_date'=>day(365),'salary'=>'13000.00','currency'=>'EGP','notes'=>'Fictional renewal draft — training'],'Fictional renewal draft prepared');
 });echo "fictional employee and contract examples ok\n";
}

function seedResignationDemo(): void
{
 $r=\App\Modules\Employees\EmployeeRepository::class;$c=\App\Modules\Employees\ClearanceRepository::class;
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');
 // Independent fictional training reviewers; no real staff roles or logins are changed.
 $actors=[];foreach(['finance','hr'] as $role){$name='demo.exit.'.$role;$uid=DB::value('SELECT id FROM users WHERE username=?',[$name]);if(!$uid){$u=DB::one('SELECT * FROM users WHERE id=?',[$admin]);unset($u['id']);$u['username']=$name;$u['name']='Fictional clearance '.ucfirst($role).' reviewer';$u['role_id']=DB::value('SELECT id FROM roles WHERE slug=?',[$role==='finance'?'finance_manager':'hr']);$u['job_title']='Clearance '.ucfirst($role).' reviewer';$u['email']=null;$u['password_hash']=password_hash('Demo#2026pass',PASSWORD_DEFAULT);$u['must_change_password']=0;$uid=DB::insert('users',$u);AuditDemoUser((int)$uid,$u);} $title='Clearance '.ucfirst($role).' reviewer';$old=DB::one('SELECT job_title FROM users WHERE id=?',[$uid]);if($old['job_title']!==$title){DB::update('users',['job_title'=>$title],'id=?',[$uid]);\App\Core\Audit::updated('user',(int)$uid,$old,['job_title'=>$title],'Fictional training reviewer title corrected');} $actors[$role]=(int)$uid;}
 foreach(['draft','pending','cleared'] as $state){
  $code='DEMO-EXIT-'.strtoupper($state);if(DB::value('SELECT c.id FROM resignations c JOIN employees e ON e.id=c.employee_id WHERE e.code=? AND c.deleted_at IS NULL',[$code]))continue;
  actAs($admin);DB::transaction(function()use($state,$code,$r,$c,$actors,$admin){
   $uid=null;if($state==='cleared'){$username='demo.exit.departed';$uid=DB::value('SELECT id FROM users WHERE username=?',[$username]);if(!$uid){$uid=DB::insert('users',['name'=>'Fictional departed training login','username'=>$username,'role_id'=>DB::value("SELECT id FROM roles WHERE slug='data_entry'"),'password_hash'=>password_hash('Demo#2026pass',PASSWORD_DEFAULT),'must_change_password'=>0,'is_active'=>1,'ip_exempt'=>1,'created_by'=>$admin]);\App\Core\Audit::created('user',(int)$uid,['name'=>'Fictional departed training login']);}}
   $eid=(int)DB::value('SELECT id FROM employees WHERE code=?',[$code]);if(!$eid)$eid=$r::save(['code'=>$code,'name'=>'Fictional '.$state.' clearance employee','hire_date'=>day(-100),'position'=>'Training technician','user_id'=>$uid],'Fictional clearance training record created');
   $id=$c::save($eid,['submitted_date'=>day(-3),'last_working_day'=>day($state==='cleared'?-1:5),'resignation_reason'=>'Fictional personal resignation — training only'],'Fictional resignation training draft created');
   foreach(['resignation','resignation_clearance'] as $entity){actAs($entity==='resignation'?$admin:$actors['finance']);$tmp=tempnam('/tmp','exit-demo-');$pdf=\App\Core\Pdf::make();$pdf->WriteHTML('<h1>Fictional signed '.($entity==='resignation'?'resignation':'Finance clearance and final settlement').'</h1><p>Training only. No real employee or payment.</p>');file_put_contents($tmp,$pdf->Output('','S'));Attachments::store(['name'=>'Fictional-'.$entity.'-paper.pdf','tmp_name'=>$tmp,'size'=>filesize($tmp),'error'=>UPLOAD_ERR_OK],$entity,$id,'scan');unlink($tmp);}
   if($state==='draft')return;
   actAs($actors['finance']);$c::attest($id,['custody_reviewed'=>1,'assets_reviewed'=>1,'cheques_reviewed'=>1,'transfers_reviewed'=>1,'settlement_reviewed'=>1,'finance_note'=>'Fictional final settlement agreed. All cheque, transfer, advance and asset records manually reviewed; no outstanding obligations. Training only.'],'Fictional Finance clearance independently recorded');
   actAs($admin);$ap=$c::submit($id,'Fictional clearance submitted for independent HR approval');if($state==='cleared'){actAs($actors['hr']);Approval::decide($ap,'approve');}
  });
 }actAs($admin);echo "fictional resignation and clearance examples ok\n";
}
function AuditDemoUser(int $id,array $u): void {unset($u['password_hash']);\App\Core\Audit::created('user',$id,$u);}

/** Indicators and activity derive existing fictional workflow examples; no duplicate snapshot records. */
function seedDashboardDemo(): void
{
 $admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');actAs($admin);
 if(count(\App\Modules\Dashboard\MetricRepository::rows())!==14)throw new RuntimeException('Fictional dashboard indicator definitions missing');
 echo "dashboard indicators reuse fictional workflow examples; no snapshot rows created\n";
}
