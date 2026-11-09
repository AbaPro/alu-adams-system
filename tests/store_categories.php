<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/store_categories.php
// Everything runs inside one transaction that is rolled back, so no fixture cleanup is needed.
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{Auth, DB, HttpException, Permission, Router};
use App\Modules\Inventory\StockRepository as S;
function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } echo "ok   $message\n"; }
function rejects(callable $fn, int $status, string $message): void { try { $fn(); } catch (HttpException $e) { check($e->status === $status, $message . " ($e->status: {$e->getMessage()})"); return; } throw new RuntimeException('Expected rejection: ' . $message); }
Router::load();
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 LIMIT 1');$_SESSION=['user_id'=>$admin];Permission::reset();
$stamp=bin2hex(random_bytes(4));DB::pdo()->beginTransaction();
try{
 $alu=DB::insert('material_categories',['name'=>'Fixture aluminium '.$stamp]);$sub=DB::insert('material_categories',['name'=>'Fixture profiles '.$stamp,'parent_id'=>$alu]);$glass=DB::insert('material_categories',['name'=>'Fixture glass '.$stamp]);
 $unit=(int)DB::value('SELECT id FROM units LIMIT 1');$vendor=(int)DB::value('SELECT id FROM vendors WHERE deleted_at IS NULL LIMIT 1');if(!$vendor)$vendor=DB::insert('vendors',['code'=>'FX-'.$stamp,'name'=>'Fixture vendor '.$stamp]);
 $mk=fn(string $c,int $cat)=>DB::insert('materials',['code'=>$c.'-'.$stamp,'name'=>'Fixture '.$c,'category_id'=>$cat,'unit_id'=>$unit,'default_vendor_id'=>$vendor,'is_active'=>1]);
 $profile=$mk('PRF',$sub);$pane=$mk('GLS',$glass);
 $project=(int)DB::value('SELECT id FROM projects WHERE deleted_at IS NULL LIMIT 1');
 $store=DB::insert('warehouses',['name'=>'Fixture aluminium store '.$stamp,'category_id'=>$alu]);
 S::receive($profile,$store,'5',null,'opening',900000001);check(true,'Sub-category material enters a categorised store');
 rejects(fn()=>S::receive($pane,$store,'5',null,'opening',900000002),422,'Other categories are refused');
 $any=DB::insert('warehouses',['name'=>'Fixture general store '.$stamp]);S::receive($pane,$any,'5',null,'opening',900000003);check(true,'Uncategorised stores accept any material');
 if($project){$site=DB::insert('warehouses',['name'=>'Fixture project store '.$stamp,'project_id'=>$project]);S::receive($pane,$site,'5','10.00','opening',900000004);
  rejects(fn()=>S::documentMovement($pane,$site,'-1','0',null,'issue',900000005,1,null),422,'A project store does not issue to departments or other projects');
  S::documentMovement($pane,$site,'-1','0','10.00','issue',900000006,1,$project);check(true,'A project store issues to its own project');}
 echo "\nAll store category checks passed.\n";
}finally{DB::pdo()->rollBack();ob_end_flush();}
