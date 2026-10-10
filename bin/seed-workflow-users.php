<?php
declare(strict_types=1);
/** Local workflow testing accounts only. Run after install and seed-demo. */
require dirname(__DIR__).'/app/bootstrap.php';
use App\Core\{Audit,Auth,DB,Permission,Router};
use App\Modules\Projects\ProjectRepository;
use App\Modules\Users\UserRepository;
if (env('APP_ENV') === 'production') { fwrite(STDERR,"Workflow test accounts are disabled in production.\n"); exit(1); }
Router::load();
$admin=(int)DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1');
if (!$admin) throw new RuntimeException('Run install first.');
$_SESSION=['user_id'=>$admin];
$accounts=[
 'sales'=>'sales', 'estimation'=>'estimation', 'commercial'=>'commercial_director',
 'technical'=>'technical_office', 'technical-review'=>'technical_office',
 'operations'=>'operation_manager', 'procurement'=>'supply_chain_manager',
 'purchasing'=>'purchasing', 'warehouse'=>'storekeeper', 'production'=>'production_manager',
 'supervisor'=>'production_supervisor', 'project'=>'project_manager', 'site'=>'site_engineer',
 'accountant'=>'accountant', 'finance'=>'finance_manager', 'finance-review'=>'finance_manager', 'ceo'=>'ceo',
];
$password='Workflow#2026test';
DB::transaction(function()use($accounts,$password,$admin){
 foreach($accounts as $label=>$role){
  $username='wf.'.$label; $email=$username.'@aluadams.local';
  $r=DB::one('SELECT * FROM roles WHERE slug=? AND deleted_at IS NULL',[$role]);
  if(!$r) throw new RuntimeException('Missing role '.$role);
  $u=DB::one('SELECT * FROM users WHERE username=?',[$username]);
  if(!$u){
   $data=['name'=>'Workflow Test — '.ucwords(str_replace('-',' ',$label)), 'username'=>$username,'email'=>$email,'job_title'=>'Workflow testing: '.$r['name'],'role_id'=>$r['id'],'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'must_change_password'=>0,'is_active'=>1,'created_by'=>$admin];
   $id=DB::insert('users',$data); unset($data['password_hash']); Audit::created('user',$id,$data);
  }else{
   if($u['deleted_at']||!$u['is_active']||$u['email']!==$email||(int)$u['role_id']!==(int)$r['id']||!password_verify($password,$u['password_hash'])) throw new RuntimeException('Existing workflow account differs; review '.$username);
   $id=(int)$u['id'];
  }
  UserRepository::reindex($id);
  // Only the fictional training project; future test projects need explicit team membership.
  foreach(DB::all("SELECT p.id FROM projects p JOIN clients c ON c.id=p.client_id WHERE p.code='46' AND p.name='Capital Towers — Façade Package' AND c.name='Horizon Developments' AND p.deleted_at IS NULL") as $p){
   if(!DB::value('SELECT id FROM project_members WHERE project_id=? AND user_id=? AND deleted_at IS NULL',[$p['id'],$id])) ProjectRepository::saveChild((int)$p['id'],'members',['user_id'=>$id,'role_in_project'=>'Workflow test: '.$r['name']]);
  }
  echo $email.' | '.$r['name']."\n";
 }
});
echo "Workflow accounts ready. Password: $password\n";
