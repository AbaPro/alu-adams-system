<?php
declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Core\{Audit, Auth, DB, HttpException, Modules, Search, Validator};

final class ContactRepository
{
    /** Future modules register owner table/view/route in contact_owners. */
    public static function owners(): array
    {
        return Modules::collect('contact_owners');
    }

    public static function fields(): array
    {
        return [
            'owner_type' => ['label' => 'Contact for', 'rules' => 'required|string|max:30', 'default' => 'other'],
            'owner_id' => ['label' => 'Owner', 'rules' => 'nullable|int|min_value:1'],
            'organization' => ['label' => 'Organization (other contacts)', 'rules' => 'nullable|string|max:190'],
            'name' => ['label' => 'Contact name', 'rules' => 'required|string|max:150'],
            'position' => ['label' => 'Position', 'rules' => 'nullable|string|max:120'],
            'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|phone'],
            'mobile' => ['label' => 'Mobile', 'rules' => 'required|string|phone'],
            'whatsapp' => ['label' => 'WhatsApp', 'rules' => 'nullable|string|phone'],
            'email' => ['label' => 'Email', 'rules' => 'nullable|string|email|max:190', 'type' => 'email'],
            'is_primary' => ['label' => 'Primary contact', 'rules' => 'bool'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:2000', 'textarea' => true],
        ];
    }

    public static function ownerNameSql(string $alias = 'c'): string
    {
        $sql = "CASE $alias.owner_type";
        foreach (self::owners() as $type => $owner) {
            // Identifiers and owner types are trusted manifest metadata, never request input.
            $sql .= " WHEN '$type' THEN (SELECT o.name FROM `{$owner['table']}` o WHERE o.id = $alias.owner_id)";
        }
        return $sql . " ELSE $alias.organization END";
    }

    public static function find(int $id, bool $lock = false): ?array
    {
        $row = DB::one('SELECT * FROM contacts WHERE id = ? AND deleted_at IS NULL' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row) { $row['owner_name'] = self::ownerName($row); }
        return $row;
    }

    public static function ownerName(array $row): ?string
    {
        $def = self::owners()[$row['owner_type']] ?? null;
        return $def ? DB::value("SELECT name FROM `{$def['table']}` WHERE id = ?", [$row['owner_id']]) : $row['organization'];
    }

    public static function ownerOptions(string $type): array
    {
        $def = self::owners()[$type] ?? throw new HttpException(404, 'Contact owner type not found.');
        if (!can($def['view'])) { return []; }
        if (isset($def['options'])) { return ($def['options'])(); }
        return array_column(DB::all("SELECT id, name FROM `{$def['table']}` WHERE deleted_at IS NULL ORDER BY name"), 'name', 'id');
    }

    /** Resolve an import owner by code first, then by an unambiguous name. */
    public static function resolveOwner(string $type, string $value): ?int
    {
        $def = self::owners()[$type] ?? null;
        if (!$def || !can($def['view'])) { return null; }
        if (isset($def['resolve'])) { return ($def['resolve'])($value); }
        $table = $def['table'];
        if (!empty($def['code'])) {
            $id = DB::value("SELECT id FROM `$table` WHERE `{$def['code']}` = ? AND deleted_at IS NULL", [$value]);
            if ($id) { return (int) $id; }
        }
        $rows = DB::all("SELECT id FROM `$table` WHERE name = ? AND deleted_at IS NULL", [$value]);
        return count($rows) === 1 ? (int) $rows[0]['id'] : null;
    }

