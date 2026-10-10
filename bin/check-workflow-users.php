<?php
/** Read-only verification of dedicated workflow account permissions and project access. */
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{Auth,DB,Permission,Router};
use App\Modules\Projects\ProjectRepository;
Router::load();
$checks=[
 'sales'=>['clients.create','leads.create','leads.assign_estimator'], 'estimation'=>['quotations.create','quotations.submit','quotations.send'],
 'commercial'=>['quotations.approve','quotations.send','contracts.create','contracts.sign'],
 'technical'=>['technical.submittals.create','technical.mto.create','technical.work_orders.create','technical.indents.create','technical.fabrication.create'],
 'technical-review'=>['technical.submittals.check','technical.mto.check','technical.work_orders.check','technical.indents.check','technical.fabrication.check'],
 'operations'=>['technical.submittals.approve','technical.mto.approve','technical.work_orders.approve','technical.indents.approve','technical.fabrication.approve','production.approve_late'],
 'procurement'=>['purchases.pr.approve','purchases.po.approve_supply','inventory.issues.approve'],
 'purchasing'=>['purchases.pr.create','purchases.pr.submit','purchases.rfq.create','purchases.po.create','purchases.po.collect'],
 'warehouse'=>['purchases.pr.check','inventory.grn.create','inventory.grn.post','inventory.issues.create'],
 'production'=>['production.assign','delivery.create','delivery.submit'], 'supervisor'=>['production.record'],
 'project'=>['delivery.approve_dispatch','delivery.approve_receipt','site_work.approve'], 'site'=>['delivery.receive','site_work.create','site_work.record'],
 'accountant'=>['finance.bills.create','finance.vouchers.create','finance.invoices.create','finance.receipts.create'],
 'finance'=>['finance.bills.approve','finance.vouchers.approve','finance.invoices.approve','finance.receipts.approve'],
 'finance-review'=>['finance.transfers.approve','finance.cheques.approve'], 'ceo'=>['purchases.po.approve_ceo','projects.create'],
];
$project=(int)DB::value("SELECT id FROM projects WHERE code='46' AND name='Capital Towers — Façade Package' AND deleted_at IS NULL");
foreach($checks as $name=>$keys){
 $u=DB::one('SELECT * FROM users WHERE username=? AND deleted_at IS NULL',['wf.'.$name]);
 if(!$u||!$u['is_active']||!password_verify('Workflow#2026test',$u['password_hash']))throw new RuntimeException('Account not ready: '.$name);
 $_SESSION=['user_id'=>$u['id']]; $r=new ReflectionClass(Auth::class); $r->setStaticPropertyValue('loaded',false); $r->setStaticPropertyValue('user',null); Permission::reset();
 foreach($keys as $key)if(!Permission::can($key))throw new RuntimeException($name.' missing '.$key);
 if(in_array($name,['technical','technical-review','supervisor','project','site'],true)&&(!$project||!ProjectRepository::find($project)))throw new RuntimeException($name.' missing training project');
 echo "PASS $name workflow permissions\n";
}
