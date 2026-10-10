<?php
declare(strict_types=1);

namespace App\Modules\Clients;

use App\Core\{Audit, Auth, DB, HttpException, Numbering, Permission, Search, Validator};
use App\Modules\Contacts\ContactRepository;

final class ClientRepository
{
    public const TYPES = ['developer' => 'Developer', 'contractor' => 'Contractor', 'individual' => 'Individual', 'government' => 'Government'];

    public static function fields(): array
    {
        return [
            'code' => ['label' => 'Client code', 'rules' => 'nullable|string|max:60', 'help' => 'Leave empty to generate a code.'],
            'name' => ['label' => 'Client name', 'rules' => 'required|string|max:190'],
            'parent_client_id' => ['label' => 'Parent client', 'rules' => 'nullable|int|min_value:1'],
            'type' => ['label' => 'Type', 'rules' => 'required|string|in:' . implode(',', array_keys(self::TYPES)), 'options' => self::TYPES],
            'commercial_register_no' => ['label' => 'Commercial register no.', 'rules' => 'nullable|string|max:100'],
            'tax_card_no' => ['label' => 'Tax card no.', 'rules' => 'nullable|string|max:100'],
            'address' => ['label' => 'Address', 'rules' => 'nullable|string|max:2000', 'textarea' => true],
            'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|phone'],
            'email' => ['label' => 'Email', 'rules' => 'nullable|string|email|max:190', 'type' => 'email'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:5000', 'textarea' => true],
        ];
    }

    public static function scope(string $permission = 'clients.view', string $alias = 'c'): array
    {
        return Permission::scopeSql($permission, ['owner' => "$alias.created_by"]);
    }

    public static function find(int $id, string $permission = 'clients.view', bool $lock = false): ?array
    {
        [$sql, $params] = self::scope($permission);
        return DB::one("SELECT c.* FROM clients c WHERE c.id = ? AND c.deleted_at IS NULL AND ($sql)" . ($lock ? ' FOR UPDATE' : ''), [$id, ...$params]);
    }

    public static function options(?int $except = null): array
    {
        [$sql, $params] = self::scope();
        return array_column(DB::all("SELECT c.id, CONCAT(c.code, ' · ', c.name) AS label FROM clients c WHERE c.deleted_at IS NULL AND c.id <> ? AND ($sql) ORDER BY c.name", [$except ?? 0, ...$params]), 'label', 'id');
    }

    /** Bind-free SQL expression for a list column; numeric scope values originate from Auth, never input. */
    public static function parentNameSql(): string
    {
        [$sql, $params] = self::scope('clients.view', 'p');
        foreach ($params as $param) { $sql = preg_replace('/\?/', (string) (int) $param, $sql, 1); }
        return "(SELECT p.name FROM clients p WHERE p.id = c.parent_client_id AND p.deleted_at IS NULL AND ($sql))";
    }

    public static function references(string $value): array
    {
        [$sql, $params] = self::scope();
        $code = DB::all("SELECT c.id, c.code, c.name FROM clients c WHERE c.code = ? AND c.deleted_at IS NULL AND ($sql)", [$value, ...$params]);
        return $code ?: DB::all("SELECT c.id, c.code, c.name FROM clients c WHERE c.name = ? AND c.deleted_at IS NULL AND ($sql)", [$value, ...$params]);
    }

    public static function resolve(string $value): ?int
    {
        $rows = self::references($value);
        return count($rows) === 1 ? (int) $rows[0]['id'] : null;
    }