    public static function validate(array $input): array
    {
        $fields = self::fields();
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        $type = $data['owner_type'] ?? '';
        if ($type === 'other') {
            if (!empty($data['owner_id'])) { $errors['owner_id'] = 'Other contacts cannot have an owner ID.'; }
            $data['owner_id'] = null;
        } else {
            $def = self::owners()[$type] ?? null;
            if (!$def) { $errors['owner_type'] = 'Select a supported contact owner type.'; }
            elseif (!can($def['view'])) { $errors['owner_type'] = 'You cannot assign contacts to this owner type.'; }
            elseif (empty($data['owner_id']) || !DB::value("SELECT id FROM `{$def['table']}` WHERE id = ? AND deleted_at IS NULL", [$data['owner_id']])) {
                $errors['owner_id'] = 'Select an existing active owner.';
            }
            elseif (isset($def['can_assign']) && !($def['can_assign'])($data['owner_id'])) {
                $errors['owner_id'] = 'Select an accessible owner.';
            }
            $data['organization'] = null;
        }
        return [$data, $errors];
    }

    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            $snapshot = $id ? self::find($id) : null;
            if ($id && !$snapshot) { throw new HttpException(404, 'Contact not found.'); }
            [$data, $errors] = self::validate($input);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            // Owner first, contact second: matches vendor deletion's locking order.
            $owners = [];
            foreach (array_filter([$snapshot, $data]) as $row) {
                if ($row['owner_id']) { $owners[$row['owner_type'] . ':' . $row['owner_id']] = $row; }
            }
            ksort($owners);
            foreach ($owners as $row) {
                $def = self::owners()[$row['owner_type']];
                if (!DB::one("SELECT id FROM `{$def['table']}` WHERE id = ? AND deleted_at IS NULL FOR UPDATE", [$row['owner_id']])) {
                    throw new HttpException(422, 'The selected owner is no longer available.');
                }
            }
            $before = $id ? self::find($id, true) : null;
            if ($id && (!$before || $before['owner_type'] !== $snapshot['owner_type'] || $before['owner_id'] !== $snapshot['owner_id'])) {
                throw new HttpException(409, 'This contact changed. Reload and try again.');
            }
            if ($data['is_primary'] && $data['owner_id']) {
                $primaries = DB::all('SELECT * FROM contacts WHERE owner_type = ? AND owner_id = ? AND is_primary = 1 AND deleted_at IS NULL AND id <> ? FOR UPDATE', [$data['owner_type'], $data['owner_id'], $id ?? 0]);
                if ($primaries && !can('contacts.edit')) { throw new HttpException(403, 'Changing the existing primary contact requires edit permission.'); }
                foreach ($primaries as $primary) {
                    DB::update('contacts', ['is_primary' => 0, 'updated_by' => Auth::id()], 'id = ?', [$primary['id']]);
                    Audit::updated('contact', (int) $primary['id'], $primary, ['is_primary' => 0], 'Replaced by another primary contact.');
                }
            }
            if ($id) {
                DB::update('contacts', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
                Audit::updated('contact', $id, $before, $data, $reason);
            } else {
                $id = DB::insert('contacts', $data + ['created_by' => Auth::id()]);
                Audit::created('contact', $id, $data);
            }
            self::reindex($id);
            return $id;
        });
    }

    public static function forOwner(string $type, int $id): array
    {
        if (!isset(self::owners()[$type])) { throw new HttpException(404, 'Unknown contact owner.'); }
        return DB::all('SELECT * FROM contacts WHERE owner_type = ? AND owner_id = ? AND deleted_at IS NULL ORDER BY is_primary DESC, name', [$type, $id]);
    }

    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $before = self::find($id, true) ?? throw new HttpException(404, 'Contact not found.');
            DB::update('contacts', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]);
            Audit::deleted('contact', $id, $before, $reason);
            Search::remove('contact', $id);
        });
    }

    public static function searchRow(array $row): array
    {
        return [(int) $row['id'], $row['name'], trim(($row['position'] ?? '') . ' · ' . ($row['owner_name'] ?? self::ownerName($row)), ' ·'),
            implode(' ', array_filter([$row['phone'], $row['mobile'], $row['whatsapp'], $row['email']])),
            route('contacts.show', ['id' => $row['id']]), 'contacts.view'];
    }

    public static function reindex(int $id): void
    {
        $row = self::find($id);
        if ($row) { Search::index('contact', ...self::searchRow($row)); }
        else { Search::remove('contact', $id); }
    }

    public static function searchRows(): array
    {
        return array_map([self::class, 'searchRow'], DB::all('SELECT * FROM contacts WHERE deleted_at IS NULL'));
    }
}
