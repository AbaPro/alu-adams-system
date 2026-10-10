<?php
declare(strict_types=1);
namespace App\Modules\Projects;
use App\Core\{Audit, Auth, CatalogRepository, DB, HttpException, Permission, Validator};
use App\Modules\Clients\ClientRepository;

final class ProjectRepository extends CatalogRepository
{
    protected const TABLE = 'projects';
    protected const ENTITY = 'project';
    public const REFERENCES = ['client_id' => 'clients', 'sub_client_id' => 'clients', 'project_manager_id' => 'users', 'operation_manager_id' => 'users'];
    public const CHILDREN = ['project_zones' => ['project_id', 'project_zone'], 'project_members' => ['project_id', 'project_member']];
    public const STAGES = ['estimation' => 'Estimation', 'contract' => 'Contract', 'shop_drawings' => 'Shop drawings', 'mto' => 'MTO', 'procurement' => 'Procurement', 'production' => 'Production', 'delivery' => 'Delivery', 'installation' => 'Installation', 'handover' => 'Handover', 'closing' => 'Closing'];
    public const STATUSES = ['active' => 'Active', 'on_hold' => 'On hold', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];
    public static function fields(bool $options = false): array
    {
        $fields = ['code' => ['label' => 'Project code', 'rules' => 'required|string|max:60', 'help' => 'For example 46.'],
            'name' => ['label' => 'Project name', 'rules' => 'required|string|max:190'],
            'client_id' => ['label' => 'Client', 'rules' => 'required|int|min_value:1'],
            'sub_client_id' => ['label' => 'Sub-client', 'rules' => 'nullable|int|min_value:1', 'help' => 'Choose a descendant of the selected client.'],
            'project_manager_id' => ['label' => 'Project manager', 'rules' => 'required|int|min_value:1'],
            'operation_manager_id' => ['label' => 'Operation manager', 'rules' => 'nullable|int|min_value:1'],
            'site_address' => ['label' => 'Site address', 'rules' => 'nullable|string|max:2000', 'textarea' => true],
            'location_map_url' => ['label' => 'Map link', 'rules' => 'nullable|string|max:1000', 'type' => 'url'],
            'start_date' => ['label' => 'Start date', 'rules' => 'nullable|date', 'type' => 'date'],
            'planned_end_date' => ['label' => 'Planned end date', 'rules' => 'nullable|date', 'type' => 'date'],
            'stage' => ['label' => 'Current stage', 'rules' => 'required|string|in:' . implode(',', array_keys(self::STAGES)), 'options' => self::STAGES, 'default' => 'estimation'],
            'status' => ['label' => 'Status', 'rules' => 'required|string|in:' . implode(',', array_keys(self::STATUSES)), 'options' => self::STATUSES, 'default' => 'active'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:5000', 'textarea' => true]];
        if ($options) { foreach (self::REFERENCES as $key => $table) { $fields[$key]['options'] = self::referenceOptions($table); } }
        return $fields;
    }
    public static function referenceOptions(string $table): array
    {
        return $table === 'clients' ? ClientRepository::options() : parent::referenceOptions($table);
    }
    public static function resolveReference(string $table, string $value): ?int
    {
        return $table === 'clients' ? ClientRepository::resolve($value) : parent::resolveReference($table, $value);
    }
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        $permission = $permission ?: 'projects.view';
        if (Permission::scope($permission) === 'assigned') {
            return ["($alias.created_by=? OR $alias.project_manager_id=? OR $alias.operation_manager_id=? OR EXISTS (SELECT 1 FROM project_members pm JOIN users pu ON pu.id=pm.user_id WHERE pm.project_id=$alias.id AND pm.user_id=? AND pm.deleted_at IS NULL AND pu.deleted_at IS NULL AND pu.is_active=1))", array_fill(0, 4, Auth::id())];
        }
        return parent::scope($permission, $alias);
    }
    public static function clientNameSql(string $key): string
    {
        if (!in_array($key, ['client_id', 'sub_client_id'], true)) { throw new \InvalidArgumentException('Unknown client column.'); }
        [$sql, $params] = ClientRepository::scope('clients.view', 'c');
        foreach ($params as $param) { $sql = preg_replace('/\?/', (string) (int) $param, $sql, 1); }
        return "(SELECT CONCAT(c.code, ' · ', c.name) FROM clients c WHERE c.id=r.$key AND c.deleted_at IS NULL AND ($sql))";
    }
    public static function detailFields(array $record): array
    {
        $fields = self::fields(true);
        if (!empty($record['id']) && DB::value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',['project_stages']) && \App\Modules\Stages\StageRepository::hasPlan((int)$record['id'])) {
            $fields['stage']['options']=[$record['stage']=>self::STAGES[$record['stage']]];
            $fields['stage']['help']='Current stage is derived from the project stage plan.';
        }
        foreach (['client_id', 'sub_client_id'] as $key) { if (!empty($record[$key]) && !isset($fields[$key]['options'][$record[$key]])) { $fields[$key]['options'][$record[$key]] = 'Restricted'; } }
        return $fields;
    }
    public static function validate(array $input, ?int $id = null): array
    {
        [$data, $errors] = parent::validate($input, $id);
        $before = $id ? self::raw($id, 'projects.edit') : null;
        if ($before && DB::value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',['project_stages']) && \App\Modules\Stages\StageRepository::hasPlan($id)) {
            if (($data['stage'] ?? null)!==$before['stage']) { $errors['stage']='Current stage is managed through the project stage plan.'; }
            if (($data['status'] ?? null)==='closed' && DB::value("SELECT id FROM project_stages WHERE project_id=? AND deleted_at IS NULL AND status<>'completed'",[$id])) { $errors['status']='Complete planned stages before closing the project.'; }
        }
        if ($before && ((int)($data['client_id'] ?? 0)!==(int)$before['client_id'] || (int)($data['sub_client_id'] ?? 0)!==(int)$before['sub_client_id']) && DB::value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',['contracts']) && DB::value('SELECT id FROM contracts WHERE project_id=? AND deleted_at IS NULL',[$id])) {
            $errors['client_id']='Client links are locked while the project has a contract.';
        }
        foreach (['client_id', 'sub_client_id'] as $key) {
            if (!empty($data[$key]) && (int) $data[$key] !== (int) ($before[$key] ?? 0) && !ClientRepository::find($data[$key])) { $errors[$key] = 'Choose an accessible client.'; }
        }
        if (!empty($data['sub_client_id']) && !empty($data['client_id']) && (!$before || (int) $data['sub_client_id'] !== (int) $before['sub_client_id'] || (int) $data['client_id'] !== (int) $before['client_id'])) {
            $cursor = $data['sub_client_id']; $seen = []; $valid = false;
            while ($cursor && !isset($seen[$cursor])) {
                $seen[$cursor] = true; $row = ClientRepository::find($cursor);
                if (!$row) { break; }
                $cursor = $row['parent_client_id'];
                if ($cursor && (int) $cursor === $data['client_id']) { $valid = true; break; }
            }
            if (!$valid || $data['sub_client_id'] === $data['client_id']) { $errors['sub_client_id'] = 'Sub-client must be an accessible descendant of the selected client.'; }
        }
        if (!empty($data['start_date']) && !empty($data['planned_end_date']) && $data['planned_end_date'] < $data['start_date']) { $errors['planned_end_date'] = 'Planned end date cannot precede start date.'; }
        if (!empty($data['location_map_url']) && (!filter_var($data['location_map_url'], FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($data['location_map_url'], PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))) { $errors['location_map_url'] = 'Use a valid HTTP or HTTPS map link.'; }
        return [$data, $errors];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            ClientRepository::lockHierarchy();
            $id = parent::save($input, $id, $reason); self::syncAccess($id); return $id;
        });
    }
    private static function syncAccess(int $id): void
    {
        // Derived mirror for later modules using Permission::scopeSql's project map. Never grant permissions here.
        DB::run('DELETE FROM user_project_access WHERE project_id=?', [$id]);
        DB::run('INSERT IGNORE INTO user_project_access (user_id, project_id) SELECT project_manager_id, id FROM projects WHERE id=? AND deleted_at IS NULL UNION SELECT operation_manager_id, id FROM projects WHERE id=? AND deleted_at IS NULL AND operation_manager_id IS NOT NULL UNION SELECT pm.user_id, pm.project_id FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? AND pm.deleted_at IS NULL AND u.deleted_at IS NULL AND u.is_active=1', [$id, $id, $id]);
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) { parent::delete($id, $reason); self::syncAccess($id); });
    }
    public static function childFields(string $kind, ?int $id = null): array
    {
        if ($kind === 'zones') {
            $fields = ['code' => ['label' => 'Zone code', 'rules' => 'required|string|max:60', 'help' => 'For example CL10-B02.'], 'name' => ['label' => 'Zone name', 'rules' => 'required|string|max:190'], 'parent_id' => ['label' => 'Parent zone', 'rules' => 'nullable|int|min_value:1']];
            if ($id !== null) { $fields['parent_id']['options'] = array_column(self::children($id, 'zones', 'projects.edit'), 'label', 'id'); }
            return $fields;
        }
        if ($kind === 'members') {
            $fields = ['user_id' => ['label' => 'Team member', 'rules' => 'required|int|min_value:1'], 'role_in_project' => ['label' => 'Role in project', 'rules' => 'required|string|max:100', 'help' => 'Describes their responsibility; system permissions are managed through Roles.']];
            if ($id !== null) { $fields['user_id']['options'] = self::referenceOptions('users'); }
            return $fields;
        }
        throw new HttpException(404, 'Unknown project section.');
    }
    private static function childTable(string $kind): string
    {
        return match ($kind) { 'zones' => 'project_zones', 'members' => 'project_members', default => throw new HttpException(404, 'Unknown project section.') };
    }
    public static function children(int $id, string $kind, string $permission = 'projects.view'): array
    {
        if (!self::find($id, $permission)) { throw new HttpException(404, 'Project not found.'); }
        $table = self::childTable($kind);
        return $kind === 'zones'
            ? DB::all("SELECT z.*, CONCAT(z.code, ' · ', z.name) AS label, p.code AS parent_code FROM project_zones z LEFT JOIN project_zones p ON p.id=z.parent_id WHERE z.project_id=? AND z.deleted_at IS NULL ORDER BY z.code", [$id])
            : DB::all("SELECT pm.*, u.name AS user_name, u.username, u.is_active FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? AND pm.deleted_at IS NULL ORDER BY u.name", [$id]);
    }
    public static function child(int $id, string $kind, int $link): ?array
    {
        $table = self::childTable($kind);
        if (!self::find($id, 'projects.edit')) { return null; }
        return DB::one("SELECT * FROM `$table` WHERE id=? AND project_id=? AND deleted_at IS NULL", [$link, $id]);
    }
    public static function validateChild(int $id, string $kind, array $input, ?int $link = null): array
    {
        $table = self::childTable($kind); $fields = self::childFields($kind);
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        $unique = $kind === 'zones' ? 'code' : 'user_id';
        if (!empty($data[$unique]) && DB::value("SELECT id FROM `$table` WHERE project_id=? AND `$unique`=? AND deleted_at IS NULL AND id<>?", [$id, $data[$unique], $link ?? 0])) { $errors[$unique] = 'Already exists in this project.'; }
        if ($kind === 'zones' && !empty($data['parent_id'])) {
            $cursor = $data['parent_id']; $seen = [];
            while ($cursor) {
                if ($cursor === $link || isset($seen[$cursor])) { $errors['parent_id'] = 'Zone hierarchy cannot contain a cycle.'; break; }
                $seen[$cursor] = true; $row = DB::one('SELECT parent_id FROM project_zones WHERE id=? AND project_id=? AND deleted_at IS NULL', [$cursor, $id]);
                if (!$row) { $errors['parent_id'] = 'Parent zone must belong to this project.'; break; }
                $cursor = $row['parent_id'];
            }
        }
        if ($kind === 'members' && !empty($data['user_id']) && !DB::value('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL', [$data['user_id']])) { $errors['user_id'] = 'Choose an active user.'; }
        return [$data, $errors];
    }
    public static function saveChild(int $id, string $kind, array $input, ?int $link = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($id, $kind, $input, $link, $reason) {
            self::raw($id, 'projects.edit', true) ?? throw new HttpException(404, 'Project not found.');
            $table = self::childTable($kind); $entity = $kind === 'zones' ? 'project_zone' : 'project_member';
            $before = $link ? self::child($id, $kind, $link) : null;
            if ($link && !$before) { throw new HttpException(404, 'Record not found.'); }
            [$data, $errors] = self::validateChild($id, $kind, $input, $link);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($kind === 'members' && !DB::one('SELECT id FROM users WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE', [$data['user_id']])) { throw new HttpException(422, 'User is no longer active.'); }
            try {
                if ($link) { DB::update($table, $data + ['updated_by' => Auth::id()], 'id=?', [$link]); Audit::updated($entity, $link, $before, $data, $reason); }
                else { $link = DB::insert($table, $data + ['project_id' => $id, 'created_by' => Auth::id()]); Audit::created($entity, $link, $data + ['project_id' => $id]); }
            } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Already exists in this project.'); } throw $e; }
            if ($kind === 'members') { self::syncAccess($id); }
            return $link;
        });
    }
    public static function deleteChild(int $id, string $kind, int $link, string $reason): void
    {
        DB::transaction(function () use ($id, $kind, $link, $reason) {
            self::raw($id, 'projects.edit', true) ?? throw new HttpException(404, 'Project not found.');
            $table = self::childTable($kind); $before = self::child($id, $kind, $link) ?? throw new HttpException(404, 'Record not found.');
            if ($kind === 'zones') {
                foreach (DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?', [$table]) as $ref) {
                    $target = str_replace('`', '``', $ref['TABLE_NAME']); $column = str_replace('`', '``', $ref['COLUMN_NAME']);
                    $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$ref['TABLE_NAME'], 'deleted_at']);
                    if (DB::one("SELECT id FROM `$target` WHERE `$column`=?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$link])) { throw new HttpException(409, 'Zone is still used by child zones or business records.'); }
                }
            }
            DB::update($table, ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id=?', [$link]);
            Audit::deleted($kind === 'zones' ? 'project_zone' : 'project_member', $link, $before, $reason);
            if ($kind === 'members') { self::syncAccess($id); }
        });
    }
    public static function searchRow(array $row): array
    {
        return [(int) $row['id'], $row['name'], $row['code'], implode(' ', array_filter([$row['site_address'], $row['stage'], $row['status']])), route('projects.show', ['id' => $row['id']]), 'projects.view'];
    }
}
