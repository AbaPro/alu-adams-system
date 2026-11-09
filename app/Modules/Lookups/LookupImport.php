<?php
declare(strict_types=1);

namespace App\Modules\Lookups;

use App\Core\DB;

final class LookupImport
{
    public static function columns(string $type): array
    {
        $columns = [];
        foreach (LookupDefinition::get($type)['fields'] as $key => $field) {
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required'),
                'help' => isset($field['reference']) ? 'Enter the code, name or ID of an existing active record' . ($field['reference'] === 'users' ? ' (username or email for users).' : '.')
                    : (isset($field['options']) ? 'Allowed: ' . implode(', ', array_keys($field['options']))
                        : ($field['rules'] === 'bool' ? 'Yes/No. Empty means No.' : '') . ($key === 'decimals' ? ' Whole number from 0 to 3.' : ''))];
        }
        return $columns;
    }

    private static function input(string $type, array $row): array
    {
        foreach (LookupDefinition::get($type)['fields'] as $key => $field) {
            if ($field['rules'] === 'bool') {
                $value = strtolower(trim((string) ($row[$key] ?? '')));
                $row[$key] = in_array($value, ['yes', 'y', '1', 'true'], true) ? 1 : 0;
            } elseif (isset($field['reference']) && is_scalar($row[$key] ?? null) && trim((string) $row[$key]) !== '' && !ctype_digit(trim((string) $row[$key]))) {
                $row[$key] = self::reference($field['reference'], trim((string) $row[$key])) ?? $row[$key];
            }
        }
        return $row;
    }

    /** Resolve a referenced record by its code, name, username or email. Ambiguous names stay unresolved. */
    private static function reference(string $table, string $value): ?int
    {
        $columns = match ($table) {
            'users' => ['username', 'email', 'name'],
            'vendors', 'projects' => ['code', 'name'],
            default => ['name'],
        };
        foreach ($columns as $column) {
            $ids = DB::all("SELECT id FROM `$table` WHERE LOWER(`$column`) = LOWER(?) AND deleted_at IS NULL LIMIT 2", [$value]);
            if (count($ids) === 1) {
                return (int) $ids[0]['id'];
            }
        }
        return null;
    }

    public static function validate(string $type, array $row, array &$ctx): array
    {
        $input = self::input($type, $row);
        [, $errors] = LookupRepository::validate($type, $input);
        foreach (LookupDefinition::get($type)['fields'] as $key => $field) {
            if (isset($field['reference']) && is_string($input[$key] ?? null) && trim($input[$key]) !== '' && !ctype_digit(trim($input[$key]))) {
                $errors[$key] = $field['label'] . ' was not found or is ambiguous. Use its code or ID.';
            }
            if ($field['rules'] === 'bool' && !in_array(strtolower(trim((string) ($row[$key] ?? ''))), ['', 'yes', 'no', 'y', 'n', '1', '0', 'true', 'false'], true)) {
                $errors[$key] = 'Enter Yes or No.';
            }
        }
        $identity = isset(LookupDefinition::get($type)['fields']['code']) ? 'code' : 'name';
        $value = mb_strtolower(trim((string) ($row[$identity] ?? '')));
        if (isset($ctx['seen'][$value])) {
            $errors[$identity] = 'Name or code repeated in the file.';
        }
        $ctx['seen'][$value] = true;
        return $errors;
    }

    public static function save(string $type, array $row, array &$ctx): int
    {
        $errors = self::validate($type, $row, $ctx);
        if ($errors) {
            throw new \App\Core\HttpException(422, implode(' ', $errors));
        }
        return LookupRepository::save($type, self::input($type, $row));
    }
}
