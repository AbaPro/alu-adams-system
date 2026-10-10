<?php
declare(strict_types=1);
namespace App\Core;

/** Shared master-data persistence. Table/column identifiers originate only from repository metadata. */
abstract class CatalogRepository
{
    protected const TABLE = '';
    protected const ENTITY = '';
    public const CODE = 'code';
    protected const NUMBERING = '';
    public const REFERENCES = [];
    public const PROTECTED = [];
    public const CHILDREN = [];
    abstract public static function fields(bool $options = false): array;

    public static function visibleFields(bool $options = false): array
    {
        return array_filter(static::fields($options), fn ($field, $key) => !isset(static::PROTECTED[$key]) || can(static::PROTECTED[$key]), ARRAY_FILTER_USE_BOTH);
    }
    public static function publicRow(array $row): array
    {
        foreach (static::PROTECTED as $key => $permission) { if (!can($permission)) { unset($row[$key]); } }
        return $row;
    }
    public static function scope(string $permission = '', string $alias = 'r'): array
    {
        return Permission::scopeSql($permission ?: static::TABLE . '.view', ['owner' => "$alias.created_by"]);
    }
    protected static function raw(int $id, string $permission, bool $lock = false): ?array
    {
        [$sql, $params] = static::scope($permission);
        $table = static::TABLE;
        return DB::one("SELECT r.* FROM `$table` r WHERE r.id = ? AND r.deleted_at IS NULL AND ($sql)" . ($lock ? ' FOR UPDATE' : ''), [$id, ...$params]);
    }
    public static function find(int $id, string $permission = ''): ?array
    {
        $row = static::raw($id, $permission ?: static::TABLE . '.view');
        return $row ? static::publicRow($row) : null;
    }
    public static function referenceOptions(string $table): array
    {
        if (!in_array($table, static::REFERENCES, true)) { throw new \InvalidArgumentException('Unsupported reference.'); }
        $label = in_array($table, ['vendors', 'finishes'], true) ? "CONCAT(code, ' · ', name)" : 'name';
        return array_column(DB::all("SELECT id, $label AS label FROM `$table` WHERE deleted_at IS NULL" . ($table === 'users' ? ' AND is_active = 1' : '') . ' ORDER BY name'), 'label', 'id');
    }
    public static function resolveReference(string $table, string $value): ?int
    {
        if (!in_array($table, static::REFERENCES, true)) { throw new \InvalidArgumentException('Unsupported reference.'); }
        $active = $table === 'users' ? ' AND is_active = 1' : '';
        $keys = match ($table) { 'vendors', 'finishes' => ['code'], 'users' => ['username', 'email'], default => [] };
        foreach ($keys as $key) {
            $id = DB::value("SELECT id FROM `$table` WHERE `$key` = ? AND deleted_at IS NULL$active", [$value]);
            if ($id) { return (int) $id; }
        }
        $rows = DB::all("SELECT id FROM `$table` WHERE name = ? AND deleted_at IS NULL$active", [$value]);
        return count($rows) === 1 ? (int) $rows[0]['id'] : null;
    }
    public static function options(): array
    {
        [$sql, $params] = static::scope(); $table = static::TABLE; $code = static::CODE;
        return array_column(DB::all("SELECT r.id, CONCAT(r.`$code`, ' · ', r.name) AS label FROM `$table` r WHERE r.deleted_at IS NULL AND ($sql) ORDER BY r.name", $params), 'label', 'id');
    }
    public static function resolve(string $value): ?int
    {
        [$sql, $params] = static::scope(); $table = static::TABLE; $code = static::CODE;
        $id = DB::value("SELECT r.id FROM `$table` r WHERE r.`$code` = ? AND r.deleted_at IS NULL AND ($sql)", [$value, ...$params]);
        return $id ? (int) $id : null;
    }
    public static function validate(array $input, ?int $id = null): array
    {
        $fields = static::fields(); $rules = array_map(fn ($field) => $field['rules'], $fields); $forbidden = [];
        foreach (static::PROTECTED as $key => $permission) {
            if (!can($permission)) {
                if (isset($input[$key]) && $input[$key] !== '') { $forbidden[$key] = 'You do not have permission to enter this field.'; }
                unset($rules[$key]);
            }
        }
        [$data, $errors] = Validator::make($input, $rules, array_map(fn ($field) => $field['label'], $fields)); $errors += $forbidden;
        $table = static::TABLE; $code = static::CODE;
        if (!empty($data[$code]) && DB::value("SELECT id FROM `$table` WHERE `$code` = ? AND deleted_at IS NULL AND id <> ?", [$data[$code], $id ?? 0])) { $errors[$code] = 'Code is already taken.'; }
        foreach (static::REFERENCES as $key => $target) {
            if (!empty($data[$key]) && !DB::value("SELECT id FROM `$target` WHERE id = ? AND deleted_at IS NULL" . ($target === 'users' ? ' AND is_active = 1' : ''), [$data[$key]])) { $errors[$key] = 'Select an active ' . strtolower($fields[$key]['label']) . '.'; }
        }
        foreach ($data as $key => $value) {
            if ($value !== null && str_contains($fields[$key]['rules'], 'decimal')) {
                $places = $fields[$key]['precision'] ?? 3;
                if (!preg_match('/^\d+(?:\.\d{1,' . $places . '})?$/', (string) $value)) { $errors[$key] = $fields[$key]['label'] . " must have at most $places decimal places."; }
            }
        }
        return [$data, $errors];
    }
    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            $table = static::TABLE; $code = static::CODE;
            $before = $id ? static::raw($id, "$table.edit", true) : null;
            if ($id && !$before) { throw new HttpException(404, 'Record not found.'); }
            if (!$id && !can("$table.create") && !can("$table.import")) { throw new HttpException(403, 'You cannot create these records.'); }
            [$data, $errors] = static::validate($input, $id);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            $locks = [];
            foreach (static::REFERENCES as $key => $target) { if (!empty($data[$key])) { $locks[$target . ':' . $data[$key]] = [$target, $data[$key]]; } }
            ksort($locks);
            foreach ($locks as [$target, $reference]) {
                if (!DB::one("SELECT id FROM `$target` WHERE id = ? AND deleted_at IS NULL" . ($target === 'users' ? ' AND is_active = 1' : '') . ' FOR UPDATE', [$reference])) { throw new HttpException(422, 'A selected record is no longer available.'); }
            }
            if (empty($data[$code]) && static::NUMBERING) {
                if ($before) { $data[$code] = $before[$code]; }
                else {
                    for ($attempt = 0; $attempt < 1000; $attempt++) {
                        $data[$code] = Numbering::next(static::NUMBERING);
                        if (mb_strlen($data[$code]) > 60) { throw new HttpException(422, 'Numbering produces a code longer than 60 characters.'); }
                        if (!DB::value("SELECT id FROM `$table` WHERE `$code` = ? AND deleted_at IS NULL", [$data[$code]])) { break; }
                    }
                }
            }
            try {
                if ($id) { DB::update($table, $data + ['updated_by' => Auth::id()], 'id = ?', [$id]); Audit::updated(static::ENTITY, $id, $before, $data, $reason); }
                else { $id = DB::insert($table, $data + ['created_by' => Auth::id()]); Audit::created(static::ENTITY, $id, $data); }
            } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Code is already taken.'); } throw $e; }
            static::reindex($id); return $id;
        });
    }
    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $table = static::TABLE;
            $before = static::raw($id, "$table.delete", true) ?? throw new HttpException(404, 'Record not found.');
            $refs = DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', [$table, 'id']);
            foreach ($refs as $ref) {
                if (isset(static::CHILDREN[$ref['TABLE_NAME']])) { continue; }
                $target = str_replace('`', '``', $ref['TABLE_NAME']); $column = str_replace('`', '``', $ref['COLUMN_NAME']);
                $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$ref['TABLE_NAME'], 'deleted_at']);
                if (DB::one("SELECT id FROM `$target` WHERE `$column` = ?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$id])) { throw new HttpException(409, 'This record is still used by linked business records.'); }
            }
            foreach (static::CHILDREN as $child => [$foreign, $entity]) {
                foreach (DB::all("SELECT * FROM `$child` WHERE `$foreign` = ? AND deleted_at IS NULL FOR UPDATE", [$id]) as $row) {
                    DB::update($child, ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$row['id']]); Audit::deleted($entity, (int) $row['id'], $row, $reason);
                }
            }
            DB::update($table, ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]); Audit::deleted(static::ENTITY, $id, $before, $reason); Search::remove(static::ENTITY, $id);
        });
    }
    public static function searchRow(array $row): array
    {
        return [(int) $row['id'], $row['name'], $row[static::CODE], implode(' ', array_filter([$row['category'] ?? '', $row['serial_no'] ?? '', $row['location'] ?? '', $row['default_glass'] ?? ''])), route(static::TABLE . '.show', ['id' => $row['id']]), static::TABLE . '.view'];
    }
    public static function reindex(int $id): void
    {
        $table = static::TABLE; $row = DB::one("SELECT * FROM `$table` WHERE id = ? AND deleted_at IS NULL", [$id]);
        if ($row) { Search::index(static::ENTITY, ...static::searchRow($row)); } else { Search::remove(static::ENTITY, $id); }
    }
    public static function searchRows(): array
    {
        $table = static::TABLE; return array_map([static::class, 'searchRow'], DB::all("SELECT * FROM `$table` WHERE deleted_at IS NULL"));
    }
    public static function searchVisibility(): array
    {
        [$sql, $params] = static::scope(); $table = static::TABLE;
        return ["entity_id IN (SELECT r.id FROM `$table` r WHERE r.deleted_at IS NULL AND ($sql))", $params];
    }
}
