<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Approval,Audit,Auth,DB,HttpException,Numbering,Validator};
use App\Modules\Accounting\GlAccountRepository as G;
/**
 * Balanced journal entries. Manual entries: draft → second-person approval → posted, corrected only by an
 * approved reversal. Automatic entries are written once by AutoPostingRepository and never edited.
 */
final class JournalRepository
{
 public const PREFIX='gl.journals.';
 public const JOURNALS=['general'=>'Miscellaneous','opening'=>'Opening balances','cash'=>'Cash and treasury','bank'=>'Bank statements','petty_cash'=>'Petty cash','cheques'=>'Cheques','subcontractors'=>'Subcontractors','purchases'=>'Purchases','sales'=>'Sales','stock'=>'Inventory valuation'];
 public const MANUAL_JOURNALS=['general','opening'];
 public const PARTNERS=['vendor'=>'Vendor','client'=>'Client','employee'=>'Employee','party'=>'Finance party'];
 public const STATES=['draft'=>'Draft','pending'=>'Pending approval','posted'=>'Posted'];

 public static function journals(bool $manual=false): array {return array_column(DB::all('SELECT code,name FROM finance_journals WHERE deleted_at IS NULL AND is_active=1'.($manual?' AND allow_manual=1':'').' ORDER BY id'),'name','code');}
 public static function lockDate(): ?string {$d=trim((string)setting('gl.lock_date',''));return preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)?$d:null;}
 public static function assertOpenPeriod(string $date): void {$lock=self::lockDate();if($lock && $date<=$lock)throw new HttpException(409,'The period up to '.$lock.' is locked. Use a later date or ask Finance to move the lock date.');}
 public static function find(int $id,bool $lock=false): ?array {return DB::one('SELECT j.*,r.number AS reversal_of_number,b.number AS reversed_by_number FROM journal_entries j LEFT JOIN journal_entries r ON r.id=j.reversal_of_id LEFT JOIN journal_entries b ON b.id=j.reversed_by_id WHERE j.id=? AND j.deleted_at IS NULL'.($lock?' FOR UPDATE':''),[$id]);}
 public static function lines(int $id): array {return DB::all("SELECT l.*,g.code AS account_code,g.name AS account_name,an.code AS analytic_code,p.code AS project_code,d.name AS department,CASE l.partner_type WHEN 'vendor' THEN v.name WHEN 'client' THEN c.name WHEN 'employee' THEN u.name WHEN 'party' THEN fp.name END AS partner_name FROM journal_lines l JOIN gl_accounts g ON g.id=l.gl_account_id LEFT JOIN projects p ON p.id=l.project_id LEFT JOIN departments d ON d.id=l.department_id LEFT JOIN vendors v ON l.partner_type='vendor' AND v.id=l.partner_id LEFT JOIN clients c ON l.partner_type='client' AND c.id=l.partner_id LEFT JOIN users u ON l.partner_type='employee' AND u.id=l.partner_id LEFT JOIN finance_parties fp ON l.partner_type='party' AND fp.id=l.partner_id LEFT JOIN analytic_accounts an ON an.id=l.analytic_account_id WHERE l.entry_id=? ORDER BY l.line_no",[$id]);}
 public static function fields(): array {return ['journal'=>['label'=>'Journal','rules'=>'required|in:'.implode(',',array_keys(self::journals(true))),'options'=>self::journals(true)],'date'=>['label'=>'Accounting date','rules'=>'required|date','type'=>'date','default'=>date('Y-m-d')],'reference'=>['label'=>'Reference (optional)','rules'=>'nullable|string|max:190'],'description'=>['label'=>'Description','rules'=>'required|string|max:1000','textarea'=>true]];}
 public static function partnerOptions(): array {$o=[];foreach(FinanceSetupRepository::options('parties') as $id=>$label)$o['party:'.$id]=t('Finance party').' · '.$label;foreach(DB::all('SELECT id,code,name FROM vendors WHERE deleted_at IS NULL ORDER BY name') as $r)$o['vendor:'.$r['id']]=t('Vendor').' · '.$r['name'];foreach(DB::all('SELECT id,code,name FROM clients WHERE deleted_at IS NULL ORDER BY name') as $r)$o['client:'.$r['id']]=t('Client').' · '.$r['name'];foreach(DB::all('SELECT id,name FROM users WHERE deleted_at IS NULL ORDER BY name') as $r)$o['employee:'.$r['id']]=t('Employee').' · '.$r['name'];return $o;}
 public static function projectOptions(): array {return array_column(DB::all("SELECT id,CONCAT(code,' · ',name) AS label FROM projects WHERE deleted_at IS NULL ORDER BY code"),'label','id');}
 public static function departmentOptions(): array {return array_column(DB::all('SELECT id,name FROM departments ORDER BY name'),'name','id');}

 /** Clean and validate lines; blank rows are dropped. Returns lines with line_no and the balanced total. */
 public static function normalize(array $rows,bool $manual): array {
  $out=[];$debit=$credit='0.00';$n=0;
  foreach(array_values($rows) as $i=>$r){$l=self::normalizeLine($r,$manual,$i+1);if(!$l)continue;$out[]=['line_no'=>++$n]+$l;$debit=bcadd($debit,$l['debit'],2);$credit=bcadd($credit,$l['credit'],2);}
  $memo=0;foreach($out as $l)if(DB::value('SELECT type FROM gl_accounts WHERE id=?',[$l['gl_account_id']])==='memo')$memo++;if($memo && $memo!==count($out))throw new HttpException(422,'Off-balance commitments must balance in a separate memo entry; do not mix them with financial accounts.');
  if(count($out)<2)throw new HttpException(422,'A journal entry needs at least two lines.');
  if(bccomp($debit,$credit,2)!==0)throw new HttpException(422,'Total debit '.$debit.' must equal total credit '.$credit.'.');
  if(bccomp($debit,'9999999999999.99',2)>0)throw new HttpException(422,'Entry total exceeds the supported amount.');
  return [$out,$debit];
 }
 /** One validated line, or null for a blank form row. */
 public static function normalizeLine(array $r,bool $manual,int $row=1): ?array {
  $blank=true;foreach(['gl_account_id','debit','credit','description','partner','partner_type','project_id','department_id','analytic_account_id'] as $k){$v=trim((string)($r[$k]??''));if($v==='')continue;if(in_array($k,['debit','credit'],true)){$n=Validator::normalizeNumber($v);if(is_numeric($n) && (float)$n==0.0)continue;}$blank=false;}if($blank)return null;
  $account=DB::one('SELECT * FROM gl_accounts WHERE id=? AND deleted_at IS NULL',[(int)($r['gl_account_id']??0)])??throw new HttpException(422,"Line $row: choose an account.");
  if(!$account['is_active'])throw new HttpException(422,"Line $row: account {$account['code']} is inactive.");if($manual && !$account['allow_manual'])throw new HttpException(422,"Line $row: account {$account['code']} does not accept manual lines.");
  $d=G::money($r['debit']??'0');$c=G::money($r['credit']??'0');if((bccomp($d,'0',2)>0)===(bccomp($c,'0',2)>0))throw new HttpException(422,"Line $row: enter either a debit or a credit greater than zero.");
  $partner=trim((string)($r['partner']??''));if($partner===''){$type=$r['partner_type']??null;$pid=isset($r['partner_id'])?(int)$r['partner_id']:null;}else{[$type,$pid]=array_pad(explode(':',$partner,2),2,null);$pid=(int)$pid;}
  if($type!==null && $type!==''){if(!isset(self::PARTNERS[$type]))throw new HttpException(422,"Line $row: unknown partner type.");$table=['vendor'=>'vendors','client'=>'clients','employee'=>'users','party'=>'finance_parties'][$type];if(!DB::value("SELECT id FROM $table WHERE id=? AND deleted_at IS NULL",[$pid]))throw new HttpException(422,"Line $row: partner unavailable.");}else{$type=null;$pid=null;}
  $project=(int)($r['project_id']??0)?:null;if($project && !DB::value('SELECT id FROM projects WHERE id=? AND deleted_at IS NULL',[$project]))throw new HttpException(422,"Line $row: project unavailable.");
  $department=(int)($r['department_id']??0)?:null;if($department && !DB::value('SELECT id FROM departments WHERE id=?',[$department]))throw new HttpException(422,"Line $row: department unavailable.");
  $analytic=(int)($r['analytic_account_id']??0)?:null;
  if(!$analytic && ($project || $department)){$candidates=DB::all('SELECT id FROM analytic_accounts WHERE is_active=1 AND deleted_at IS NULL AND '.($project?'project_id=?':'department_id=?'),[$project?:$department]);if(count($candidates)===1)$analytic=(int)$candidates[0]['id'];}
  if($analytic){$an=FinanceSetupRepository::find('analytics',$analytic)??throw new HttpException(422,"Line $row: analytic account unavailable.");if(!$an['is_active'])throw new HttpException(422,"Line $row: analytic account is inactive.");foreach(['project_id'=>&$project,'department_id'=>&$department] as $key=>&$value){if($an[$key]){if($value && $value!=(int)$an[$key])throw new HttpException(422,"Line $row: analytic allocation conflicts with its linked project or department.");$value=(int)$an[$key];}}unset($value);}
  $hasAnalytic=$analytic || $project || $department;
  foreach(['partner_policy'=>$pid!==null,'analytic_policy'=>(bool)$hasAnalytic] as $policy=>$present){if(($account[$policy]??'optional')==='required' && !$present)throw new HttpException(422,"Line $row: {$account['code']} requires ".($policy==='partner_policy'?'a partner.':'a cost allocation.'));if(($account[$policy]??'optional')==='forbidden' && $present)throw new HttpException(422,"Line $row: {$account['code']} does not allow ".($policy==='partner_policy'?'a partner.':'a cost allocation.'));}
  $desc=trim((string)($r['description']??''));if(mb_strlen($desc)>500)throw new HttpException(422,"Line $row: description is too long.");
  return ['gl_account_id'=>(int)$account['id'],'description'=>$desc===''?null:$desc,'debit'=>$d,'credit'=>$c,'partner_type'=>$type,'partner_id'=>$pid,'project_id'=>$project,'department_id'=>$department,'analytic_account_id'=>$analytic];
 }
 public static function draftByNumber(string $number): ?array {return DB::one("SELECT * FROM journal_entries WHERE number=? AND status='draft' AND origin='manual' AND deleted_at IS NULL",[$number]);}
 public static function partnerByCode(string $type,string $code): ?int {$id=match($type){'vendor'=>DB::value('SELECT id FROM vendors WHERE code=? AND deleted_at IS NULL',[$code]),'client'=>DB::value('SELECT id FROM clients WHERE code=? AND deleted_at IS NULL',[$code]),'employee'=>DB::value('SELECT id FROM users WHERE username=? AND deleted_at IS NULL',[$code]),'party'=>DB::value('SELECT id FROM finance_parties WHERE code=? AND deleted_at IS NULL',[$code]),default=>null};return $id?(int)$id:null;}
 public static function projectByCode(string $code): ?int {$id=DB::value('SELECT id FROM projects WHERE code=? AND deleted_at IS NULL',[$code]);return $id?(int)$id:null;}
 public static function departmentByName(string $name): ?int {$id=DB::value('SELECT id FROM departments WHERE name=?',[$name]);return $id?(int)$id:null;}
 /** Import path: lines are validated one by one; the balance is checked at submission (large openings arrive in parts). */
 public static function replaceImportedLines(int $id,array $rows): void {
  if(!can(self::PREFIX.'import'))throw new HttpException(403,'Journal import permission required.');
  $e=self::find($id,true)??throw new HttpException(404,'Journal entry unavailable.');if($e['status']!=='draft' || $e['origin']!=='manual')throw new HttpException(409,'Only manual drafts accept imported lines.');
  $lines=[];$total='0.00';foreach(array_values($rows) as $i=>$r){$l=self::normalizeLine($r,true,$i+1)??throw new HttpException(422,'Line '.($i+1).' is empty.');$lines[]=['line_no'=>$i+1]+$l;$total=bcadd($total,$l['debit'],2);}
  DB::run('DELETE FROM journal_lines WHERE entry_id=?',[$id]);self::writeLines($id,$lines);DB::update('journal_entries',['total'=>$total,'updated_by'=>Auth::id()],'id=?',[$id]);
  Audit::updated('journal_entry',$id,['total'=>$e['total']],['total'=>$total,'lines'=>count($lines)],'Journal lines imported');
 }
 private static function header(array $in): array {[$d,$e]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::fields()));if($e)throw new HttpException(422,implode(' ',$e));if($d['date']>date('Y-m-d',strtotime('+1 year')))throw new HttpException(422,'Accounting date is too far in the future.');return $d;}
 private static function writeLines(int $id,array $lines): void {foreach($lines as $l)DB::insert('journal_lines',$l+['entry_id'=>$id]);}

 public static function save(array $in,array $rows,?int $id=null): int {return DB::transaction(function()use($in,$rows,$id){
  if(!can(self::PREFIX.($id?'edit':'create')))throw new HttpException(403,'Journal permission required.');
  foreach(['status','approval_id','posted_at','number','origin','source_type','source_id','total','reversal_of_id'] as $k)if(array_key_exists($k,$in))throw new HttpException(422,'Posting fields cannot be changed.');
  $old=$id?self::find($id,true):null;if($id && !$old)throw new HttpException(404,'Journal entry unavailable.');if($old && ($old['status']!=='draft' || $old['origin']!=='manual'))throw new HttpException(409,'Only manual drafts can be edited.');
  $d=self::header($in);if($old && $old['reversal_of_id'] && $d['journal']!==$old['journal'])throw new HttpException(409,'A reversal keeps the original journal.');
  [$lines,$total]=self::normalize($rows,true);$d['total']=$total;
  if(!$id){$id=DB::insert('journal_entries',$d+['number'=>Numbering::next('journal_entry'),'origin'=>'manual','currency'=>G::currency(),'created_by'=>Auth::id()]);self::writeLines($id,$lines);Audit::created('journal_entry',$id,$d+['lines'=>$lines]);}
  else{$before=self::lines($id);DB::run('DELETE FROM journal_lines WHERE entry_id=?',[$id]);self::writeLines($id,$lines);DB::update('journal_entries',$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('journal_entry',$id,$old+['lines'=>array_map(fn($l)=>array_intersect_key($l,array_flip(['line_no','gl_account_id','debit','credit','partner_type','partner_id','project_id','department_id','description'])),$before)],$d+['lines'=>$lines],'Draft journal saved');}
  return $id;});}
 public static function editable(int $id): bool {$e=self::find($id);return $e && $e['status']==='draft' && $e['origin']==='manual' && can(self::PREFIX.'edit');}
 public static function lockDocuments(int $id): void {$e=self::find($id,true)??throw new HttpException(404,'Journal entry unavailable.');if($e['status']!=='draft')throw new HttpException(409,'Supporting papers of submitted entries are locked.');}

 public static function submit(int $id): int {return DB::transaction(function()use($id){
  if(!can(self::PREFIX.'submit'))throw new HttpException(403,'Submission permission required.');$e=self::find($id,true)??throw new HttpException(404,'Journal entry unavailable.');
  if($e['status']!=='draft' || $e['origin']!=='manual')throw new HttpException(409,'Only manual drafts can be submitted.');self::assertOpenPeriod($e['date']);if(!isset(self::journals(true)[$e['journal']]))throw new HttpException(409,'This journal no longer accepts manual entries.');
  [$lines,$total]=self::normalize(self::lines($id),true);if(bccomp($total,$e['total'],2)!==0)throw new HttpException(409,'Entry total changed; save the draft again.');
  if((bool)setting('gl.manual.require_documents',false) && !DB::value("SELECT id FROM attachments WHERE entity_type='journal_entry' AND entity_id=? AND deleted_at IS NULL",[$id]))throw new HttpException(422,'Attach the supporting papers before requesting approval.');
  if($e['reversal_of_id']){$o=self::find((int)$e['reversal_of_id'],true);if(!$o || $o['status']!=='posted' || $o['reversed_by_id'])throw new HttpException(409,'The original entry is no longer reversible.');}
  $approval=Approval::request('journal_entry','journal_entry',$id,$e['number'],['amount'=>$e['total'],'url'=>route('gl.journals.show',['id'=>$id]),'reason'=>$e['description'],'payload'=>['journal'=>$e['journal'],'date'=>$e['date'],'total'=>$e['total'],'lines'=>count($lines)]]);
  self::state($e,['status'=>'pending','approval_id'=>$approval]);return $approval;});}
 public static function decide(array $approval,bool $approved): void {
  $e=DB::one('SELECT * FROM journal_entries WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$approval['entity_id']])??throw new HttpException(404,'Journal entry unavailable.');
  if($approval['entity_type']!=='journal_entry' || $e['status']!=='pending' || (int)$e['approval_id']!==(int)$approval['id'])throw new HttpException(409,'Journal approval is stale.');
  if(!$approved){self::state($e,['status'=>'draft'],$approval['decision_note']??null);return;}
  self::assertOpenPeriod($e['date']);if(!isset(self::journals(true)[$e['journal']]))throw new HttpException(409,'This journal no longer accepts manual entries.');[,$total]=self::normalize(self::lines((int)$e['id']),true);if(bccomp($total,$e['total'],2)!==0)throw new HttpException(409,'Entry lines changed after submission.');
  if($e['reversal_of_id']){$o=DB::one('SELECT * FROM journal_entries WHERE id=? FOR UPDATE',[$e['reversal_of_id']]);if(!$o || $o['status']!=='posted' || $o['reversed_by_id'])throw new HttpException(409,'The original entry is no longer reversible.');DB::update('journal_entries',['reversed_by_id'=>$e['id']],'id=?',[$o['id']]);Audit::updated('journal_entry',(int)$o['id'],['reversed_by_id'=>null],['reversed_by_id'=>$e['id']],'Reversal approved');}
  self::state($e,['status'=>'posted','posted_at'=>date('Y-m-d H:i:s'),'posted_by'=>Auth::id()],$approval['decision_note']??null);
 }
 /** Draft a reversing entry of a posted manual entry (swapped debit/credit). Automatic entries are corrected at their source. */
 public static function reverse(int $id,string $date,string $reason): int {G::reason($reason);return DB::transaction(function()use($id,$date,$reason){
  if(!can(self::PREFIX.'create'))throw new HttpException(403,'Journal permission required.');$o=self::find($id,true)??throw new HttpException(404,'Journal entry unavailable.');
  if($o['status']!=='posted' || $o['origin']!=='manual')throw new HttpException(409,'Only posted manual entries can be reversed here; correct automatic entries at their source document.');
  if($o['reversed_by_id'] || DB::value('SELECT id FROM journal_entries WHERE reversal_of_id=? AND deleted_at IS NULL',[$id]))throw new HttpException(409,'A reversal already exists for this entry.');
  $date=self::header(['journal'=>$o['journal'],'date'=>$date,'description'=>$reason])['date'];
  $lines=array_map(fn($l)=>['line_no'=>$l['line_no'],'gl_account_id'=>$l['gl_account_id'],'description'=>$l['description'],'debit'=>$l['credit'],'credit'=>$l['debit'],'partner_type'=>$l['partner_type'],'partner_id'=>$l['partner_id'],'project_id'=>$l['project_id'],'department_id'=>$l['department_id'],'analytic_account_id'=>$l['analytic_account_id']],self::lines($id));
  $d=['journal'=>$o['journal'],'date'=>$date,'reference'=>$o['number'],'description'=>mb_substr(t('Reversal of').' '.$o['number'].': '.$reason,0,1000),'total'=>$o['total'],'reversal_of_id'=>$id,'origin'=>'manual','currency'=>$o['currency']];
  $rid=DB::insert('journal_entries',$d+['number'=>Numbering::next('journal_entry'),'created_by'=>Auth::id()]);self::writeLines($rid,$lines);Audit::created('journal_entry',$rid,$d+['lines'=>$lines]);return $rid;});}
 public static function delete(int $id,string $reason): void {G::reason($reason);DB::transaction(function()use($id,$reason){if(!can(self::PREFIX.'delete'))throw new HttpException(403,'Permission required.');$e=self::find($id,true)??throw new HttpException(404,'Journal entry unavailable.');if($e['status']!=='draft' || $e['origin']!=='manual' || $e['approval_id'])throw new HttpException(409,'Only never-reviewed manual drafts can be deleted.');self::state($e,['deleted_at'=>date('Y-m-d H:i:s')],$reason);Audit::deleted('journal_entry',$id,$e,$reason);});}
 private static function state(array $e,array $d,?string $reason=null): void {DB::update('journal_entries',$d+['updated_by'=>Auth::id()],'id=?',[$e['id']]);Audit::updated('journal_entry',(int)$e['id'],$e,$d,$reason);}

 /**
  * Internal boundary for automatic journals: one posted entry per business source, written once.
  * Must run inside the caller's transaction. Returns the existing id on replay.
  */
 public static function postAuto(array $h,array $lines): int {
  if(!DB::pdo()->inTransaction())throw new \LogicException('Automatic journals require a transaction.');
  $key=$h['source_type'].':'.$h['source_id'].':'.($h['source_line']??0);
  $old=DB::one('SELECT id FROM journal_entries WHERE source_key=? FOR UPDATE',[$key]);if($old)return (int)$old['id'];
  $lines=array_values(array_filter($lines,fn($l)=>bccomp((string)($l['debit']??'0'),'0',2)!==0 || bccomp((string)($l['credit']??'0'),'0',2)!==0));
  foreach($lines as &$l){foreach(['debit','credit'] as $k){$l[$k]=bcadd((string)($l[$k]??'0'),'0',2);}if(bccomp($l['debit'],'0',2)<0){$l['credit']=bcadd($l['credit'],bcmul($l['debit'],'-1',2),2);$l['debit']='0.00';}if(bccomp($l['credit'],'0',2)<0){$l['debit']=bcadd($l['debit'],bcmul($l['credit'],'-1',2),2);$l['credit']='0.00';}}unset($l);
  if(!isset(self::journals()[$h['journal']]))throw new HttpException(409,'The source journal is inactive or unavailable.');
  [$clean,$total]=self::normalize($lines,false);
  // Locked periods: keep the business date as source_date and post on the first open day (Odoo behaviour).
  $date=$h['date'];$lock=self::lockDate();if($lock && $date<=$lock)$date=date('Y-m-d',strtotime($lock.' +1 day'));
  $d=['number'=>Numbering::next('journal_entry'),'journal'=>$h['journal'],'origin'=>'auto','date'=>$date,'source_date'=>$h['date'],'reference'=>mb_substr((string)($h['reference']??''),0,190)?:null,'description'=>mb_substr($h['description'],0,1000),'currency'=>G::currency(),'total'=>$total,'source_type'=>$h['source_type'],'source_id'=>$h['source_id'],'source_line'=>$h['source_line']??0,'status'=>'posted','posted_at'=>date('Y-m-d H:i:s'),'posted_by'=>Auth::id()];
  $id=DB::insert('journal_entries',$d);self::writeLines($id,$clean);Audit::created('journal_entry',$id,$d+['lines'=>count($clean)]);return $id;
 }
}
