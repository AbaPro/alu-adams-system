<?php
declare(strict_types=1);
namespace App\Modules\Guarantees;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Notify,Numbering,Permission,Validator};
use App\Modules\Finance\{AccountRepository as A,BankRepository as B};
/**
 * Letters of guarantee requested from a bank before asking a client for payment. The bank holds a cash
 * margin (a changeable % of the amount) and charges commission; both leave the chosen bank account through
 * the account ledger only on second-person Finance approval. Amendments, extensions and the release are
 * reasoned change records with their own approval, so the full history stays visible.
 */
final class GuaranteeRepository
{
 public const PREFIX='finance.guarantees.';
 public const TYPES=['bid'=>'Bid (initial) guarantee','advance_payment'=>'Advance payment guarantee','performance'=>'Performance (final) guarantee','retention'=>'Retention release guarantee','other'=>'Other guarantee'];
 public const STATES=['draft'=>'Draft','pending'=>'Pending approval','active'=>'Active','released'=>'Released'];
 public const CHANGES=['amend'=>'Amendment or extension','release'=>'Release (returned to the bank)'];
 private const FROM='letters_of_guarantee g JOIN banks b ON b.id=g.bank_id JOIN finance_accounts a ON a.id=g.account_id LEFT JOIN projects p ON p.id=g.project_id LEFT JOIN clients c ON c.id=g.client_id';