    public static function validate(array $input, ?int $id = null): array
    {
        $fields = self::fields();
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        if (!empty($data['code']) && DB::value('SELECT id FROM clients WHERE code = ? AND deleted_at IS NULL AND id <> ?', [$data['code'], $id ?? 0])) {
            $errors['code'] = 'Client code is already taken.';
        }
        if (!empty($data['parent_client_id'])) {
            $existing = $id ? self::find($id, 'clients.edit') : null;
            $retained = $existing && (int) $existing['parent_client_id'] === (int) $data['parent_client_id'];
            if (!self::find($data['parent_client_id']) && !$retained) { $errors['parent_client_id'] = 'Select an accessible, active parent client.'; }
            $parent = (int) $data['parent_client_id'];
            $seen = [];
            while ($parent) {
                if ($parent === $id || isset($seen[$parent])) { $errors['parent_client_id'] = 'A client cannot be its own ancestor.'; break; }
                $seen[$parent] = true;
                $parent = (int) DB::value('SELECT parent_client_id FROM clients WHERE id = ? AND deleted_at IS NULL', [$parent]);
            }
        }
        if ($id && !isset($errors['parent_client_id']) && array_key_exists('parent_client_id', $data)
            && (int) DB::value('SELECT parent_client_id FROM clients WHERE id=?', [$id]) !== (int) $data['parent_client_id']
            && DB::value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', ['projects'])) {
            $parents = array_column(DB::all('SELECT id, parent_client_id FROM clients WHERE deleted_at IS NULL'), 'parent_client_id', 'id');
            $parents[$id] = $data['parent_client_id'];
            foreach (DB::all('SELECT client_id, sub_client_id FROM projects WHERE deleted_at IS NULL AND sub_client_id IS NOT NULL') as $project) {
                $cursor = (int) ($parents[$project['sub_client_id']] ?? 0); $seen = []; $valid = false;
                while ($cursor && !isset($seen[$cursor])) {
                    if ($cursor === (int) $project['client_id']) { $valid = true; break; }
                    $seen[$cursor] = true; $cursor = (int) ($parents[$cursor] ?? 0);
                }
                if (!$valid) { $errors['parent_client_id'] = 'This change would invalidate a project client/sub-client link. Reassign the project first.'; break; }
            }
        }
        return [$data, $errors];
    }

