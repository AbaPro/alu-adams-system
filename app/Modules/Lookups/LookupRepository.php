<?php
declare(strict_types=1);

namespace App\Modules\Lookups;

use App\Core\{Audit, Auth, DB, HttpException, Search, Validator};

final class LookupRepository
{
    public static function find(string $type, int $id, bool $lock = false): ?array
    {
        LookupDefinition::get($type);
        return DB::one("SELECT * FROM `$type` WHERE id = ? AND deleted_at IS NULL" . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    public static function options(string $type, ?int $except = null): array
    {
        if (!in_array($type, ['users', 'vendors', 'projects'], true)) {
            LookupDefinition::get($type);
        }
        return array_column(DB::all("SELECT id, name FROM `$type` WHERE deleted_at IS NULL AND id <> ?"
            . ($type === 'users' ? ' AND is_active = 1' : '') . ' ORDER BY name', [$except ?? 0]), 'name', 'id');
    }

    /** Validation is repeated inside the save transaction, including after an import preview. */
    public static function validate(string $type, array $input, ?int $id = null): array
    {
        $def = LookupDefinition::get($type);
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $def['fields']),
            array_map(fn ($f) => $f['label'], $def['fields']));
        $identity = isset($def['fields']['code']) ? 'code' : 'name';
        if (isset($data[$identity]) && DB::value("SELECT id FROM `$type` WHERE `$identity` = ? AND deleted_at IS NULL AND id <> ?", [$data[$identity], $id ?? 0])) {
            $errors[$identity] = $def['fields'][$identity]['label'] . ' is already taken.';
        }
        foreach ($def['fields'] as $key => $field) {
            if (!empty($field['reference']) && !empty($data[$key])) {
                $target = $field['reference'];
                if (!DB::value("SELECT id FROM `$target` WHERE id = ? AND deleted_at IS NULL" . ($target === 'users' ? ' AND is_active = 1' : ''), [$data[$key]])) {
                    $errors[$key] = 'Select an active ' . strtolower($field['label']) . '.';
                }
            }
        }
        if ($type === 'material_categories' && $id && !empty($data['parent_id'])) {
            $parent = (int) $data['parent_id'];
            $seen = [];
            while ($parent) {
                if ($parent === $id || isset($seen[$parent])) {
                    $errors['parent_id'] = 'A category cannot be its own ancestor.';
                    break;
                }
                $seen[$parent] = true;
                $parent = (int) DB::value('SELECT parent_id FROM material_categories WHERE id = ? AND deleted_at IS NULL', [$parent]);
            }
        }
        return [$data, $errors];
    }

    public static function save(string $type, array $input, ?int $id = null, ?string $reason = null): int
    {
        LookupDefinition::get($type);
        return DB::transaction(function () use ($type, $input, $id, $reason) {
            // Serialize hierarchy changes so simultaneous edits cannot introduce a cycle.
            if ($type === 'material_categories') {
                DB::all('SELECT id FROM material_categories ORDER BY id FOR UPDATE');
            }
            $before = $id ? self::find($type, $id, true) : null;
            if ($id && !$before) {
                throw new HttpException(404, 'Lookup record not found.');
            }
            [$data, $errors] = self::validate($type, $input, $id);
            if ($errors) {
                throw new HttpException(422, implode(' ', $errors));
            }
            // Lock referenced rows against deletion until this save commits.
            foreach (LookupDefinition::get($type)['fields'] as $key => $field) {
                if (!empty($field['reference']) && !empty($data[$key])) {
                    $target = $field['reference'];
                    if (!DB::one("SELECT id FROM `$target` WHERE id = ? AND deleted_at IS NULL FOR UPDATE", [$data[$key]])) {
                        throw new HttpException(422, 'The selected record is no longer available.');
                    }
                }
            }
            try {
                if ($id) {
                    DB::update($type, $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
                    Audit::updated(LookupDefinition::entity($type), $id, $before, $data, $reason);
                } else {
                    $id = DB::insert($type, $data + ['created_by' => Auth::id()]);
                    Audit::created(LookupDefinition::entity($type), $id, $data);
                }
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) {
                    throw new HttpException(422, 'A lookup with this name or code already exists.');
                }
                throw $e;
            }
            Search::index(LookupDefinition::entity($type), ...self::searchRow($type, self::find($type, $id)));
            return $id;
        });
    }

    public static function delete(string $type, int $id, string $reason): void
    {
        LookupDefinition::get($type);
        DB::transaction(function () use ($type, $id, $reason) {
            if ($type === 'material_categories') {
                DB::all('SELECT id FROM material_categories ORDER BY id FOR UPDATE');
            }
            $before = self::find($type, $id, true) ?? throw new HttpException(404, 'Lookup record not found.');
            // Future modules participate automatically by declaring foreign keys to lookup tables.
            $refs = DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
                WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', [$type, 'id']);
            foreach ($refs as $ref) {
                $table = str_replace('`', '``', $ref['TABLE_NAME']);
                $column = str_replace('`', '``', $ref['COLUMN_NAME']);
                $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$ref['TABLE_NAME'], 'deleted_at']);
                if (DB::one("SELECT id FROM `$table` WHERE `$column` = ?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$id])) {
                    throw new HttpException(409, 'This record is still used by ' . str_replace('_', ' ', $ref['TABLE_NAME']) . '. Reassign those records first.');
                }
            }
            DB::update($type, ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]);
            Audit::deleted(LookupDefinition::entity($type), $id, $before, $reason);
            Search::remove(LookupDefinition::entity($type), $id);
        });
    }

    public static function searchRow(string $type, array $row): array
    {
        return [(int) $row['id'], $row['name'], LookupDefinition::get($type)['label'],
            implode(' ', array_filter([$row['code'] ?? '', $row['location'] ?? '', $row['notes'] ?? ''])),
            route('lookups.show', ['type' => $type, 'id' => $row['id']]), 'lookups.view'];
    }

    public static function searchRows(string $type): array
    {
        LookupDefinition::get($type);
        return array_map(fn ($row) => self::searchRow($type, $row), DB::all("SELECT * FROM `$type` WHERE deleted_at IS NULL"));
    }
}