 public static function scope(string $permission=self::PREFIX.'view'): array {return Permission::scopeSql($permission,['owner'=>'g.created_by']);}
 public static function find(int $id,string $permission=self::PREFIX.'view',bool $lock=false): ?array {[$q,$p]=self::scope($permission);return DB::one('SELECT g.*,b.name AS bank,a.code AS account_code,a.name AS account_name,p.code AS project_code,p.name AS project_name,c.name AS client_name FROM '.self::FROM." WHERE g.id=? AND g.deleted_at IS NULL AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);}
 private static function raw(int $id): ?array {return DB::one('SELECT * FROM letters_of_guarantee WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]);}
 public static function changes(int $id): array {return DB::all('SELECT x.*,u.name AS requester FROM guarantee_changes x LEFT JOIN users u ON u.id=x.created_by WHERE x.guarantee_id=? ORDER BY x.id',[$id]);}
 public static function margin(string $amount,string $pct): string {return bcadd(bcdiv(bcmul($amount,$pct,6),'100',6),'0.005',2);}
 public static function fields(): array {
  $accounts=array_column(DB::all("SELECT a.id,CONCAT(a.code,' · ',a.name,' · ',a.currency) AS label FROM finance_accounts a WHERE a.kind='bank' AND a.is_active=1 AND a.deleted_at IS NULL ORDER BY a.code"),'label','id');
  return ['type'=>['label'=>'Guarantee type','rules'=>'required|in:'.implode(',',array_keys(self::TYPES)),'options'=>self::TYPES],'bank_id'=>['label'=>'Issuing bank','rules'=>'required|int','options'=>B::options()],'account_id'=>['label'=>'Bank account charged for margin and commission','rules'=>'required|int','options'=>$accounts],'beneficiary'=>['label'=>'Beneficiary (as written on the letter)','rules'=>'required|string|max:190'],'client_id'=>['label'=>'Client (optional)','rules'=>'nullable|int','options'=>array_column(DB::all('SELECT id,name FROM clients WHERE deleted_at IS NULL ORDER BY name'),'name','id')],'project_id'=>['label'=>'Project (optional)','rules'=>'nullable|int','options'=>array_column(DB::all("SELECT id,CONCAT(code,' · ',name) AS label FROM projects WHERE deleted_at IS NULL ORDER BY code"),'label','id')],'contract_id'=>['label'=>'Contract (optional; must belong to the project)','rules'=>'nullable|int','options'=>array_column(DB::all("SELECT c.id,CONCAT(p.code,' · ',c.number) AS label FROM contracts c JOIN projects p ON p.id=c.project_id WHERE c.deleted_at IS NULL ORDER BY p.code"),'label','id')],'bank_reference'=>['label'=>'Bank letter number','rules'=>'nullable|string|max:100'],'amount'=>['label'=>'Guarantee amount','rules'=>'required|decimal','type'=>'number','step'=>'0.01','min'=>'0.01'],'margin_pct'=>['label'=>'Bank cash margin (%)','rules'=>'required|decimal','type'=>'number','step'=>'0.01','min'=>0,'max'=>100,'default'=>setting('guarantees.default_margin_pct','10')],'commission'=>['label'=>'Bank commission and fees','rules'=>'nullable|decimal','type'=>'number','step'=>'0.01','min'=>0,'default'=>'0.00'],'requested_at'=>['label'=>'Request date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'issue_date'=>['label'=>'Issue date (when the bank issued it)','rules'=>'nullable|date','type'=>'date'],'expiry_date'=>['label'=>'Expiry date','rules'=>'required|date','type'=>'date'],'purpose'=>['label'=>'Purpose','rules'=>'required|string|max:1000','textarea'=>true]];
 }
 private static function input(array $in): array {
  foreach(['status','number','currency','margin_amount','approval_id','activated_at','released_at'] as $k)if(array_key_exists($k,$in))throw new HttpException(422,'Calculated and workflow fields cannot be supplied.');
  [$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::fields()));if($e)throw new HttpException(422,implode(' ',$e));A::reason($d['purpose']);
  $d['amount']=A::money($d['amount']);$d['margin_pct']=A::money($d['margin_pct']);$d['commission']=A::money($d['commission']??'0');
  if(bccomp($d['amount'],'0',2)<=0)throw new HttpException(422,'Guarantee amount must be positive.');if(bccomp($d['margin_pct'],'100',2)>0)throw new HttpException(422,'Margin cannot exceed 100%.');
  if($d['expiry_date']<=($d['issue_date']?:$d['requested_at']))throw new HttpException(422,'Expiry must follow the issue or request date.');if($d['requested_at']>date('Y-m-d'))throw new HttpException(422,'Future request dates are not allowed.');
  B::active((int)$d['bank_id']);$a=A::find((int)$d['account_id'],self::PREFIX.'create')??throw new HttpException(404,'Bank account outside your scope.');if($a['kind']!=='bank' || (int)$a['bank_id']!==(int)$d['bank_id'])throw new HttpException(422,'Choose an account at the issuing bank.');$d['currency']=$a['currency'];
  if($d['contract_id']){$c=DB::one('SELECT project_id FROM contracts WHERE id=? AND deleted_at IS NULL',[$d['contract_id']])??throw new HttpException(422,'Contract unavailable.');if(!$d['project_id'])$d['project_id']=$c['project_id'];if((int)$c['project_id']!==(int)$d['project_id'])throw new HttpException(422,'Contract and project differ.');}
  if($d['project_id'] && !$d['client_id'])$d['client_id']=DB::value('SELECT client_id FROM projects WHERE id=?',[$d['project_id']])?:null;
  $d['margin_amount']=self::margin($d['amount'],$d['margin_pct']);return $d;
 }
 public static function save(array $in,?int $id=null,string $reason=''): int {return DB::transaction(function()use($in,$id,$reason){
  if(!can(self::PREFIX.($id?'edit':'create')))throw new HttpException(403,'Guarantee permission required.');$old=$id?self::find($id,self::PREFIX.'edit',true):null;if($id && !$old)throw new HttpException(404,'Guarantee unavailable.');if($old && $old['status']!=='draft')throw new HttpException(409,'Submitted guarantees change only through an approved amendment.');if($old)A::reason($reason);
  $d=self::input($in);if(!$id){$id=DB::insert('letters_of_guarantee',$d+['number'=>Numbering::next('letter_of_guarantee'),'created_by'=>Auth::id()]);Audit::created('letter_of_guarantee',$id,$d);}else{DB::update('letters_of_guarantee',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('letter_of_guarantee',$id,$old,$d,$reason);}return $id;});}
 public static function editable(int $id): bool {$r=self::find($id,self::PREFIX.'edit');return $r && $r['status']==='draft';}
 /** Papers stay addable while active (amendment letters); they lock while an approval is pending. */
 public static function canDocuments(int $id): bool {$r=self::find($id,self::PREFIX.'edit');return $r && in_array($r['status'],['draft','active'],true) && !DB::value("SELECT id FROM guarantee_changes WHERE guarantee_id=? AND status='pending'",[$id]);}
 public static function lockDocuments(int $id): void {$r=self::find($id,self::PREFIX.'edit',true)??throw new HttpException(404,'Guarantee unavailable.');if(!self::canDocuments($id))throw new HttpException(409,'Papers are locked while an approval is pending or after release.');}
 private static function papers(int $id): int {$n=(int)DB::value("SELECT MAX(id) FROM attachments WHERE entity_type='letter_of_guarantee' AND entity_id=? AND deleted_at IS NULL",[$id]);if(!$n && (bool)setting('guarantees.require_papers',true))throw new HttpException(422,'Attach the bank letter or request before asking for approval.');return $n;}

 public static function submit(int $id): int {return DB::transaction(function()use($id){
  $r=self::find($id,self::PREFIX.'submit',true)??throw new HttpException(404,'Guarantee unavailable.');if($r['status']!=='draft')throw new HttpException(409,'Guarantee already submitted.');self::papers($id);
  $a=A::usable((int)$r['account_id'],self::PREFIX.'submit');if(bccomp($a['balance'],bcadd($r['margin_amount'],$r['commission'],2),2)<0)throw new HttpException(409,'The bank account cannot cover the margin and commission.');
  $approval=Approval::request('guarantee_activation','letter_of_guarantee',$id,$r['number'],['amount'=>$r['amount'],'url'=>route('guarantees.show',['id'=>$id]),'reason'=>$r['purpose'],'payload'=>['type'=>$r['type'],'bank'=>$r['bank'],'amount'=>$r['amount'],'margin'=>$r['margin_amount'],'commission'=>$r['commission'],'expiry'=>$r['expiry_date']]]);
  self::state($r,['status'=>'pending','approval_id'=>$approval]);return $approval;});}
 /** Account first, then guarantee: same lock order as every other bank posting. */
 public static function decide(array $approval,bool $approved): void {
  $accountId=(int)DB::value('SELECT account_id FROM letters_of_guarantee WHERE id=?',[$approval['entity_id']]);$a=$approved?A::usable($accountId,self::PREFIX.'approve'):null;
  $r=self::raw((int)$approval['entity_id'])??throw new HttpException(404,'Guarantee unavailable.');if($r['status']!=='pending' || (int)$r['approval_id']!==(int)$approval['id'])throw new HttpException(409,'Guarantee approval is stale.');
  if(!$approved){self::state($r,['status'=>'draft'],$approval['decision_note']??null);return;}
  $date=$r['issue_date']?:date('Y-m-d');
  if(bccomp($r['margin_amount'],'0',2)>0)A::append($a,['date'=>$date,'direction'=>'debit','amount'=>$r['margin_amount'],'source_type'=>'lg_margin','source_id'=>$r['id'],'source_line'=>0,'description'=>$r['number'].' · '.t('Guarantee cash margin')]);
  if(bccomp($r['commission'],'0',2)>0)A::append(A::usable($accountId,self::PREFIX.'approve'),['date'=>$date,'direction'=>'debit','amount'=>$r['commission'],'source_type'=>'lg_commission','source_id'=>$r['id'],'source_line'=>0,'description'=>$r['number'].' · '.t('Guarantee bank commission')]);
  self::state($r,['status'=>'active','issue_date'=>$date,'activated_at'=>date('Y-m-d H:i:s')],$approval['decision_note']??null);
 }
 public static function changeFields(): array {return ['kind'=>['label'=>'Change type','rules'=>'required|in:amend,release','options'=>self::CHANGES],'date'=>['label'=>'Bank document date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'new_amount'=>['label'=>'New guarantee amount (amendments; empty keeps it)','rules'=>'nullable|decimal','type'=>'number','step'=>'0.01','min'=>'0.01'],'new_expiry'=>['label'=>'New expiry date (extensions; empty keeps it)','rules'=>'nullable|date','type'=>'date'],'new_margin_pct'=>['label'=>'New bank margin % (empty keeps it)','rules'=>'nullable|decimal','type'=>'number','step'=>'0.01','min'=>0,'max'=>100],'commission'=>['label'=>'Bank commission for this change','rules'=>'nullable|decimal','type'=>'number','step'=>'0.01','min'=>0,'default'=>'0.00'],'bank_reference'=>['label'=>'Bank amendment or release letter number','rules'=>'nullable|string|max:100'],'reason'=>['label'=>'Reason for the change','rules'=>'required|string|max:1000','textarea'=>true]];}
 public static function requestChange(int $id,array $in): int {return DB::transaction(function()use($id,$in){
  if(!can(self::PREFIX.'amend'))throw new HttpException(403,'Amendment permission required.');[$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::changeFields()));if($e)throw new HttpException(422,implode(' ',$e));A::reason($d['reason']);
  $accountId=(int)DB::value('SELECT account_id FROM letters_of_guarantee WHERE id=?',[$id]);A::usable($accountId,self::PREFIX.'amend');
  $r=self::find($id,self::PREFIX.'amend',true)??throw new HttpException(404,'Guarantee unavailable.');if($r['status']!=='active')throw new HttpException(409,'Only active guarantees can change.');if(DB::value("SELECT id FROM guarantee_changes WHERE guarantee_id=? AND status='pending' FOR UPDATE",[$id]))throw new HttpException(409,'Another change is awaiting approval.');
  if($d['date']>date('Y-m-d'))throw new HttpException(422,'Future document dates are not allowed.');$d['commission']=A::money($d['commission']??'0');
  if($d['kind']==='release'){if($d['new_amount'] || $d['new_expiry'] || $d['new_margin_pct']!==null)throw new HttpException(422,'A release changes no terms.');$delta=bcmul($r['margin_amount'],'-1',2);}
  else{if(!$d['new_amount'] && !$d['new_expiry'] && $d['new_margin_pct']===null && !$d['bank_reference'] && bccomp($d['commission'],'0',2)===0)throw new HttpException(422,'Enter at least one change.');$amount=$d['new_amount']?A::money($d['new_amount']):$r['amount'];$pct=$d['new_margin_pct']!==null?A::money($d['new_margin_pct']):$r['margin_pct'];if(bccomp($pct,'100',2)>0)throw new HttpException(422,'Margin cannot exceed 100%.');if($d['new_expiry'] && $d['new_expiry']<=$r['issue_date'])throw new HttpException(422,'Expiry must follow the issue date.');$delta=bcsub(self::margin($amount,$pct),$r['margin_amount'],2);$d['new_amount']=$d['new_amount']?$amount:null;$d['new_margin_pct']=$d['new_margin_pct']!==null?$pct:null;}
  self::papers($id);$before=array_intersect_key($r,array_flip(['amount','margin_pct','margin_amount','expiry_date','bank_reference','status']));
  $cid=DB::insert('guarantee_changes',$d+['guarantee_id'=>$id,'before_json'=>json_encode($before),'margin_delta'=>$delta,'created_by'=>Auth::id()]);Audit::created('guarantee_change',$cid,$d+['guarantee_id'=>$id,'margin_delta'=>$delta]);
  $approval=Approval::request('guarantee_change','guarantee_change',$cid,$r['number'].' · '.t(self::CHANGES[$d['kind']]),['amount'=>$d['new_amount']??$r['amount'],'url'=>route('guarantees.show',['id'=>$id]),'reason'=>$d['reason'],'payload'=>['kind'=>$d['kind'],'margin_delta'=>$delta,'new_expiry'=>$d['new_expiry']]]);
  DB::update('guarantee_changes',['approval_id'=>$approval],'id=?',[$cid]);return $approval;});}
 public static function decideChange(array $approval,bool $approved): void {
  $x=DB::one('SELECT * FROM guarantee_changes WHERE id=? FOR UPDATE',[$approval['entity_id']])??throw new HttpException(404,'Change unavailable.');$accountId=(int)DB::value('SELECT account_id FROM letters_of_guarantee WHERE id=?',[$x['guarantee_id']]);
  $a=$approved?A::usable($accountId,self::PREFIX.'approve'):null;$r=self::raw((int)$x['guarantee_id'])??throw new HttpException(404,'Guarantee unavailable.');
  if($x['status']!=='pending' || (int)$x['approval_id']!==(int)$approval['id'] || $r['status']!=='active')throw new HttpException(409,'Guarantee change approval is stale.');
  if(!$approved){DB::update('guarantee_changes',['status'=>'rejected','decided_at'=>date('Y-m-d H:i:s')],'id=?',[$x['id']]);Audit::updated('guarantee_change',(int)$x['id'],$x,['status'=>'rejected'],$approval['decision_note']??null);return;}
  $before=json_decode((string)$x['before_json'],true)?:[];if(($before['margin_amount']??null)!==$r['margin_amount'] || ($before['expiry_date']??null)!==$r['expiry_date'] || ($before['amount']??null)!==$r['amount'])throw new HttpException(409,'The guarantee changed after this request; submit a new change.');
  $delta=$x['margin_delta'];$line=(int)$x['id'];
  if(bccomp($delta,'0',2)>0)A::append($a,['date'=>$x['date'],'direction'=>'debit','amount'=>$delta,'source_type'=>'lg_margin','source_id'=>$r['id'],'source_line'=>$line,'description'=>$r['number'].' · '.t('Guarantee margin increase')]);
  if(bccomp($delta,'0',2)<0)A::append($a,['date'=>$x['date'],'direction'=>'credit','amount'=>bcmul($delta,'-1',2),'source_type'=>'lg_margin_release','source_id'=>$r['id'],'source_line'=>$line,'description'=>$r['number'].' · '.t($x['kind']==='release'?'Guarantee margin returned':'Guarantee margin decrease')]);
  if(bccomp($x['commission'],'0',2)>0)A::append(A::usable($accountId,self::PREFIX.'approve'),['date'=>$x['date'],'direction'=>'debit','amount'=>$x['commission'],'source_type'=>'lg_commission','source_id'=>$r['id'],'source_line'=>$line,'description'=>$r['number'].' · '.t('Guarantee bank commission')]);
  if($x['kind']==='release')$d=['status'=>'released','released_at'=>date('Y-m-d H:i:s')];
  else{$amount=$x['new_amount']??$r['amount'];$pct=$x['new_margin_pct']??$r['margin_pct'];$d=['amount'=>$amount,'margin_pct'=>$pct,'margin_amount'=>bcadd($r['margin_amount'],$delta,2),'commission'=>bcadd($r['commission'],$x['commission'],2)];if($x['new_expiry'])$d['expiry_date']=$x['new_expiry'];if($x['bank_reference'])$d['bank_reference']=$x['bank_reference'];}
  self::state($r,$d,$x['reason']);DB::update('guarantee_changes',['status'=>'approved','decided_at'=>date('Y-m-d H:i:s')],'id=?',[$x['id']]);Audit::updated('guarantee_change',(int)$x['id'],$x,['status'=>'approved'],$approval['decision_note']??null);
 }
 public static function delete(int $id,string $reason): void {A::reason($reason);DB::transaction(function()use($id,$reason){$r=self::find($id,self::PREFIX.'delete',true)??throw new HttpException(404,'Guarantee unavailable.');if($r['status']!=='draft' || $r['approval_id'])throw new HttpException(409,'Only never-reviewed drafts can be deleted.');self::state($r,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted('letter_of_guarantee',$id,$r,$reason);});}
 private static function state(array $r,array $d,?string $reason=null): void {DB::update('letters_of_guarantee',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]);Audit::updated('letter_of_guarantee',(int)$r['id'],$r,$d,$reason);}
 public static function changeVisible(int $changeId): bool {$g=DB::value('SELECT guarantee_id FROM guarantee_changes WHERE id=?',[$changeId]);return $g && self::find((int)$g)!==null;}
 public static function forProject(int $projectId): array {[$q,$p]=self::scope();return DB::all('SELECT g.id,g.number,g.type,g.status,g.amount,g.currency,g.expiry_date FROM '.self::FROM." WHERE g.project_id=? AND g.deleted_at IS NULL AND ($q) ORDER BY g.id",[$projectId,...$p]);}
 /** Active guarantees expiring within the reminder days, or already expired and not yet released. */
 public static function alarmItems(): array {
  $days=array_map('intval',(array)setting('alarms.reminder_days.guarantee_expiry',[30,14,7,1,0]));$max=$days?max($days):30;$out=[];
  foreach(DB::all("SELECT * FROM letters_of_guarantee WHERE deleted_at IS NULL AND status='active' AND expiry_date<=DATE_ADD(CURDATE(),INTERVAL ? DAY)",[$max]) as $r){
   $left=(int)floor((strtotime($r['expiry_date'])-strtotime(date('Y-m-d')))/86400);if($left>=0 && !in_array($left,$days,true) && $left>min($days?:[0]))continue;
   $to=[];foreach(Notify::usersWithPermission(self::PREFIX.'view') as $u)if(self::visibleTo($r,$u))$to[]=$u;if(!$to)continue;sort($to);
   $out[]=['key'=>'lg:'.$r['id'].':'.$r['expiry_date'].':'.($left<0?'expired':$left).':'.implode(',',$to),'severity'=>$left<=7?'critical':'warning','title'=>t($left<0?'Letter of guarantee expired':'Letter of guarantee expiring').': '.$r['number'],'body'=>$r['beneficiary'].' · '.$r['amount'].' '.$r['currency'].' · '.t('Expiry date').': '.$r['expiry_date'],'url'=>route('guarantees.show',['id'=>$r['id']]),'entity_type'=>'letter_of_guarantee','entity_id'=>(int)$r['id'],'recipients'=>$to];
  }
  return $out;
 }
 private static function visibleTo(array $r,int $u): bool {$scope=DB::value("SELECT COALESCE(up.scope,rp.scope) FROM users x JOIN permissions p ON p.`key`=? LEFT JOIN role_permissions rp ON rp.role_id=x.role_id AND rp.permission_id=p.id LEFT JOIN user_permissions up ON up.user_id=x.id AND up.permission_id=p.id AND up.effect='grant' AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE x.id=?",[self::PREFIX.'view',$u]);return !$scope || $scope==='all' || (int)$r['created_by']===$u;}
}
