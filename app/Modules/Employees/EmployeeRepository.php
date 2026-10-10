<?php
declare(strict_types=1);
namespace App\Modules\Employees;
use App\Core\{Attachments,Audit,Auth,DB,HttpException,Notify,Numbering,Permission,Search,Validator};
use App\Modules\WorkOrders\WorkOrderRepository as W;
final class EmployeeRepository
{
    public const PREFIX='hr.employees.';
    public const FROM='employees r LEFT JOIN departments d ON d.id=r.department_id LEFT JOIN users u ON u.id=r.user_id LEFT JOIN users m ON m.id=r.manager_user_id';
    public const CONTRACT_FROM='employee_contracts c JOIN employees r ON r.id=c.employee_id';
    public const TYPES=['fixed_term'=>'Fixed term','indefinite'=>'Indefinite'];
    public static function scope(string $verb='view'): array {
        $map=['owner'=>'r.user_id','department'=>'r.department_id'];
        $parts=[];$params=[];
        foreach(array_unique(['view',$verb]) as $v){
            $key=str_contains($v,'.')?$v:self::PREFIX.$v;
            if(Permission::scope($key)==='assigned'){$q='(r.user_id=? OR r.manager_user_id=?)';$p=[Auth::id(),Auth::id()];}
            else {[$q,$p]=Permission::scopeSql($key,$map);}
            $parts[]='('.$q.')';$params=[...$params,...$p];
        }
        return ['r.deleted_at IS NULL AND '.implode(' AND ',$parts),$params];
    }
    // Private fields/files are deliberately all-scope only; narrower grants cannot leak through audit or exports.
    public static function privateAccess(): bool {return Permission::scope(self::PREFIX.'view_private')==='all';}
    public static function salaryAccess(): bool {return Permission::scope('hr.contracts.view_salary')==='all';}
    public static function find(int $id,string $verb='view',bool $lock=false): ?array {
        [$q,$p]=self::scope($verb);$r=DB::one('SELECT r.*,d.name AS department,u.username,m.name AS manager FROM '.self::FROM." WHERE r.id=? AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);
        if($r&&!self::privateAccess())$r['national_id']=null;return $r;
    }
    public static function referenceOptions(string $table): array {
        if($table==='departments')return array_column(DB::all('SELECT id,name FROM departments ORDER BY name'),'name','id');
        if(!can('users.view'))return [];
        return array_column(DB::all("SELECT id,CONCAT(name,' · ',username) AS name FROM users WHERE deleted_at IS NULL AND is_active=1 ORDER BY name"),'name','id');
    }
    public static function fields(): array {return [
        'code'=>['label'=>'Employee code','rules'=>'required|string|max:60'],
        'name'=>['label'=>'Employee name','rules'=>'required|string|max:150'],
        'user_id'=>['label'=>'Linked login account','rules'=>'nullable|int','options'=>self::referenceOptions('users'),'help'=>'Optional. A linked account cannot be reassigned; account access is managed in Users.'],
        'national_id'=>['label'=>'National ID / passport','rules'=>'nullable|string|max:60'],
        'phone'=>['label'=>'Phone','rules'=>'nullable|string|phone|max:30'],
        'department_id'=>['label'=>'Department','rules'=>'nullable|int','options'=>self::referenceOptions('departments')],
        'position'=>['label'=>'Position','rules'=>'nullable|string|max:120'],
        'hire_date'=>['label'=>'Hire date','rules'=>'required|date','type'=>'date'],
        'manager_user_id'=>['label'=>'Reporting manager','rules'=>'nullable|int','options'=>self::referenceOptions('users')],
        'notes'=>['label'=>'Employment notes','rules'=>'nullable|string|max:5000','textarea'=>true],
    ];}
    public static function importInput(array $row): array {
        foreach(['user_id','manager_user_id','department_id'] as $key){
            $value=trim((string)($row[$key]??''));$row[$key]=null;if($value==='')continue;
            if($key==='department_id')$ids=DB::all('SELECT id FROM departments WHERE name=?',[$value]);
            else{if(!can('users.view'))throw new HttpException(403,'User view required for login references.');$ids=DB::all('SELECT id FROM users WHERE username=? AND deleted_at IS NULL AND is_active=1',[$value]);}
            if(count($ids)!==1)throw new HttpException(422,'Reference missing or ambiguous: '.$key);$row[$key]=(int)$ids[0]['id'];
        }return $row;
    }
    public static function formFields(): array {$f=self::fields();if(!self::privateAccess())unset($f['national_id']);return $f;}
    public static function validate(array $in,?int $id=null): array {
        $f=self::fields();[$v,$e]=Validator::make($in,array_map(fn($a)=>$a['rules'],$f),array_map(fn($a)=>$a['label'],$f));
        if(!self::privateAccess()&&($v['national_id']??null)!==null)$e['national_id']='Private HR permission required.';
        if(!empty($v['code'])&&DB::value('SELECT id FROM employees WHERE code=? AND id<>?',[$v['code'],$id??0]))$e['code']='Employee code is already reserved.';
        foreach(['user_id','manager_user_id'] as $key)if(!empty($v[$key])&&(!can('users.view')||!DB::value('SELECT id FROM users WHERE id=? AND deleted_at IS NULL AND is_active=1',[$v[$key]])))$e[$key]='Select an accessible active login account.';
        if(!empty($v['department_id'])&&!DB::value('SELECT id FROM departments WHERE id=?',[$v['department_id']]))$e['department_id']='Select an existing department.';
        if(!empty($v['user_id'])&&DB::value('SELECT id FROM employees WHERE active_user=? AND id<>?',[$v['user_id'],$id??0]))$e['user_id']='Login already linked to an employee.';
        if(!empty($v['user_id'])&&$v['user_id']===($v['manager_user_id']??null))$e['manager_user_id']='Employee cannot report to their own login.';
        return [$v,$e];
    }
    public static function save(array $in,string $reason,?int $id=null): int {
        W::reason($reason);return DB::transaction(function()use($in,$reason,$id){
            [$v,$errors]=self::validate($in,$id);if($errors)throw new HttpException(422,implode(' ',$errors));
            // Stable sorted user locks protect the unique login link, followed by employee locking.
            $uids=array_values(array_unique(array_filter([$v['user_id'],$v['manager_user_id']])));sort($uids);
            foreach($uids as $uid)if(!DB::one('SELECT id FROM users WHERE id=? AND deleted_at IS NULL AND is_active=1 FOR UPDATE',[$uid]))throw new HttpException(409,'Login account is no longer active.');
            $before=$id?self::find($id,'edit',true):null;if($id&&!$before)throw new HttpException(404,'Employee unavailable.');
            if($before)ClearanceRepository::employeeGuard($id);
            if($before&&$before['status']!=='active')throw new HttpException(409,'Inactive employment requires the clearance workflow.');
            if($before&&$before['user_id']!==null&&(int)$v['user_id']!==(int)$before['user_id'])throw new HttpException(409,'The linked login identity is fixed.');
            if($before&&($v['code']!==$before['code']||$v['hire_date']!==$before['hire_date'])&&DB::value('SELECT id FROM employee_contracts WHERE employee_id=? LIMIT 1 FOR UPDATE',[$id]))throw new HttpException(409,'Employee code and hire date are fixed once contract history exists.');
            if(!self::privateAccess())unset($v['national_id']);
            try{
                if($id){DB::update('employees',$v+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('employee',$id,$before,$v,$reason);}
                else{$id=DB::insert('employees',$v+['created_by'=>Auth::id()]);Audit::created('employee',$id,$v+['reason'=>$reason]);}
            }catch(\PDOException $e){if(($e->errorInfo[1]??0)===1062)throw new HttpException(422,'Employee code or login already linked.');throw $e;}
            self::find($id,$before?'edit':'create')??throw new HttpException(403,'Employee falls outside your write/view scope.');
            Search::index('employee',...self::searchRow(self::find($id)));return $id;
        });
    }
    public static function delete(int $id,string $reason): void {W::reason($reason);DB::transaction(function()use($id,$reason){
        $r=self::find($id,'delete',true)??throw new HttpException(404,'Employee unavailable.');
        if(DB::value('SELECT id FROM resignations WHERE employee_id=? LIMIT 1 FOR UPDATE',[$id]))throw new HttpException(409,'Employees with resignation history must be retained.');
        if(DB::value('SELECT id FROM employee_contracts WHERE employee_id=? LIMIT 1 FOR UPDATE',[$id]))throw new HttpException(409,'Employees with contract history must be retained for clearance.');
        DB::update('employees',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]);Audit::deleted('employee',$id,$r,$reason);Search::remove('employee',$id);
    });}
    public static function contractScope(string $verb='view'): array {[$q,$p]=self::scope('hr.contracts.view');[$a,$ap]=self::scope('hr.contracts.'.$verb);return ["c.deleted_at IS NULL AND ($q) AND ($a)",[...$p,...$ap]];}
    public static function contract(int $id,string $verb='view',bool $lock=false): ?array {
        [$q,$p]=self::contractScope($verb);$c=DB::one('SELECT c.* FROM '.self::CONTRACT_FROM." WHERE c.id=? AND ($q)".($lock?' FOR UPDATE':''),[$id,...$p]);if($c&&!self::salaryAccess())$c['salary']=null;return $c;
    }
    public static function contracts(int $eid): array {[$q,$p]=self::contractScope();return DB::all('SELECT c.id,c.number,c.type,c.start_date,c.end_date,c.status FROM '.self::CONTRACT_FROM." WHERE c.employee_id=? AND ($q) ORDER BY c.start_date DESC,c.id DESC",[$eid,...$p]);}
    public static function contractFields(): array {$f=[
        'type'=>['label'=>'Contract type','rules'=>'required|string|in:fixed_term,indefinite','options'=>self::TYPES],
        'start_date'=>['label'=>'Start date','rules'=>'required|date','type'=>'date'],
        'end_date'=>['label'=>'End date','rules'=>'nullable|date','type'=>'date','help'=>'Required for fixed term; blank for indefinite.'],
        'salary'=>['label'=>'Monthly salary','rules'=>'nullable|decimal'],
        'currency'=>['label'=>'Salary currency','rules'=>'required|string|regex:/^[A-Z]{3}$/','help'=>'Three-letter currency code, such as EGP.'],
        'notes'=>['label'=>'Contract notes','rules'=>'nullable|string|max:5000','textarea'=>true],
    ];if(!self::salaryAccess())unset($f['salary']);return $f;}
    private static function sensitiveWriter(): void {if(!self::salaryAccess())throw new HttpException(403,'All-scope salary permission is required for contract terms and signed papers.');}
    public static function saveContract(int $eid,array $in,string $reason,?int $id=null): int {W::reason($reason);self::sensitiveWriter();return DB::transaction(function()use($eid,$in,$reason,$id){
        $r=self::find($eid,'hr.contracts.'.($id?'edit':'create'),true)??throw new HttpException(404,'Employee outside contract scope.');
        ClearanceRepository::employeeGuard($eid);
        if($r['status']!=='active')throw new HttpException(409,'Employee is not active.');
        $before=$id?self::contract($id,'edit',true):null;if($id&&(!$before||(int)$before['employee_id']!==$eid))throw new HttpException(404,'Contract unavailable.');
        if($before&&$before['status']!=='draft')throw new HttpException(409,'Signed terms are immutable.');
        $f=self::contractFields();[$v,$e]=Validator::make($in,array_map(fn($a)=>$a['rules'],$f));
        if($e)throw new HttpException(422,implode(' ',$e));
        if(($v['type']==='fixed_term'&&!$v['end_date'])||($v['type']==='indefinite'&&$v['end_date'])||($v['end_date']&&$v['end_date']<$v['start_date'])||$v['start_date']<$r['hire_date'])throw new HttpException(422,'Check contract type and employment dates.');
        if($v['salary']!==null&&(!preg_match('/^\d{1,13}(?:\.\d{1,2})?$/',$v['salary'])||bccomp($v['salary'],'9999999999999.99',2)>0))throw new HttpException(422,'Salary must be non-negative with at most two decimal places.');
        if($v['salary']!==null)$v['salary']=bcadd($v['salary'],'0',2);
        if($id){DB::update('employee_contracts',$v+['updated_by'=>Auth::id()],'id=?',[$id]);Audit::updated('employee_contract',$id,$before,$v,$reason);}
        else{$v+=['employee_id'=>$eid,'employee_code'=>$r['code'],'employee_name'=>$r['name'],'number'=>Numbering::next('employment_contract'),'created_by'=>Auth::id()];$id=DB::insert('employee_contracts',$v);Audit::created('employee_contract',$id,$v+['reason'=>$reason]);}return $id;
    });}
    public static function sign(int $id,string $date,string $reason): void {W::reason($reason);self::sensitiveWriter();DB::transaction(function()use($id,$date,$reason){
        $s=self::contract($id,'sign')??throw new HttpException(404,'Contract unavailable.');self::find((int)$s['employee_id'],'hr.contracts.sign',true)??throw new HttpException(404,'Employee unavailable.');$s=self::contract($id,'sign',true)??throw new HttpException(409,'Contract changed.');
        [$v,$e]=Validator::make(['date'=>$date],['date'=>'required|date']);if($e||$date>date('Y-m-d'))throw new HttpException(422,'Enter a valid signed date, not in the future.');
        $r=self::find((int)$s['employee_id']);ClearanceRepository::employeeGuard((int)$r['id']);if($s['status']!=='draft'||$r['status']!=='active'||$s['start_date']<$r['hire_date'])throw new HttpException(409,'Contract or employment changed.');
        if(!Attachments::count('employee_contract',$id,'scan'))throw new HttpException(422,'Upload the signed employment contract as Scanned paper.');
        if(DB::value("SELECT id FROM employee_contracts WHERE employee_id=? AND deleted_at IS NULL AND status='signed' AND id<>? AND start_date<=? AND (end_date IS NULL OR end_date>=?) LIMIT 1 FOR UPDATE",[$s['employee_id'],$id,$s['end_date']??'9999-12-31',$s['start_date']]))throw new HttpException(409,'Signed contract periods cannot overlap.');
        $d=['status'=>'signed','signed_date'=>$date,'signed_at'=>date('Y-m-d H:i:s'),'signed_by'=>Auth::id()];DB::update('employee_contracts',$d,'id=?',[$id]);Audit::updated('employee_contract',$id,$s,$d,$reason);
    });}
    public static function deleteContract(int $id,string $reason): void {W::reason($reason);self::sensitiveWriter();DB::transaction(function()use($id,$reason){
        $s=self::contract($id,'delete')??throw new HttpException(404,'Contract unavailable.');self::find((int)$s['employee_id'],'hr.contracts.delete',true)??throw new HttpException(404,'Employee unavailable.');$s=self::contract($id,'delete',true)??throw new HttpException(409,'Contract changed.');if($s['status']!=='draft')throw new HttpException(409,'Signed contracts must be retained.');DB::update('employee_contracts',['deleted_at'=>date('Y-m-d H:i:s'),'updated_by'=>Auth::id()],'id=?',[$id]);Audit::deleted('employee_contract',$id,$s,$reason);
    });}
    public static function fileExists(string $kind,int $id): bool {return $kind==='employee'?self::privateAccess()&&self::find($id)!==null:self::salaryAccess()&&self::contract($id)!==null;}
    public static function filesEditable(string $kind,int $id): bool {return self::fileExists($kind,$id)&&($kind==='employee'?self::find($id,'edit')!==null:(self::contract($id,'edit')['status']??null)==='draft');}
    public static function lockFiles(string $kind,int $id): void {
        if(!self::filesEditable($kind,$id))throw new HttpException(409,'HR files are restricted or locked.');
        if($kind==='employee')self::find($id,'edit',true);
        else{$s=self::contract($id);self::find((int)$s['employee_id'],'hr.contracts.edit',true);self::contract($id,'edit',true);}
        if(!self::filesEditable($kind,$id))throw new HttpException(409,'HR files are locked.');
    }
    public static function searchRow(array $r): array {return [(int)$r['id'],$r['code'].' · '.$r['name'],$r['position'],$r['code'].' '.$r['name'],route('employees.show',['id'=>$r['id']]),self::PREFIX.'view'];}
    public static function searchRows(): array {return array_map([self::class,'searchRow'],DB::all('SELECT * FROM employees WHERE deleted_at IS NULL'));}
    public static function searchVisibility(): array {[$q,$p]=self::scope();return ['entity_id IN(SELECT r.id FROM employees r WHERE '.$q.')',$p];}
    public static function redact(array $data): array {foreach($data as $k=>&$v){if(($k==='national_id'&&!self::privateAccess())||($k==='salary'&&!self::salaryAccess()))$v=t('Restricted');elseif(is_array($v))$v=self::redact($v);}return $data;}
    public static function redactContract(array $data): array {if(!self::salaryAccess()&&array_key_exists('notes',$data))$data['notes']=t('Restricted');return self::redact($data);}
    public static function deadlineRows(): array {[$q,$p]=self::contractScope();return array_map(fn($c)=>['key'=>'employment:'.$c['id'],'title'=>t('Employment contract ending').' · '.$c['number'],'date'=>$c['end_date'],'status'=>t('Signed'),'url'=>route('employees.contract',['id'=>$c['id']])],DB::all('SELECT c.id,c.number,c.end_date FROM '.self::CONTRACT_FROM." WHERE ($q) AND r.status='active' AND c.status='signed' AND c.end_date>=? AND c.end_date<=?",[...$p,date('Y-m-d'),date('Y-m-d',strtotime('+14 days'))]));}
    public static function alarmItems(): array {
        $days=(int)setting('hr.contract_reminder_days',30);$items=[];
        foreach(DB::all('SELECT c.id,c.number,c.end_date,r.user_id,r.manager_user_id,r.department_id FROM '.self::CONTRACT_FROM." WHERE c.deleted_at IS NULL AND r.deleted_at IS NULL AND r.status='active' AND c.status='signed' AND c.end_date BETWEEN ? AND ?",[date('Y-m-d'),date('Y-m-d',strtotime('+'.$days.' days'))]) as $c){
            $to=[];
            foreach(array_intersect(Notify::usersWithPermission('hr.employees.view'),Notify::usersWithPermission('hr.contracts.view')) as $uid){
                $u=DB::one('SELECT u.*,r.is_super FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',[$uid]);$ok=true;
                foreach(['hr.employees.view','hr.contracts.view'] as $key){
                    $scope=DB::value("SELECT COALESCE((SELECT up.scope FROM user_permissions up JOIN permissions p ON p.id=up.permission_id WHERE up.user_id=? AND p.`key`=? AND up.effect='grant' AND (up.expires_at IS NULL OR up.expires_at>NOW()) LIMIT 1),(SELECT rp.scope FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.`key`=? LIMIT 1))",[$uid,$key,$u['role_id'],$key]);
                    if(!$u['is_super']&&!($scope==='all'||($scope==='own'&&(int)$c['user_id']===$uid)||($scope==='assigned'&&in_array($uid,[(int)$c['user_id'],(int)$c['manager_user_id']],true))||($scope==='department'&&!empty($u['department_id'])&&(int)$c['department_id']===(int)$u['department_id'])))$ok=false;
                }if($ok)$to[]=$uid;
            }
            if($to)$items[]=['key'=>$c['id'].':'.$c['end_date'].':'.implode('-',$to),'title'=>t('Employment contract ending').' · '.$c['number'],'body'=>t('End date').': '.$c['end_date'],'severity'=>'info','recipients'=>$to,'entity_type'=>'employee_contract','entity_id'=>(int)$c['id'],'url'=>route('employees.contract',['id'=>$c['id']])];
        }return $items;
    }
}
