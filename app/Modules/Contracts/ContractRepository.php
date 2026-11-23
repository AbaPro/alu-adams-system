<?php
declare(strict_types=1);
namespace App\Modules\Contracts;
use App\Core\{Approval, Audit, Auth, CatalogRepository, DB, HttpException, Numbering, Permission, Validator};
use App\Modules\Projects\ProjectRepository;
use App\Modules\Commercial\{LeadRepository, QuotationRepository};
use App\Modules\Clients\ClientRepository;

final class ContractRepository extends CatalogRepository
{
    protected const TABLE = 'contracts';
    protected const ENTITY = 'contract';
    public const CODE = 'number';
    protected const NUMBERING = 'contract';
    public const REFERENCES = ['project_id'=>'projects', 'quotation_id'=>'quotations'];
    public const STATUSES = ['draft'=>'Draft', 'signed'=>'Signed'];
    public const TYPES = ['time'=>'Time', 'value'=>'Value', 'scope'=>'Scope'];
    public static function fields(bool $options = false): array
    {
        $f = ['number'=>['label'=>'Contract number','rules'=>'nullable|string|max:60','help'=>'Leave empty to generate a number.'],
            'project_id'=>['label'=>'Project','rules'=>'required|int|min_value:1'], 'quotation_id'=>['label'=>'Accepted quotation (optional)','rules'=>'nullable|int|min_value:1'],
            'value'=>['label'=>'Contract value including VAT','rules'=>'required|decimal|min_value:0.01|max_value:9999999999999.99','precision'=>2,'step'=>'0.01'],
            'vat_rate'=>['label'=>'VAT rate (%)','rules'=>'required|decimal|min_value:0|max_value:100','precision'=>2,'default'=>14,'step'=>'0.01'],
            'advance_payment_pct'=>['label'=>'Advance payment (%)','rules'=>'required|decimal|min_value:0|max_value:100','precision'=>2,'default'=>0,'step'=>'0.01'],
            'retention_pct'=>['label'=>'Retention (%)','rules'=>'required|decimal|min_value:0|max_value:100','precision'=>2,'default'=>0,'step'=>'0.01'],
            'start_date'=>['label'=>'Start date','rules'=>'required|date','type'=>'date'], 'end_date'=>['label'=>'End date','rules'=>'required|date','type'=>'date'],
            'scope'=>['label'=>'Contract scope','rules'=>'required|string|max:10000','textarea'=>true], 'notes'=>['label'=>'Notes','rules'=>'nullable|string|max:5000','textarea'=>true]];
        if ($options) { $f['project_id']['options']=ProjectRepository::options(); $f['quotation_id']['options']=self::quotationOptions(); }
        return $f;
    }
    private static function quotationOptions(): array
    {
        [$s,$p]=QuotationRepository::scope();
        return array_column(DB::all("SELECT q.id, CONCAT(q.number,' · R',q.revision) AS label FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE q.status='accepted' AND q.deleted_at IS NULL AND l.deleted_at IS NULL AND ($s) ORDER BY q.number",$p),'label','id');
    }
    public static function detailFields(array $r): array
    {
        $f=self::fields(true);
        $f['currency']=['label'=>'Contract currency','rules'=>'nullable|string','readonly'=>true,'default'=>$r['currency'] ?? setting('finance.currency','EGP')];
        foreach (['project_id','quotation_id'] as $k) { if (!empty($r[$k]) && !isset($f[$k]['options'][$r[$k]])) { $f[$k]['options'][$r[$k]]='Restricted'; } }
        return $f;
    }
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        $permission=$permission ?: 'contracts.view';
        if (Permission::scope($permission)==='assigned') {
            [$s,$p]=ProjectRepository::scope($permission,'cp');
            return ["EXISTS (SELECT 1 FROM projects cp WHERE cp.id=$alias.project_id AND cp.deleted_at IS NULL AND ($s))",$p];
        }
        return parent::scope($permission,$alias);
    }
    public static function editable(int $id): ?array { $r=self::find($id,'contracts.edit'); return $r && $r['status']==='draft' ? $r : null; }
    public static function lockDocuments(int $id, bool $extension = false): void
    {
        $r=$extension ? self::extension($id,'contracts.extend',true) : self::raw($id,'contracts.edit',true);
        if (!$r || $r['status']!=='draft') { throw new HttpException(403,'Submitted or signed documents are locked.'); }
    }
    public static function validate(array $input, ?int $id = null): array
    {
        [$data,$errors]=parent::validate($input,$id);
        foreach (['status','client_id','sub_client_id','signed_date','original_value','original_end_date','original_scope','approval_id'] as $k) { if (array_key_exists($k,$input)) { $errors[$k]='Workflow fields cannot be entered directly.'; } }
        $before=$id ? self::find($id,'contracts.edit') : null;
        if ($before && $before['status']!=='draft') { $errors['status']='Signed contracts can only change through approved extensions.'; }
        $project=!empty($data['project_id']) ? ProjectRepository::find($data['project_id']) : null;
        if (!$project && (int)($before['project_id'] ?? 0)!==(int)($data['project_id'] ?? 0)) { $errors['project_id']='Choose an accessible project.'; }
        if (!empty($data['project_id']) && DB::value('SELECT id FROM contracts WHERE project_id=? AND deleted_at IS NULL AND id<>?',[$data['project_id'],$id ?? 0])) { $errors['project_id']='This project already has a contract.'; }
        if (!empty($data['quotation_id'])) {
            $q=QuotationRepository::find($data['quotation_id']);
            if (!$q && (int)($before['quotation_id'] ?? 0)!==(int)$data['quotation_id']) { $errors['quotation_id']='Choose an accessible accepted quotation.'; }
            if ($q && ($q['status']!=='accepted' || ($q['client_id'] && !in_array((int)$q['client_id'],[(int)($project['client_id'] ?? $before['client_id'] ?? 0),(int)($project['sub_client_id'] ?? $before['sub_client_id'] ?? 0)],true)))) { $errors['quotation_id']='Quotation must be accepted and belong to the project client or sub-client.'; }
            if (DB::value('SELECT id FROM contracts WHERE quotation_id=? AND deleted_at IS NULL AND id<>?',[$data['quotation_id'],$id ?? 0])) { $errors['quotation_id']='This quotation already has a contract.'; }
        }
        if (!empty($data['start_date']) && !empty($data['end_date']) && $data['end_date']<$data['start_date']) { $errors['end_date']='End date cannot precede start date.'; }
        return [$data,$errors];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input,$id,$reason) {
            ClientRepository::lockHierarchy();
            $before=$id ? self::raw($id,'contracts.edit',true) : null;
            if ($id && !$before) { throw new HttpException(404,'Contract not found.'); }
            if (!$id && !can('contracts.create')) { throw new HttpException(403,'You cannot create contracts.'); }
            [$data,$errors]=self::validate($input,$id);
            if ($errors) { throw new HttpException(422,implode(' ',$errors)); }
            $data['currency']=$before['currency'] ?? setting('finance.currency','EGP');
            if (!ProjectRepository::find((int)$data['project_id'],$id ? 'contracts.edit' : 'contracts.create')) { throw new HttpException(404,'Project is outside your contract scope.'); }
            $project=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[(int)($input['project_id'] ?? 0)]) ?? throw new HttpException(422,'Project is unavailable.');
            if (!empty($input['quotation_id'])) { self::lockQuotation((int)$input['quotation_id'],$project); }
            $data+=['client_id'=>$project['client_id'],'sub_client_id'=>$project['sub_client_id']];
            if (empty($data['number'])) {
                if ($before) { $data['number']=$before['number']; }
                else { for ($attempt=0;$attempt<1000;$attempt++) { $data['number']=Numbering::next('contract'); if (!DB::value('SELECT id FROM contracts WHERE number=? AND deleted_at IS NULL',[$data['number']])) { break; } } }
            }
            if (mb_strlen($data['number'])>60) { throw new HttpException(422,'Contract number is too long.'); }
            try {
                if ($id) { DB::update('contracts',$data+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('contract',$id,$before,$data,$reason); }
                else { $id=DB::insert('contracts',$data+['created_by'=>Auth::id()]); Audit::created('contract',$id,$data); }
            } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null)===1062) { throw new HttpException(422,'Contract number, project or quotation is already used.'); } throw $e; }
            self::reindex($id);
            return $id;
        });
    }
    private static function lockQuotation(int $id, array $project): array
    {
        $q=DB::one('SELECT * FROM quotations WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) ?? throw new HttpException(422,'Quotation unavailable.');
        if ($q['status']!=='accepted' || ($q['client_id'] && !in_array((int)$q['client_id'],[(int)$project['client_id'],(int)($project['sub_client_id'] ?? 0)],true))) { throw new HttpException(422,'Quotation must be accepted and match the project client.'); }
        return $q;
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id,$reason) {
            $r=self::raw($id,'contracts.delete',true) ?? throw new HttpException(404,'Contract not found.');
            if ($r['status']!=='draft') { throw new HttpException(409,'Signed contract history must be retained.'); }
            parent::delete($id,$reason);
        });
    }
    public static function sign(int $id, array $input): void
    {
        DB::transaction(function () use ($id,$input) {
            ClientRepository::lockHierarchy();
            $r=self::raw($id,'contracts.sign',true) ?? throw new HttpException(404,'Contract not found.');
            if ($r['status']!=='draft') { throw new HttpException(409,'Only draft contracts can be signed.'); }
            [$d,$errors]=Validator::make($input,['signed_date'=>'required|date']);
            if ($errors || $d['signed_date']>date('Y-m-d')) { throw new HttpException(422,'Choose a signing date no later than today.'); }
            $project=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$r['project_id']]) ?? throw new HttpException(422,'Project unavailable.');
            $q=$r['quotation_id'] ? self::lockQuotation((int)$r['quotation_id'],$project) : null;
            self::requireDocuments('contract',$id);
            $priced='0.00';
            foreach (\App\Modules\Receivables\PricedBillingRepository::boq($id) as $line) {
                $priced=bcadd($priced,bcmul($line['qty'],$line['rate'],5),5);
            }
            $pricedGross=bcdiv(bcmul($priced,bcadd('100',$r['vat_rate'],2),7),'100',5);
            if (bccomp($pricedGross,$r['value'],2)>0) {
                throw new HttpException(422,'Priced BOQ exceeds the contract value. Review its quantities and rates before signing.');
            }
            $data=['status'=>'signed','signed_date'=>$d['signed_date'],'original_value'=>$r['value'],'original_end_date'=>$r['end_date'],'original_scope'=>$r['scope'],'updated_by'=>Auth::id()];
            DB::update('contracts',$data,'id=?',[$id]); Audit::updated('contract',$id,$r,$data,'Recorded signed contract.'); self::reindex($id);
            if ($q) { LeadRepository::setStatus((int)$q['lead_id'],'won'); }
        });
    }
    private static function requireDocuments(string $entity, int $id): void
    {
        foreach ((array)setting('contracts.required_documents',['contract']) as $category) {
            if (!is_string($category) || !in_array($category,['contract','scan','drawing','document','other'],true)) { throw new HttpException(422,'Configure valid required contract document categories in Settings.'); }
            if (!DB::one('SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND category=? AND deleted_at IS NULL FOR UPDATE',[$entity,$id,$category])) { throw new HttpException(422,'Upload the required document category: ' . t($category) . '.'); }
        }
    }
    public static function extensionFields(): array
    {
        return ['type'=>['label'=>'Extension type','rules'=>'required|string|in:time,value,scope','options'=>self::TYPES],
            'new_end_date'=>['label'=>'New end date (time extension)','rules'=>'nullable|date','type'=>'date'],
            'new_value'=>['label'=>'New total value including VAT (value extension)','rules'=>'nullable|decimal|min_value:0.01|max_value:9999999999999.99','precision'=>2,'step'=>'0.01'],
            'new_scope'=>['label'=>'New complete scope (scope extension)','rules'=>'nullable|string|max:10000','textarea'=>true],
            'reason'=>['label'=>'Reason for extension','rules'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:1000','textarea'=>true]];
    }
    public static function extensions(int $id): array
    {
        if (!self::find($id)) { return []; }
        return DB::all('SELECT * FROM contract_extensions WHERE contract_id=? AND deleted_at IS NULL ORDER BY id DESC',[$id]);
    }
    public static function extension(int $id, string $permission = 'contracts.view', bool $lock = false): ?array
    {
        $e=DB::one('SELECT * FROM contract_extensions WHERE id=? AND deleted_at IS NULL',[$id]);
        if (!$e || !self::raw((int)$e['contract_id'],$permission,$lock)) { return null; }
        return $lock ? DB::one('SELECT * FROM contract_extensions WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) : $e;
    }
    public static function extensionEditable(int $id): bool { $e=self::extension($id,'contracts.extend'); return $e && $e['status']==='draft'; }
    private static function validateExtension(array $input, array $r): array
    {
        $f=self::extensionFields(); [$d,$errors]=Validator::make($input,array_map(fn($v)=>$v['rules'],$f),array_map(fn($v)=>$v['label'],$f));
        foreach (['status','approval_id','contract_id','old_value','old_end_date','old_scope'] as $k) { if (array_key_exists($k,$input)) { $errors[$k]='Workflow fields cannot be entered directly.'; } }
        $target=match ($d['type'] ?? '') { 'time'=>'new_end_date','value'=>'new_value','scope'=>'new_scope',default=>null };
        foreach (['new_end_date','new_value','new_scope'] as $k) { if ($k!==$target && !empty($d[$k])) { $errors[$k]='Only enter the field for the selected extension type.'; } }
        if ($target && empty($d[$target])) { $errors[$target]='Enter the proposed new term.'; }
        if ($target==='new_end_date' && !empty($d[$target]) && $d[$target]<=$r['end_date']) { $errors[$target]='Time extensions must increase the current end date.'; }
        if ($target==='new_value' && !empty($d[$target])) {
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/',(string)$d[$target]) || bccomp((string)$d[$target],$r['value'],2)<=0) { $errors[$target]='Value extensions must increase the current value, with at most two decimal places.'; }
        }
        if ($target==='new_scope' && !empty($d[$target]) && trim($d[$target])===trim($r['scope'])) { $errors[$target]='Enter the revised complete scope.'; }
        if ($errors) { throw new HttpException(422,implode(' ',$errors)); }
        return $d;
    }
    public static function saveExtension(int $contract, array $input, ?int $id = null): int
    {
        return DB::transaction(function () use ($contract,$input,$id) {
            $r=self::raw($contract,'contracts.extend',true) ?? throw new HttpException(404,'Contract not found.');
            if ($r['status']!=='signed') { throw new HttpException(409,'Extensions require a signed contract.'); }
            $before=$id ? self::extension($id,'contracts.extend',true) : null;
            if ($id && (!$before || (int)$before['contract_id']!==$contract)) { throw new HttpException(404,'Extension not found.'); }
            if ($before && $before['status']!=='draft') { throw new HttpException(409,'Submitted extensions are immutable.'); }
            $d=self::validateExtension($input,$r) + ['old_value'=>$r['value'],'old_end_date'=>$r['end_date'],'old_scope'=>$r['scope']];
            if ($id) { DB::update('contract_extensions',$d+['updated_by'=>Auth::id()],'id=?',[$id]); Audit::updated('contract_extension',$id,$before,$d,$d['reason']); }
            else { $id=DB::insert('contract_extensions',$d+['contract_id'=>$contract,'created_by'=>Auth::id()]); Audit::created('contract_extension',$id,$d+['contract_id'=>$contract]); }
            return $id;
        });
    }
    public static function submitExtension(int $id): int
    {
        return DB::transaction(function () use ($id) {
            $e=self::extension($id,'contracts.extend',true) ?? throw new HttpException(404,'Extension not found.');
            $r=self::raw((int)$e['contract_id'],'contracts.extend',true);
            if ($r['status']!=='signed' || $e['status']!=='draft') { throw new HttpException(409,'Only draft extensions on signed contracts can be submitted.'); }
            if (DB::value("SELECT id FROM contract_extensions WHERE contract_id=? AND status='pending' AND deleted_at IS NULL",[$r['id']])) { throw new HttpException(409,'Resolve the pending extension before submitting another.'); }
            self::assertSnapshot($e,$r);
            self::validateExtension(array_intersect_key($e,self::extensionFields()),$r);
            $a=Approval::request('contract_extension','contract_extension',$id,$r['number'] . ' · ' . t(self::TYPES[$e['type']]),['amount'=>$e['type']==='value' ? bcsub($e['new_value'],$e['old_value'],2) : '0.00','payload'=>array_intersect_key($e,self::extensionFields()+['old_value'=>true,'old_end_date'=>true,'old_scope'=>true]),'reason'=>$e['reason'],'url'=>route('contracts.extensions.show',['id'=>$id])]);
            $d=['status'=>'pending','approval_id'=>$a,'updated_by'=>Auth::id()]; DB::update('contract_extensions',$d,'id=?',[$id]); Audit::updated('contract_extension',$id,$e,$d,$e['reason']); return $a;
        });
    }
    private static function assertSnapshot(array $e, array $r): void
    {
        if ($e['old_end_date']!==$r['end_date'] || bccomp($e['old_value'],$r['value'],2)!==0 || $e['old_scope']!==$r['scope']) { throw new HttpException(409,'Contract terms changed. Edit and save the draft extension before submitting again.'); }
    }
    public static function decideExtension(array $a, string $status): void
    {
        $seed=DB::one('SELECT contract_id FROM contract_extensions WHERE id=? AND deleted_at IS NULL',[$a['entity_id']]) ?? throw new HttpException(404,'Extension not found.');
        $r=DB::one('SELECT * FROM contracts WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$seed['contract_id']]) ?? throw new HttpException(404,'Contract not found.');
        $e=DB::one('SELECT * FROM contract_extensions WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$a['entity_id']]);
        if ($e['status']!=='pending' || (int)$e['approval_id']!==(int)$a['id']) { throw new HttpException(409,'This extension approval is no longer current.'); }
        if ($status==='approved') {
            if ($r['status']!=='signed') { throw new HttpException(409,'Contract must be signed.'); }
            self::assertSnapshot($e,$r); self::validateExtension(array_intersect_key($e,self::extensionFields()),$r);
            $d=match ($e['type']) { 'time'=>['end_date'=>$e['new_end_date']], 'value'=>['value'=>$e['new_value']], 'scope'=>['scope'=>$e['new_scope']] };
            DB::update('contracts',$d+['updated_by'=>Auth::id()],'id=?',[$r['id']]); Audit::updated('contract',(int)$r['id'],$r,$d,$e['reason']); self::reindex((int)$r['id']);
        }
        $d=['status'=>$status,'updated_by'=>Auth::id()]; DB::update('contract_extensions',$d,'id=?',[$e['id']]); Audit::updated('contract_extension',(int)$e['id'],$e,$d,$a['decision_note'] ?? $e['reason']);
    }
    public static function forProject(int $id): ?array
    {
        [$s,$p]=self::scope(); return DB::one("SELECT r.* FROM contracts r WHERE r.project_id=? AND r.deleted_at IS NULL AND ($s)",[$id,...$p]);
    }
    public static function partyNames(array $r): array
    {
        $names=[];
        foreach (['client_id'=>'Client','sub_client_id'=>'Sub-client'] as $key=>$label) {
            $client=!empty($r[$key]) ? ClientRepository::find((int)$r[$key]) : null;
            $names[$label]=$client ? $client['code'] . ' · ' . $client['name'] : (!empty($r[$key]) ? t('Restricted') : '—');
        }
        return $names;
    }
    public static function searchRow(array $r): array { return [(int)$r['id'],$r['number'],t(self::STATUSES[$r['status']]),'contract',route('contracts.show',['id'=>$r['id']]),'contracts.view']; }
    public static function alarmItems(): array
    {
        $offsets=array_values(array_unique(array_map('intval',array_filter((array)setting('alarms.reminder_days.contract_end',[60,30,7]),fn($n)=>is_scalar($n) && preg_match('/^\d+$/',(string)$n) && (int)$n<=365))));
        if (!$offsets) { return []; } sort($offsets); $items=[];
        foreach (DB::all("SELECT r.*,p.project_manager_id,p.operation_manager_id,p.created_by AS project_creator FROM contracts r JOIN projects p ON p.id=r.project_id WHERE r.status='signed' AND r.deleted_at IS NULL AND p.deleted_at IS NULL AND r.end_date BETWEEN CURRENT_DATE() AND ?",[date('Y-m-d',strtotime('+' . max($offsets) . ' days'))]) as $r) {
            $users=DB::all("SELECT u.id,ro.is_super,ro.slug,rp.scope AS role_scope,up.effect,up.scope AS override_scope FROM users u JOIN roles ro ON ro.id=u.role_id LEFT JOIN permissions pe ON pe.`key`='contracts.view' LEFT JOIN role_permissions rp ON rp.role_id=ro.id AND rp.permission_id=pe.id LEFT JOIN user_permissions up ON up.user_id=u.id AND up.permission_id=pe.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.deleted_at IS NULL AND u.is_active=1 AND (ro.slug='commercial_director' OR u.id=? OR u.id=?)",[$r['project_manager_id'],$r['created_by']]);
            $to=[];
            foreach ($users as $u) {
                if (!$u['is_super'] && $u['effect']==='deny') { continue; }
                $s=$u['effect']==='grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
                $assigned=in_array((int)$u['id'],[(int)$r['project_manager_id'],(int)$r['operation_manager_id'],(int)$r['project_creator']],true) || DB::value('SELECT id FROM project_members WHERE project_id=? AND user_id=? AND deleted_at IS NULL',[$r['project_id'],$u['id']]);
                if ($u['is_super'] || $s==='all' || ($s==='assigned' && $assigned) || (in_array($s,['own','department'],true) && (int)$u['id']===(int)$r['created_by'])) { $to[]=(int)$u['id']; }
            }
            if (!$to) { continue; } sort($to);
            $days=(int)(new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($r['end_date']))->format('%a'); $bucket=null;
            foreach ($offsets as $n) { if ($days<=$n) { $bucket=$n; break; } }
            $items[]=['key'=>$r['id'] . ':' . $r['end_date'] . ':' . $bucket . ':' . implode('-',$to),'title'=>t('Contract ending') . ': ' . $r['number'],'body'=>t('End date') . ': ' . $r['end_date'],'severity'=>'warning','recipients'=>$to,'entity_type'=>'contract','entity_id'=>$r['id'],'url'=>route('contracts.show',['id'=>$r['id']])];
        }
        return $items;
    }
    public static function deadlineRows(): array
    {
        [$s,$p]=self::scope();
        return array_map(fn($r)=>['key'=>'contract:' . $r['id'],'title'=>t('Contract end') . ': ' . $r['number'],'date'=>$r['end_date'],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('contracts.show',['id'=>$r['id']])], DB::all("SELECT r.* FROM contracts r WHERE r.deleted_at IS NULL AND r.status='signed' AND r.end_date<=? AND ($s)",[date('Y-m-d',strtotime('+14 days')),...$p]));
    }
}
