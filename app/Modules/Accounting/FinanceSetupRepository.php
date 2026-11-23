<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Audit,Auth,DB,HttpException,Validator};

/** Small finance-owned masters. No balance can be changed here. */
final class FinanceSetupRepository
{
 public const TYPES=['analytics'=>['analytic_accounts','Analytic accounts'],'parties'=>['finance_parties','Finance parties'],'journals'=>['finance_journals','Journals']];
 public static function definition(string $kind): array {return self::TYPES[$kind]??throw new HttpException(404,'Finance setup unavailable.');}
 public static function fields(string $kind): array {
  self::definition($kind);
  $f=['code'=>['label'=>'Code','rules'=>'required|string|max:'.($kind==='journals'?20:30)],'name'=>['label'=>'Name','rules'=>'required|string|max:'.($kind==='journals'?120:190)]];
  if($kind==='analytics')$f+=['kind'=>['label'=>'Purpose','rules'=>'required|in:project,cost_centre,income','options'=>['project'=>'Project','cost_centre'=>'Cost centre','income'=>'Income']],'cost_group'=>['label'=>'Cost group','rules'=>'required|in:operating,management','options'=>['operating'=>'Operating cost','management'=>'Management cost']],'project_id'=>['label'=>'Linked project (optional)','rules'=>'nullable|int','options'=>JournalRepository::projectOptions()],'department_id'=>['label'=>'Linked department (optional)','rules'=>'nullable|int','options'=>JournalRepository::departmentOptions()],'client_id'=>['label'=>'Client (optional)','rules'=>'nullable|int','options'=>self::referenceOptions('clients')]];
  if($kind==='parties')$f+=['email'=>['label'=>'Email','rules'=>'nullable|email|max:190'],'client_id'=>['label'=>'Client role (optional)','rules'=>'nullable|int','options'=>self::referenceOptions('clients')],'vendor_id'=>['label'=>'Vendor role (optional)','rules'=>'nullable|int','options'=>self::referenceOptions('vendors')],'employee_id'=>['label'=>'Employee role (optional; login not required)','rules'=>'nullable|int','options'=>self::referenceOptions('employees')]];
  if($kind==='journals')$f['allow_manual']=['label'=>'Allow manual entries','rules'=>'bool','default'=>1];
  $f['is_active']=['label'=>'Active','rules'=>'bool','default'=>1];return $f;
 }
 private static function referenceOptions(string $table): array {return array_column(DB::all("SELECT id,CONCAT(code,' · ',name) AS label FROM $table WHERE deleted_at IS NULL ORDER BY name"),'label','id');}
 public static function rows(string $kind): array {[$table]=self::definition($kind);return DB::all("SELECT * FROM $table WHERE deleted_at IS NULL ORDER BY code");}
 public static function find(string $kind,int $id,bool $lock=false): ?array {[$table]=self::definition($kind);return DB::one("SELECT * FROM $table WHERE id=? AND deleted_at IS NULL".($lock?' FOR UPDATE':''),[$id]);}
 public static function options(string $kind): array {return array_column(array_map(fn($r)=>['id'=>$r['id'],'label'=>$r['code'].' · '.$r['name']],array_filter(self::rows($kind),fn($r)=>$r['is_active'])),'label','id');}
 public static function save(string $kind,array $in,?int $id=null,string $reason=''): int {
  if(!can('gl.accounts.'.($id?'edit':'create')))throw new HttpException(403,'Finance setup permission required.');
  return DB::transaction(function()use($kind,$in,$id,$reason){[$table]=self::definition($kind);$old=$id?self::find($kind,$id,true):null;if($id && !$old)throw new HttpException(404,'Record unavailable.');if($old)GlAccountRepository::reason($reason);
   [$d,$errors]=Validator::make($in,array_map(fn($f)=>$f['rules'],self::fields($kind)));if($errors)throw new HttpException(422,implode(' ',$errors));
   if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D',$d['code']))throw new HttpException(422,'Codes use letters, digits, dots, underscores and hyphens.');
   if(DB::value("SELECT id FROM $table WHERE code=? AND id<>?",[$d['code'],$id??0]))throw new HttpException(422,'Code is already reserved.');
   foreach(['project_id'=>'projects','department_id'=>'departments','client_id'=>'clients','vendor_id'=>'vendors','employee_id'=>'employees'] as $k=>$ref)if(!empty($d[$k])){if(!DB::value("SELECT id FROM $ref WHERE id=?".($ref==='departments'?'':' AND deleted_at IS NULL'),[$d[$k]]))throw new HttpException(422,'Linked record unavailable.');if($kind==='parties' && DB::value("SELECT id FROM finance_parties WHERE $k=? AND id<>?",[$d[$k],$id??0]))throw new HttpException(422,'This role is already linked to another finance party.');}
   if($old){$used=match($kind){'analytics'=>DB::value('SELECT id FROM journal_lines WHERE analytic_account_id=? LIMIT 1',[$id]) || DB::value("SELECT d.id FROM contract_deduction_rules d JOIN contracts c ON c.id=d.contract_id WHERE d.analytic_account_id=? AND c.status='signed' LIMIT 1",[$id]),'parties'=>DB::value("SELECT id FROM journal_lines WHERE partner_type='party' AND partner_id=? LIMIT 1",[$id]) || DB::value('SELECT id FROM custodies WHERE party_id=? LIMIT 1',[$id]) || DB::value('SELECT id FROM custody_settlements WHERE target_party_id=? LIMIT 1',[$id]),'journals'=>DB::value('SELECT id FROM journal_entries WHERE journal=? LIMIT 1',[$old['code']])};if($used)foreach($kind==='analytics'?['code','kind','cost_group','project_id','department_id','client_id']:($kind==='parties'?['code','client_id','vendor_id','employee_id']:['code']) as $key)if((string)$old[$key]!== (string)$d[$key])throw new HttpException(409,'Identity and allocation links lock once used in a journal.');
    if($kind==='journals' && in_array($old['code'],array_keys(JournalRepository::JOURNALS),true) && !$d['is_active'])throw new HttpException(409,'A built-in posting journal must stay active.');
    DB::update($table,$d+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('finance_'.$kind,$id,$old,$d,$reason);
   }else{$id=DB::insert($table,$d+['created_by'=>Auth::id()]);Audit::created('finance_'.$kind,$id,$d);}return $id;
  });
 }
}
