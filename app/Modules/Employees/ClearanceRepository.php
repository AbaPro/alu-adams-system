<?php
declare(strict_types=1);
namespace App\Modules\Employees;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Notify,Numbering,Permission,Search,Validator};
use App\Modules\WorkOrders\WorkOrderRepository as W;
final class ClearanceRepository
{
 public const PREFIX='hr.resignations.';
 public const FROM='resignations c JOIN employees r ON r.id=c.employee_id';
 public static function scope(string $verb='view'): array {
  [$q,$p]=self::permissionScope('view');[$a,$b]=self::permissionScope($verb);
  return ["r.deleted_at IS NULL AND c.deleted_at IS NULL AND ($q) AND ($a)",[...$p,...$b]];
 }
 private static function permissionScope(string $verb): array {
  $key=self::PREFIX.$verb;if(Permission::scope($key)==='assigned')return ['(r.user_id=? OR r.manager_user_id=?)',[Auth::id(),Auth::id()]];return Permission::scopeSql($key,['owner'=>'r.user_id','department'=>'r.department_id']);
 }
 public static function find(int $id,string $verb='view',bool $lock=false): ?array {[$q,$p]=self::scope($verb);return DB::one('SELECT c.*,r.user_id,r.department_id,r.manager_user_id FROM '.self::FROM." WHERE c.id=? AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);}
 public static function forEmployee(int $eid): ?array {[$q,$p]=self::scope();return DB::one('SELECT c.id,c.number,c.status FROM '.self::FROM.' WHERE c.employee_id=? AND ('.$q.')',[$eid,...$p]);}
 public static function canWithdraw(array $c): bool {return Permission::isSuper()||(int)DB::value('SELECT requested_by FROM approvals WHERE id=?',[$c['approval_id']])===Auth::id();}
 public static function documents(): bool {return Permission::scope(self::PREFIX.'documents')==='all';}
 /** Global user anchor shared with every writer of linked obligations. Caller owns a transaction. */
 public static function lockUser(?int $uid,bool $newObligation=false): void {
  if(!$uid)return;
  DB::one('SELECT id FROM users WHERE id=? FOR UPDATE',[$uid])??throw new HttpException(409,'Linked account unavailable.');
  if($newObligation && DB::one("SELECT c.id FROM resignations c JOIN employees e ON e.id=c.employee_id WHERE e.user_id=? AND c.deleted_at IS NULL AND c.status IN ('pending','cleared') LIMIT 1 FOR UPDATE",[$uid]))throw new HttpException(409,'New obligations are blocked while clearance is awaiting approval or completed.');
 }
 public static function employeeGuard(int $eid): void {if(DB::value('SELECT id FROM resignations WHERE employee_id=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE',[$eid]))throw new HttpException(409,'Employment changes are frozen while a resignation exists. Withdraw and delete an unused draft first.');}
 private static function lock(int $id,string $verb): array {
  $c=self::find($id,$verb)??throw new HttpException(404,'Resignation unavailable.');self::lockUser($c['user_id']?(int)$c['user_id']:null);
  DB::one('SELECT id FROM employees WHERE id=? FOR UPDATE',[$c['employee_id']]);return self::find($id,$verb,true)??throw new HttpException(409,'Resignation changed.');
 }
 public static function fields(): array {return [
  'submitted_date'=>['label'=>'Resignation submitted date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],
  'last_working_day'=>['label'=>'Last working day','rules'=>'required|date','type'=>'date'],
  'resignation_reason'=>['label'=>'Resignation reason','rules'=>'required|string|max:5000','textarea'=>true]
 ];}
 public static function save(int $eid,array $in,string $reason,?int $id=null): int {W::reason($reason);if(!self::documents())throw new HttpException(403,'Resignation document access required.');return DB::transaction(function()use($eid,$in,$reason,$id){
  $verb=$id?'edit':'create';$r=EmployeeRepository::find($eid,self::PREFIX.$verb)??throw new HttpException(404,'Employee unavailable.');self::lockUser($r['user_id']?(int)$r['user_id']:null);$r=EmployeeRepository::find($eid,self::PREFIX.$verb,true);
  if(!$r||$r['status']!=='active')throw new HttpException(409,'Employee is not active.');$old=$id?self::find($id,'edit',true):null;
  if($id&&(!$old||(int)$old['employee_id']!==$eid||$old['status']!=='draft'))throw new HttpException(409,'Only own draft resignation terms can change.');
  if(!$id&&DB::value('SELECT id FROM resignations WHERE employee_id=? AND deleted_at IS NULL FOR UPDATE',[$eid]))throw new HttpException(409,'Employee already has a resignation.');
  [$d,$errors]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::fields()));if($errors)throw new HttpException(422,implode(' ',$errors));
  if($d['submitted_date']>date('Y-m-d')||$d['submitted_date']<$r['hire_date']||$d['last_working_day']<$d['submitted_date'])throw new HttpException(422,'Check resignation and employment dates.');W::reason($d['resignation_reason']);
  $d+=['finance_by'=>null,'finance_at'=>null,'finance_note'=>null];
  if($id){DB::update('resignations',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('resignation',$id,$old,$d,$reason);}
  else{$id=DB::insert('resignations',$d+['employee_id'=>$eid,'employee_code'=>$r['code'],'employee_name'=>$r['name'],'number'=>Numbering::next('resignation'),'created_by'=>Auth::id()]);Audit::created('resignation',$id,$d+['employee_id'=>$eid,'reason'=>$reason]);}
  self::find($id,$verb)??throw new HttpException(403,'Resignation outside view/write scope.');self::reindex($id);return $id;
 });}
 /** No scoped subset may claim a global clearance. Counts only; never expose source amounts or identities. */
 public static function checks(array $c,bool $lock=false): array {
  $uid=$c['user_id'];$out=['advances'=>0,'assets'=>0,'transfers'=>0];if(!$uid)return $out;$suffix=$lock?' FOR UPDATE':'';
  $adv=DB::all("SELECT id,amount,status FROM custodies WHERE (user_id=? OR party_id IN(SELECT fp.id FROM finance_parties fp JOIN employees fe ON fe.id=fp.employee_id WHERE fe.user_id=?)) AND deleted_at IS NULL".$suffix,[$uid,$uid]);
  foreach($adv as $r){if($r['status']==='cancelled')continue;
   $children=DB::all('SELECT kind,amount,status,pending_action FROM custody_settlements WHERE custody_id=? AND deleted_at IS NULL'.$suffix,[$r['id']]);$settled='0.00';$pending=false;
   foreach($children as $s){if($s['status']==='posted')$settled=bcadd($settled,$s['amount'],2);if($s['status']==='pending'||$s['pending_action'])$pending=true;}
   if(in_array($r['status'],['draft','pending'],true)||$pending||bccomp($r['amount'],$settled,2)!==0)$out['advances']++;
  }
  $out['assets']=count(DB::all('SELECT id FROM assets WHERE custodian_user_id=? AND deleted_at IS NULL'.$suffix,[$uid]));
  // Beneficiary user identities become immutable once any transfer history exists.
  $out['transfers']=count(DB::all("SELECT t.id FROM transfers t JOIN beneficiaries b ON b.id=t.beneficiary_id WHERE b.user_id=? AND t.deleted_at IS NULL AND t.status IN ('draft','pending')".$suffix,[$uid]));return $out;
 }
 private static function signedPaper(string $entity,int $id): bool {return (bool)DB::one("SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND category='scan' AND deleted_at IS NULL LIMIT 1 FOR UPDATE",[$entity,$id]);}
 private static function ready(array $c): void {
  if(array_sum(self::checks($c,true)))throw new HttpException(409,'Clear all outstanding advances, assigned assets and unposted linked transfers first.');
  if(!self::signedPaper('resignation',(int)$c['id'])||!self::signedPaper('resignation_clearance',(int)$c['id']))throw new HttpException(422,'Attach signed resignation and separate signed Finance clearance papers as Scanned paper.');
 }
 public static function attest(int $id,array $in,string $reason): void {W::reason($reason);if(!self::documents())throw new HttpException(403,'Document access required.');DB::transaction(function()use($id,$in,$reason){$c=self::lock($id,'finance');
  if($c['status']!=='draft'||$c['finance_by']||(int)$c['created_by']===Auth::id()||(int)$c['user_id']===Auth::id())throw new HttpException(409,'An independent Finance reviewer must clear a draft.');
  foreach(['custody_reviewed','assets_reviewed','cheques_reviewed','transfers_reviewed','settlement_reviewed'] as $key)if((string)($in[$key]??'')!=='1')throw new HttpException(422,'Confirm every manual clearance check.');
  $note=trim((string)($in['finance_note']??''));W::reason($note);if(mb_strlen($note)>5000)throw new HttpException(422,'Finance note is too long.');self::ready($c);
  $d=['finance_by'=>Auth::id(),'finance_at'=>date('Y-m-d H:i:s'),'finance_note'=>$note];DB::update('resignations',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('resignation',$id,$c,$d,$reason);
 });}
 public static function submit(int $id,string $reason): int {W::reason($reason);if(!self::documents())throw new HttpException(403,'Document access required.');return DB::transaction(function()use($id,$reason){$c=self::lock($id,'submit');if($c['status']!=='draft'||!$c['finance_by']||(int)$c['finance_by']===Auth::id()||(int)$c['user_id']===Auth::id())throw new HttpException(409,'A Finance-cleared draft must be submitted by another person.');self::ready($c);
  $ap=Approval::request('employee_resignation','resignation',$id,$c['number'],['url'=>route('employees.exit',['id'=>$id]),'reason'=>'Employee clearance requested.']);self::state($c,['status'=>'pending','approval_id'=>$ap],$reason);return $ap;
 });}
 public static function canAct(array $ap): bool {$c=self::find((int)$ap['entity_id'],'approve');return self::documents()&&$c&&(int)$c['user_id']!==Auth::id()&&(int)$c['finance_by']!==Auth::id();}
 public static function decide(array $ap,bool $yes): void {
  $c=self::lock((int)$ap['entity_id'],$yes?'approve':'view');if($ap['type']!=='employee_resignation'||$ap['entity_type']!=='resignation'||$c['status']!=='pending'||(int)$c['approval_id']!==(int)$ap['id'])throw new HttpException(409,'Clearance approval is stale.');
  if(!$yes){self::state($c,['status'=>'draft','finance_by'=>null,'finance_at'=>null,'finance_note'=>null],$ap['decision_note']??null);return;}
  if(!self::canAct($ap)||(int)$ap['requested_by']===Auth::id())throw new HttpException(403,'Independent HR approval required.');
  if($c['last_working_day']>date('Y-m-d'))throw new HttpException(409,'Final clearance cannot precede the last working day.');self::ready($c);
  $employee=DB::one('SELECT * FROM employees WHERE id=? FOR UPDATE',[$c['employee_id']]);if(!$employee||$employee['status']!=='active'||$employee['deleted_at'])throw new HttpException(409,'Employment changed.');
  if($c['user_id']){
   $u=DB::one('SELECT * FROM users WHERE id=? FOR UPDATE',[$c['user_id']]);
   // Never offboard a super account through HR: account administration must remove its full-access role first.
   if(DB::value('SELECT is_super FROM roles WHERE id=?',[$u['role_id']]))throw new HttpException(409,'Remove the linked account full-access role in Users before clearance.');
   $d=['is_active'=>0,'session_version'=>(int)$u['session_version']+1,'updated_by'=>Auth::id()];DB::update('users',$d,'id=?',[$u['id']]);Audit::updated('user',(int)$u['id'],['is_active'=>$u['is_active'],'session_version'=>$u['session_version']],$d,'Employee clearance '.$c['number']);\App\Modules\Users\UserRepository::reindex((int)$u['id']);
  }
  DB::update('employees',['status'=>'resigned','updated_by'=>Auth::id()],'id=?',[$c['employee_id']]);Audit::updated('employee',(int)$c['employee_id'],['status'=>$employee['status']],['status'=>'resigned'],'Clearance '.$c['number']);
  self::state($c,['status'=>'cleared','cleared_by'=>Auth::id(),'cleared_at'=>date('Y-m-d H:i:s')],$ap['decision_note']??null);
 }
 private static function state(array $c,array $d,?string $reason=null): void {DB::update('resignations',$d+['updated_by'=>Auth::id()],'id=?',[$c['id']]);Audit::updated('resignation',(int)$c['id'],$c,$d,$reason);self::reindex((int)$c['id']);}
 public static function cancel(int $id,string $reason): void {W::reason($reason);$c=self::find($id,'submit')??throw new HttpException(404,'Resignation unavailable.');Approval::cancel((int)$c['approval_id'],$reason);}
 public static function delete(int $id,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$reason){$c=self::lock($id,'delete');if($c['status']!=='draft'||$c['approval_id']||$c['finance_by'])throw new HttpException(409,'Reviewed resignations must be retained.');DB::update('resignations',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]);Audit::deleted('resignation',$id,$c,$reason);Search::remove('resignation',$id);});}
 public static function fileExists(string $entity,int $id): bool {return self::documents()&&self::find($id)!==null;}
 public static function editableFiles(string $entity,int $id): bool {$c=self::find($id,$entity==='resignation'?'edit':'finance');return self::fileExists($entity,$id)&&$c&&$c['status']==='draft'&&!$c['finance_by'];}
 public static function lockFiles(string $entity,int $id): void {$c=self::lock($id,$entity==='resignation'?'edit':'finance');if(!self::documents()||$c['status']!=='draft'||$c['finance_by'])throw new HttpException(409,'Clearance papers are restricted or frozen.');}
 public static function redact(array $d): array {foreach($d as $k=>&$v){if(in_array($k,['finance_note','resignation_reason'],true)&&!self::documents())$v=t('Restricted');elseif(is_array($v))$v=self::redact($v);}return $d;}
 private static function searchRow(array $r): array {return [(int)$r['id'],$r['number'],$r['employee_code'].' · '.$r['employee_name'],$r['status'],route('employees.exit',['id'=>$r['id']]),self::PREFIX.'view'];}
 public static function reindex(int $id): void {$r=DB::one('SELECT * FROM resignations WHERE id=? AND deleted_at IS NULL',[$id]);if($r)Search::index('resignation',...self::searchRow($r));}
 public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT * FROM resignations WHERE deleted_at IS NULL'));}
 public static function searchVisibility(): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT c.id FROM '.self::FROM.' WHERE '.$q.')',$p];}
 public static function deadlineRows(): array {[$q,$p]=self::scope();return array_map(fn($c)=>['key'=>'resignation:'.$c['id'],'title'=>t('Incomplete employee clearance').' · '.$c['number'],'date'=>$c['last_working_day'],'status'=>t(ucfirst($c['status'])),'url'=>route('employees.exit',['id'=>$c['id']])],DB::all('SELECT c.id,c.number,c.last_working_day,c.status FROM '.self::FROM." WHERE ($q) AND c.status<>'cleared' AND c.last_working_day<=?",[...$p,date('Y-m-d',strtotime('+14 days'))]));}
 public static function alarmItems(): array {
  $items=[];foreach(DB::all('SELECT c.*,r.user_id,r.manager_user_id,r.department_id FROM '.self::FROM." WHERE c.deleted_at IS NULL AND r.deleted_at IS NULL AND c.status<>'cleared' AND c.last_working_day<=?",[date('Y-m-d',strtotime('+7 days'))]) as $c){
   $to=[];foreach(Notify::usersWithPermission(self::PREFIX.'view') as $uid){
    $u=DB::one('SELECT u.*,r.is_super FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',[$uid]);$key=self::PREFIX.'view';
    $s=DB::value("SELECT COALESCE((SELECT up.scope FROM user_permissions up JOIN permissions p ON p.id=up.permission_id WHERE up.user_id=? AND p.`key`=? AND up.effect='grant' AND (up.expires_at IS NULL OR up.expires_at>NOW()) LIMIT 1),(SELECT rp.scope FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.`key`=? LIMIT 1))",[$uid,$key,$u['role_id'],$key]);
    if($u['is_super']||$s==='all'||($s==='own'&&(int)$c['user_id']===$uid)||($s==='assigned'&&in_array($uid,[(int)$c['user_id'],(int)$c['manager_user_id']],true))||($s==='department'&&!empty($u['department_id'])&&(int)$c['department_id']===(int)$u['department_id']))$to[]=$uid;
   }
   if($to)$items[]=['key'=>$c['id'].':'.implode('-',$to),'title'=>t('Incomplete employee clearance').' · '.$c['number'],'body'=>$c['last_working_day'],'severity'=>'warning','recipients'=>$to,'url'=>route('employees.exit',['id'=>$c['id']]),'entity_type'=>'resignation','entity_id'=>(int)$c['id']];
  }return $items;
 }
}
