<?php
declare(strict_types=1);
/**
 * Local/test account that manages Phases 1–3 (master data, projects & commercial, technical office &
 * supply chain) with ALL scope. Re-runnable: re-syncs the role's grants to the current Phase 1–3 keys.
 * Usage: php bin/seed-phase-manager.php
 */
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{Audit,DB,Permission,Router};
use App\Modules\Users\UserRepository;
if (env('APP_ENV') === 'production') { fwrite(STDERR,"Phase manager test account is disabled in production.\n"); exit(1); }
Router::load();
Permission::sync();
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1');
if (!$admin) throw new RuntimeException('Run install first.');
$_SESSION=['user_id'=>$admin];

$modules=[
 // Phase 1 — master data
 'lookups','contacts','vendors','clients','materials','products','assets',
 // Phase 2 — projects & commercial
 'projects','commercial','contracts','budgets','stages','outputs',
 // Phase 3 — technical office & supply chain
 'technical','mto','inventory','purchasing','sourcing','orders','receiving','store_issues','processing',
];
$shared=['approvals.view_all','alarms.view','alarms.acknowledge','alarms.receive_escalations','dashboard.kpis.view','dashboard.kpis.export',
 // Record history panels on every Phase 1–3 page; Settings (numbering, PO tiers, reminders, lookups crumb).
 'system.audit.view','system.settings.manage',
 // Lets this manager approve own Phase 1–3 requests (types in approvals.self_approve_types).
 'approvals.self_approve'];
$slug='phase_1_3_manager'; $username='phase13.manager'; $email='phase13.manager@aluadams.local'; $password='Phase13#2026test';

DB::transaction(function()use($modules,$shared,$slug,$username,$email,$password,$admin){
 $in=implode(',',array_fill(0,count($modules),'?')); $in2=implode(',',array_fill(0,count($shared),'?'));
 $perms=DB::all("SELECT id,`key` FROM permissions WHERE is_active=1 AND (module IN ($in) OR `key` IN ($in2)) ORDER BY `key`",array_merge($modules,$shared));
 $role=DB::one('SELECT * FROM roles WHERE slug=?',[$slug]);
 if(!$role){
  $data=['slug'=>$slug,'name'=>'Phases 1–3 Manager','description'=>'Full access to master data, projects & commercial, technical office and supply chain (Phases 1–3).','is_super'=>0,'is_system'=>0,'created_by'=>$admin];
  $roleId=DB::insert('roles',$data); Audit::created('role',$roleId,$data);
 }else{
  if($role['deleted_at']) throw new RuntimeException('Role '.$slug.' is deleted; restore or rename it first.');
  $roleId=(int)$role['id'];
 }
 $before=array_column(DB::all('SELECT p.`key` FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?',[$roleId]),'key');
 DB::run('DELETE FROM role_permissions WHERE role_id=?',[$roleId]);
 foreach($perms as $p) DB::insert('role_permissions',['role_id'=>$roleId,'permission_id'=>$p['id'],'scope'=>'all']);
 $after=array_column($perms,'key');
 $added=array_values(array_diff($after,$before)); $removed=array_values(array_diff($before,$after));
 if($added||$removed) Audit::log('role',$roleId,'permissions_changed',$removed?:null,$added?:null);

 $u=DB::one('SELECT * FROM users WHERE username=?',[$username]);
 if(!$u){
  $data=['name'=>'Phases 1–3 Manager','username'=>$username,'email'=>$email,'job_title'=>'Phases 1–3 Manager','role_id'=>$roleId,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'must_change_password'=>0,'is_active'=>1,'created_by'=>$admin];
  $id=DB::insert('users',$data); unset($data['password_hash']); Audit::created('user',$id,$data);
 }else{
  if($u['deleted_at']||!$u['is_active']||(int)$u['role_id']!==$roleId) throw new RuntimeException('Existing account differs; review '.$username);
  $id=(int)$u['id'];
 }
 UserRepository::reindex($id);
 echo count($perms)." permissions granted (all scope).\n$email | username $username | password $password\n";
});
