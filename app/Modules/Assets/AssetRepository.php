<?php
declare(strict_types=1);
namespace App\Modules\Assets;
use App\Core\{Audit, Auth, CatalogRepository, DB, HttpException, Notify, Permission, Validator};
final class AssetRepository extends CatalogRepository
{
    protected const TABLE = 'assets';
    protected const ENTITY = 'asset';
    public const CODE = 'asset_code';
    protected const NUMBERING = 'asset';
    public const REFERENCES = ['category_id' => 'asset_categories', 'custodian_user_id' => 'users', 'vendor_id' => 'vendors'];
    public const PROTECTED = ['purchase_value' => 'assets.view_values', 'cost' => 'assets.view_values'];
    public const CHILDREN = ['asset_maintenance' => ['asset_id', 'asset_maintenance']];
    public const STATUSES = ['active' => 'Active', 'maintenance' => 'Under maintenance', 'retired' => 'Retired', 'lost' => 'Lost'];
    public static function save(array $input, ?int $id=null, ?string $reason=null): int
    {
        return DB::transaction(function()use($input,$id,$reason){
            $old=$id?DB::one('SELECT custodian_user_id FROM assets WHERE id=?',[$id]):null;
            $ids=array_unique(array_filter([$old['custodian_user_id']??null,$input['custodian_user_id']??null]));sort($ids,SORT_NUMERIC);
            foreach($ids as $uid)\App\Modules\Employees\ClearanceRepository::lockUser((int)$uid,false);
            if(!empty($input['custodian_user_id']))\App\Modules\Employees\ClearanceRepository::lockUser((int)$input['custodian_user_id'],true);
            return parent::save($input,$id,$reason);
        });
    }
    public static function fields(bool $options = false): array
    {
        $fields = ['asset_code' => ['label' => 'Asset code', 'rules' => 'nullable|string|max:60', 'help' => 'Leave empty to generate a code.'],
            'name' => ['label' => 'Asset name', 'rules' => 'required|string|max:190'],
            'category_id' => ['label' => 'Category', 'rules' => 'required|int|min_value:1'],
            'brand' => ['label' => 'Brand', 'rules' => 'nullable|string|max:100'], 'model' => ['label' => 'Model', 'rules' => 'nullable|string|max:100'],
            'serial_no' => ['label' => 'Serial no.', 'rules' => 'nullable|string|max:100'],
            'location' => ['label' => 'Location', 'rules' => 'required|string|max:190'],
            'custodian_user_id' => ['label' => 'Custodian', 'rules' => 'nullable|int|min_value:1'],
            'purchase_date' => ['label' => 'Purchase date', 'rules' => 'nullable|date', 'type' => 'date'],
            'purchase_value' => ['label' => 'Purchase value', 'rules' => 'nullable|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'precision' => 2],
            'vendor_id' => ['label' => 'Vendor', 'rules' => 'nullable|int|min_value:1'],
            'warranty_until' => ['label' => 'Warranty end date', 'rules' => 'nullable|date', 'type' => 'date'],
            'next_maintenance_at' => ['label' => 'Next maintenance date', 'rules' => 'nullable|date', 'type' => 'date'],
            'status' => ['label' => 'Status', 'rules' => 'required|string|in:' . implode(',', array_keys(self::STATUSES)), 'options' => self::STATUSES, 'default' => 'active'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:5000', 'textarea' => true]];
        if ($options) { foreach (self::REFERENCES as $key => $table) { $fields[$key]['options'] = self::referenceOptions($table); } }
        return $fields;
    }
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        $permission = $permission ?: 'assets.view';
        if (Permission::scope($permission) === 'assigned') { return ["($alias.created_by = ? OR $alias.custodian_user_id = ?)", [Auth::id(), Auth::id()]]; }
        return parent::scope($permission, $alias);
    }
    public static function validate(array $input, ?int $id = null): array
    {
        [$data, $errors] = parent::validate($input, $id);
        if (!empty($data['purchase_date']) && !empty($data['warranty_until']) && $data['warranty_until'] < $data['purchase_date']) { $errors['warranty_until'] = 'Warranty end date cannot precede purchase date.'; }
        return [$data, $errors];
    }
    public static function maintenanceFields(bool $options = false): array
    {
        $fields = ['date' => ['label' => 'Maintenance date', 'rules' => 'required|date', 'type' => 'date', 'default' => date('Y-m-d')],
            'type' => ['label' => 'Maintenance type', 'rules' => 'required|string|max:100'],
            'cost' => ['label' => 'Cost', 'rules' => 'nullable|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0],
            'vendor_id' => ['label' => 'Vendor', 'rules' => 'nullable|int|min_value:1'],
            'next_due_at' => ['label' => 'Next maintenance date', 'rules' => 'nullable|date', 'type' => 'date', 'help' => 'Updates the asset schedule when this is its latest maintenance record.'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:2000', 'textarea' => true]];
        if ($options) { $fields['vendor_id']['options'] = self::referenceOptions('vendors'); }
        return array_filter($fields, fn ($f, $key) => $key !== 'cost' || can('assets.view_values'), ARRAY_FILTER_USE_BOTH);
    }
    public static function maintenance(int $id): array
    {
        if (!self::find($id)) { throw new HttpException(404, 'Asset not found.'); }
        return array_map([self::class, 'publicRow'], DB::all('SELECT am.*, v.name AS vendor_name FROM asset_maintenance am LEFT JOIN vendors v ON v.id=am.vendor_id WHERE am.asset_id=? AND am.deleted_at IS NULL ORDER BY am.date DESC, am.id DESC', [$id]));
    }
    public static function maintenanceLine(int $id, int $line): ?array
    {
        if (!self::find($id, 'assets.edit')) { return null; }
        $row = DB::one('SELECT * FROM asset_maintenance WHERE id=? AND asset_id=? AND deleted_at IS NULL', [$line, $id]);
        return $row ? self::publicRow($row) : null;
    }
    public static function validateMaintenance(array $input): array
    {
        $fields = self::maintenanceFields();
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        if (!can('assets.view_values') && isset($input['cost']) && $input['cost'] !== '') { $errors['cost'] = 'You do not have asset value permission.'; }
        if (isset($data['cost']) && !preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $data['cost'])) { $errors['cost'] = 'Cost must have at most two decimal places.'; }
        if (!empty($data['vendor_id']) && !DB::value('SELECT id FROM vendors WHERE id=? AND deleted_at IS NULL', [$data['vendor_id']])) { $errors['vendor_id'] = 'Select an active vendor.'; }
        if (!empty($data['date']) && $data['date'] > date('Y-m-d')) { $errors['date'] = 'Completed maintenance cannot be dated in the future.'; }
        if (!empty($data['next_due_at']) && !empty($data['date']) && $data['next_due_at'] < $data['date']) { $errors['next_due_at'] = 'Next maintenance cannot precede this maintenance date.'; }
        return [$data, $errors];
    }
    public static function saveMaintenance(int $id, array $input, ?int $line = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($id, $input, $line, $reason) {
            $asset = self::raw($id, 'assets.edit', true) ?? throw new HttpException(404, 'Asset not found.');
            $before = $line ? DB::one('SELECT * FROM asset_maintenance WHERE id=? AND asset_id=? AND deleted_at IS NULL FOR UPDATE', [$line, $id]) : null;
            if ($line && !$before) { throw new HttpException(404, 'Maintenance record not found.'); }
            [$data, $errors] = self::validateMaintenance($input);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($data['date'] > date('Y-m-d')) { throw new HttpException(422, 'Completed maintenance cannot be dated in the future.'); }
            if ($data['vendor_id'] && !DB::one('SELECT id FROM vendors WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$data['vendor_id']])) { throw new HttpException(422, 'Vendor is no longer available.'); }
            $previousLatest = (int) DB::value('SELECT id FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL ORDER BY date DESC, id DESC LIMIT 1', [$id]);
            if ($line) { DB::update('asset_maintenance', $data + ['updated_by' => Auth::id()], 'id=?', [$line]); Audit::updated('asset_maintenance', $line, $before, $data, $reason); }
            else { $line = DB::insert('asset_maintenance', $data + ['asset_id' => $id, 'created_by' => Auth::id()]); Audit::created('asset_maintenance', $line, $data + ['asset_id' => $id]); }
            $latest = DB::one('SELECT id, next_due_at FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL ORDER BY date DESC, id DESC LIMIT 1', [$id]);
            if ((int) $latest['id'] === $line && $data['next_due_at']) { self::schedule($id, $asset, $data['next_due_at'], $reason); }
            elseif ($before && $previousLatest === $line && $before['next_due_at'] && $asset['next_maintenance_at'] === $before['next_due_at']) { self::schedule($id, $asset, $latest['next_due_at'], $reason); }
            return $line;
        });
    }
    private static function schedule(int $id, array $before, ?string $date, ?string $reason): void
    {
        DB::update('assets', ['next_maintenance_at' => $date, 'updated_by' => Auth::id()], 'id=?', [$id]); Audit::updated('asset', $id, $before, ['next_maintenance_at' => $date], $reason);
    }
    public static function deleteMaintenance(int $id, int $line, string $reason): void
    {
        DB::transaction(function () use ($id, $line, $reason) {
            $asset = self::raw($id, 'assets.edit', true) ?? throw new HttpException(404, 'Asset not found.');
            $before = DB::one('SELECT * FROM asset_maintenance WHERE id=? AND asset_id=? AND deleted_at IS NULL FOR UPDATE', [$line, $id]) ?? throw new HttpException(404, 'Maintenance record not found.');
            $latest = (int) DB::value('SELECT id FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL ORDER BY date DESC, id DESC LIMIT 1', [$id]);
            DB::update('asset_maintenance', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id=?', [$line]); Audit::deleted('asset_maintenance', $line, $before, $reason);
            if ($latest === $line && $before['next_due_at'] && $asset['next_maintenance_at'] === $before['next_due_at']) {
                $date = DB::value('SELECT next_due_at FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL ORDER BY date DESC, id DESC LIMIT 1', [$id]);
                self::schedule($id, $asset, $date, $reason);
            }
        });
    }
    private static function alarmRecipients(array $asset): array
    {
        $ids = $asset['custodian_user_id'] ? [(int) $asset['custodian_user_id']] : array_unique([(int) $asset['created_by'], ...Notify::usersWithPermission('assets.edit')]);
        if (!$ids) { return []; }
        $rows = DB::all("SELECT u.id, r.is_super, rp.scope AS role_scope, up.effect, up.scope AS override_scope FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN permissions p ON p.`key`='assets.view' AND p.is_active=1 LEFT JOIN role_permissions rp ON rp.role_id=r.id AND rp.permission_id=p.id LEFT JOIN user_permissions up ON up.user_id=u.id AND up.permission_id=p.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') AND u.is_active=1 AND u.deleted_at IS NULL', array_values($ids));
        $allowed = [];
        foreach ($rows as $u) {
            if ($u['is_super']) { $allowed[] = $u['id']; continue; }
            if ($u['effect'] === 'deny') { continue; }
            $scope = $u['effect'] === 'grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
            if ($scope === 'all' || ($scope && (int) $u['id'] === (int) $asset['created_by']) || ($scope === 'assigned' && (int) $u['id'] === (int) $asset['custodian_user_id'])) { $allowed[] = $u['id']; }
        }
        return array_map('intval', $allowed);
    }
    public static function alarmItems(string $kind): array
    {
        if (!in_array($kind, ['maintenance', 'warranty'], true)) { throw new \InvalidArgumentException('Unknown asset alarm.'); }
        $field = $kind === 'maintenance' ? 'next_maintenance_at' : 'warranty_until';
        $offsets = array_values(array_unique(array_map('intval', array_filter((array) setting('assets.' . $kind . '_reminder_days', $kind === 'maintenance' ? [7, 1, 0] : [30, 7, 1, 0]), fn ($n) => is_scalar($n) && preg_match('/^\d+$/', (string) $n) && (int) $n <= 365))));
        if (!$offsets) { return []; } sort($offsets); $items = [];
        $today = new \DateTimeImmutable('today');
        foreach (DB::all("SELECT * FROM assets WHERE deleted_at IS NULL AND status IN ('active','maintenance') AND `$field` IS NOT NULL AND `$field` <= ?", [$today->modify('+' . max($offsets) . ' days')->format('Y-m-d')]) as $asset) {
            $days = (int) $today->diff(new \DateTimeImmutable($asset[$field]))->format('%r%a');
            if ($days < 0 && $kind === 'warranty') { continue; }
            $bucket = $days < 0 ? 'overdue' : null;
            if ($bucket === null) { foreach ($offsets as $offset) { if ($days <= $offset) { $bucket = (string) $offset; break; } } }
            if ($bucket === null) { continue; }
            $recipients = self::alarmRecipients($asset);
            if (!$recipients) { continue; }
            $items[] = ['key' => $asset['id'] . ':' . $asset[$field] . ':' . $bucket . ':' . ($asset['custodian_user_id'] ?? 'unassigned'),
                'title' => t($kind === 'maintenance' ? 'Asset maintenance due' : 'Asset warranty ending') . ': ' . $asset['asset_code'],
                'body' => $asset['name'] . ' · ' . $asset[$field] . ($days < 0 ? ' · ' . t('Overdue') : ''), 'severity' => $days < 0 ? 'warning' : 'info',
                'recipients' => $recipients, 'url' => route('assets.show', ['id' => $asset['id']]), 'entity_type' => 'asset', 'entity_id' => (int) $asset['id']];
        }
        return $items;
    }
    public static function deadlineRows(): array
    {
        [$s,$p]=self::scope(); $rows=DB::all("SELECT r.id,r.asset_code,r.name,r.next_maintenance_at,r.warranty_until FROM assets r WHERE r.deleted_at IS NULL AND r.status IN ('active','maintenance') AND ($s)",$p); $items=[];
        foreach ($rows as $r) { foreach (['next_maintenance_at'=>'Asset maintenance','warranty_until'=>'Warranty end'] as $k=>$label) {
            if (!$r[$k] || $r[$k]>date('Y-m-d',strtotime('+14 days')) || ($k==='warranty_until' && $r[$k]<date('Y-m-d'))) { continue; }
            $items[]=['key'=>'asset:' . $r['id'] . ':' . $k,'title'=>t($label) . ': ' . $r['asset_code'] . ' · ' . $r['name'],'date'=>$r[$k],'status'=>t('Open'),'url'=>route('assets.show',['id'=>$r['id']])];
        } } return $items;
    }
}