    public static function lockHierarchy(): void
    {
        // Reuse the platform's transactional row-lock facility; this internal key is not a document counter.
        DB::run('INSERT IGNORE INTO number_sequences (seq_key, scope, last_value) VALUES (?, ?, 0)', ['client_hierarchy', 'global']);
        DB::one('SELECT last_value FROM number_sequences WHERE seq_key = ? AND scope = ? FOR UPDATE', ['client_hierarchy', 'global']);
    }

    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            self::lockHierarchy();
            $before = $id ? self::find($id, 'clients.edit', true) : null;
            if ($id && !$before) { throw new HttpException(404, 'Client not found.'); }
            if (!$id && !can('clients.create') && !can('clients.import')) { throw new HttpException(403, 'You cannot create clients.'); }
            [$data, $errors] = self::validate($input, $id);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($data['parent_client_id']) {
                // Preserve an existing restricted parent without allowing a new restricted assignment.
                $retained = $before && (int) $before['parent_client_id'] === (int) $data['parent_client_id'];
                $parent = $retained
                    ? DB::one('SELECT id FROM clients WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$data['parent_client_id']])
                    : self::find($data['parent_client_id'], 'clients.view', true);
                if (!$parent) { throw new HttpException(422, 'The selected parent is no longer available.'); }
            }
            if (!$data['code']) {
                if ($before) { $data['code'] = $before['code']; }
                else {
                    for ($attempt = 0; $attempt < 1000; $attempt++) {
                        $data['code'] = Numbering::next('client');
                        if (mb_strlen($data['code']) > 60) { throw new HttpException(422, 'Client numbering produces a code longer than 60 characters.'); }
                        if (!DB::value('SELECT id FROM clients WHERE code = ? AND deleted_at IS NULL', [$data['code']])) { break; }
                    }
                }
            }
            try {
                if ($id) {
                    DB::update('clients', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
                    Audit::updated('client', $id, $before, $data, $reason);
                } else {
                    $id = DB::insert('clients', $data + ['created_by' => Auth::id()]);
                    Audit::created('client', $id, $data);
                }
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Client code is already taken.'); }
                throw $e;
            }
            self::reindex($id);
            foreach (DB::all("SELECT id FROM contacts WHERE owner_type = 'client' AND owner_id = ? AND deleted_at IS NULL", [$id]) as $contact) {
                ContactRepository::reindex((int) $contact['id']);
            }
            return $id;
        });
    }

    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            self::lockHierarchy();
            $before = self::find($id, 'clients.delete', true) ?? throw new HttpException(404, 'Client not found.');
            if (DB::one("SELECT id FROM contacts WHERE owner_type = 'client' AND owner_id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE", [$id])) {
                throw new HttpException(409, 'This client has contacts. Reassign or delete them first.');
            }
            $refs = DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', ['clients', 'id']);
            foreach ($refs as $ref) {
                $table = str_replace('`', '``', $ref['TABLE_NAME']);
                $column = str_replace('`', '``', $ref['COLUMN_NAME']);
                $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$ref['TABLE_NAME'], 'deleted_at']);
                if (DB::one("SELECT id FROM `$table` WHERE `$column` = ?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$id])) {
                    throw new HttpException(409, 'This client has linked records or sub-clients. Reassign them first.');
                }
            }
            DB::update('clients', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]);
            Audit::deleted('client', $id, $before, $reason);
            Search::remove('client', $id);
        });
    }

    /** Root plus all descendants, individually filtered by the current user's client view scope. */
    public static function family(int $id): array
    {
        if (!self::find($id)) { throw new HttpException(404, 'Client not found.'); }
        // Traverse IDs only, including restricted intermediates. Avoid database recursion-depth limits.
        $children = [];
        foreach (DB::all('SELECT id, parent_client_id FROM clients WHERE deleted_at IS NULL') as $row) {
            $children[(int) $row['parent_client_id']][] = (int) $row['id'];
        }
        $depths = [$id => 0];
        $queue = [$id];
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($children[$queue[$i]] ?? [] as $child) {
                if (!isset($depths[$child])) { $depths[$child] = $depths[$queue[$i]] + 1; $queue[] = $child; }
            }
        }
        [$sql, $params] = self::scope();
        $rows = DB::all('SELECT c.* FROM clients c WHERE c.deleted_at IS NULL AND c.id IN (' . implode(',', array_fill(0, count($queue), '?')) . ") AND ($sql)", [...$queue, ...$params]);
        foreach ($rows as &$row) { $row['depth'] = $depths[$row['id']]; }
        unset($row);
        usort($rows, fn ($a, $b) => ($a['depth'] <=> $b['depth']) ?: strcasecmp($a['name'], $b['name']) ?: ($a['id'] <=> $b['id']));
        return $rows;
    }

    public static function familyFilter(mixed $value): array
    {
        $id = (int) $value;
        $rows = self::find($id) ? self::family($id) : [];
        $ids = array_column($rows, 'id');
        return $ids ? ['c.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids] : ['1=0', []];
    }

    public static function children(int $id): array
    {
        [$sql, $params] = self::scope();
        return DB::all("SELECT c.* FROM clients c WHERE parent_client_id = ? AND deleted_at IS NULL AND ($sql) ORDER BY name", [$id, ...$params]);
    }

    public static function familyContacts(array $family): array
    {
        if (!can('contacts.view') || !$family) { return []; }
        $ids = array_column($family, 'id');
        return DB::all("SELECT ct.*, c.name AS owner_name, c.code AS owner_code FROM contacts ct JOIN clients c ON c.id = ct.owner_id
            WHERE ct.owner_type = 'client' AND ct.deleted_at IS NULL AND ct.owner_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY c.name, ct.is_primary DESC, ct.name', $ids);
    }

    public static function searchVisibility(): array
    {
        [$sql, $params] = self::scope();
        return ["entity_id IN (SELECT c.id FROM clients c WHERE c.deleted_at IS NULL AND ($sql))", $params];
    }

    public static function searchRow(array $row): array
    {
        return [(int) $row['id'], $row['name'], $row['code'] . ' · ' . (self::TYPES[$row['type']] ?? $row['type']),
            implode(' ', array_filter([$row['tax_card_no'], $row['commercial_register_no'], $row['phone'], $row['email']])),
            route('clients.show', ['id' => $row['id']]), 'clients.view'];
    }

    public static function reindex(int $id): void
    {
        $row = DB::one('SELECT * FROM clients WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row) { Search::index('client', ...self::searchRow($row)); }
        else { Search::remove('client', $id); }
    }

    public static function searchRows(): array
    {
        return array_map([self::class, 'searchRow'], DB::all('SELECT * FROM clients WHERE deleted_at IS NULL'));
    }
}
