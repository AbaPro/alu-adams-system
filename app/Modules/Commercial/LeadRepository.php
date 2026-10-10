<?php
declare(strict_types=1);
namespace App\Modules\Commercial;
use App\Core\{Auth, CatalogRepository, DB, HttpException, Notify, Permission};
use App\Modules\Clients\ClientRepository;
final class LeadRepository extends CatalogRepository
{
    protected const TABLE = 'leads';
    protected const ENTITY = 'lead';
    protected const NUMBERING = 'lead';
    public const REFERENCES = ['client_id' => 'clients', 'sales_user_id' => 'users', 'estimator_user_id' => 'users'];
    public const STATUSES = ['new' => 'New', 'estimating' => 'Estimating', 'quoted' => 'Quoted', 'won' => 'Won', 'lost' => 'Lost'];
    public static function fields(bool $options = false): array
    {
        $f = ['code' => ['label' => 'Lead code', 'rules' => 'nullable|string|max:60', 'help' => 'Leave empty to generate a code.'],
            'name' => ['label' => 'Project name', 'rules' => 'required|string|max:190'],
            'client_id' => ['label' => 'Client', 'rules' => 'nullable|int|min_value:1'],
            'client_snapshot' => ['label' => 'Prospective client name', 'rules' => 'nullable|string|max:190', 'help' => 'Required if no client record is selected.'],
            'sales_user_id' => ['label' => 'Sales owner', 'rules' => 'required|int|min_value:1'],
            'estimator_user_id' => ['label' => 'Assigned estimator', 'rules' => 'nullable|int|min_value:1'],
            'location' => ['label' => 'Location', 'rules' => 'nullable|string|max:190'],
            'scope' => ['label' => 'Scope of work', 'rules' => 'nullable|string|max:5000', 'textarea' => true],
            'source' => ['label' => 'Source', 'rules' => 'nullable|string|max:100'],
            'expected_value' => ['label' => 'Expected value', 'rules' => 'nullable|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'precision' => 2],
            'due_at' => ['label' => 'Estimation due date', 'rules' => 'nullable|date', 'type' => 'date']];
        if ($options) { foreach (self::REFERENCES as $key => $table) { $f[$key]['options'] = self::referenceOptions($table); } }
        return $f;
    }
    public static function referenceOptions(string $table): array { return $table === 'clients' ? ClientRepository::options() : parent::referenceOptions($table); }
    public static function resolveReference(string $table, string $value): ?int { return $table === 'clients' ? ClientRepository::resolve($value) : parent::resolveReference($table, $value); }
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        $permission = $permission ?: 'leads.view';
        if (in_array(Permission::scope($permission), ['assigned', 'own'], true)) {
            return Permission::scope($permission) === 'assigned'
                ? ["($alias.created_by=? OR $alias.sales_user_id=? OR $alias.estimator_user_id=?)", array_fill(0, 3, Auth::id())]
                : ["($alias.created_by=? OR $alias.sales_user_id=?)", [Auth::id(), Auth::id()]];
        }
        return parent::scope($permission, $alias);
    }
    private static function unrestrictedAssignments(?int $id): bool
    {
        return Permission::isSuper() || Permission::scope($id ? 'leads.edit' : 'leads.create') === 'all';
    }
    private static function canAssignEstimator(?int $id): bool
    {
        return Permission::can('leads.assign_estimator') && (!$id || self::raw($id, 'leads.assign_estimator') !== null);
    }
    public static function estimatorOptions(): array
    {
        $eligible = array_intersect(Notify::usersWithPermission('quotations.create'), Notify::usersWithPermission('quotations.view'));
        if (!$eligible) { return []; }
        return array_column(DB::all('SELECT id,name FROM users WHERE id IN (' . implode(',', array_fill(0, count($eligible), '?')) . ') AND is_active=1 AND deleted_at IS NULL ORDER BY name', array_values($eligible)), 'name', 'id');
    }
    public static function formFields(array $record): array
    {
        $fields = self::detailFields($record);
        $id = !empty($record['id']) ? (int) $record['id'] : null;
        if (!self::unrestrictedAssignments($id)) {
            $owner = (int) ($record['sales_user_id'] ?? Auth::id());
            $fields['sales_user_id']['options'] = [$owner => $fields['sales_user_id']['options'][$owner] ?? 'Restricted'];
            $fields['sales_user_id']['help'] = 'The sales owner stays unchanged. Assign an estimator to hand this lead to Estimation.';
            $estimator = (int) ($record['estimator_user_id'] ?? 0);
            $options = self::canAssignEstimator($id) ? self::estimatorOptions() : [];
            if ($estimator) { $options[$estimator] = $fields['estimator_user_id']['options'][$estimator] ?? 'Restricted'; }
            $fields['estimator_user_id']['options'] = $options;
        }
        return $fields;
    }
    public static function validate(array $input, ?int $id = null): array
    {
        [$data, $errors] = parent::validate($input, $id);
        $before = $id ? self::raw($id, 'leads.edit') : null;
        if (empty($data['client_id']) && empty($data['client_snapshot'])) { $errors['client_snapshot'] = 'Select a client or enter the prospective client name.'; }
        if (!empty($data['client_id']) && (int) $data['client_id'] !== (int) ($before['client_id'] ?? 0) && !ClientRepository::find($data['client_id'])) { $errors['client_id'] = 'Choose an accessible client.'; }
        if (!self::unrestrictedAssignments($id)) {
            if ((int) ($data['sales_user_id'] ?? 0) !== (int) ($before['sales_user_id'] ?? Auth::id())) {
                $errors['sales_user_id'] = 'Only an unrestricted lead editor can change the sales owner.';
            }
            if ((int) ($data['estimator_user_id'] ?? 0) !== (int) ($before['estimator_user_id'] ?? 0)) {
                if (!self::canAssignEstimator($id)) {
                    $errors['estimator_user_id'] = 'You do not have permission to assign an estimator to this lead.';
                } elseif (!empty($data['estimator_user_id']) && !isset(self::estimatorOptions()[(int) $data['estimator_user_id']])) {
                    $errors['estimator_user_id'] = 'Choose an active user who can view and prepare quotations.';
                }
            }
        }
        if ($before && $data['client_id'] !== $before['client_id'] && DB::value('SELECT id FROM quotations WHERE lead_id=? AND deleted_at IS NULL LIMIT 1', [$id])) { $errors['client_id'] = 'Client cannot change after a quotation exists.'; }
        if (isset($input['status']) && $input['status'] !== '') { $errors['status'] = 'Lead status is controlled by workflow actions.'; }
        return [$data, $errors];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            $id = parent::save($input, $id, $reason);
            $row = self::raw($id, 'leads.view');
            if ($row && $row['status'] === 'new' && $row['estimator_user_id']) { self::setStatus($id, 'estimating', $reason); }
            return $id;
        });
    }
    public static function setStatus(int $id, string $status, ?string $reason = null): void
    {
        if (!isset(self::STATUSES[$status])) { throw new \InvalidArgumentException('Unknown lead status.'); }
        $before = DB::one('SELECT * FROM leads WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id]) ?? throw new HttpException(404, 'Lead not found.');
        DB::update('leads', ['status' => $status, 'updated_by' => Auth::id()], 'id=?', [$id]);
        \App\Core\Audit::updated('lead', $id, $before, ['status' => $status], $reason); self::reindex($id);
    }
    public static function closeLost(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $row = self::raw($id, 'leads.edit', true) ?? throw new HttpException(404, 'Lead not found.');
            if (in_array($row['status'], ['won', 'lost'], true) || DB::value("SELECT id FROM quotations WHERE lead_id=? AND deleted_at IS NULL AND status IN ('pending','approved','sent','accepted')", [$id])) { throw new HttpException(409, 'Resolve active quotations before closing this lead.'); }
            self::setStatus($id, 'lost', $reason);
        });
    }
    public static function detailFields(array $record): array
    {
        $f = self::fields(true);
        if (!empty($record['client_id']) && !isset($f['client_id']['options'][$record['client_id']])) { $f['client_id']['options'][$record['client_id']] = 'Restricted'; }
        return $f;
    }
    public static function clientNameSql(): string
    {
        [$sql, $params] = ClientRepository::scope('clients.view', 'c'); foreach ($params as $p) { $sql = preg_replace('/\?/', (string) (int) $p, $sql, 1); }
        return "(SELECT c.name FROM clients c WHERE c.id=r.client_id AND c.deleted_at IS NULL AND ($sql))";
    }
    public static function searchRow(array $row): array { return [(int) $row['id'], $row['name'], $row['code'], $row['location'] ?? '', route('leads.show', ['id' => $row['id']]), 'leads.view']; }
    public static function deadlineRows(): array
    {
        [$s,$p]=self::scope();
        return array_map(fn($r)=>['key'=>'lead:' . $r['id'],'title'=>t('Estimation') . ': ' . $r['name'],'date'=>$r['due_at'],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('leads.show',['id'=>$r['id']])], DB::all("SELECT r.id,r.name,r.due_at,r.status FROM leads r WHERE r.deleted_at IS NULL AND r.status IN ('new','estimating') AND r.due_at<=? AND ($s)",[date('Y-m-d',strtotime('+14 days')),...$p]));
    }
}
