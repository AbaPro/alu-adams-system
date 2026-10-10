<?php
declare(strict_types=1);
namespace App\Core;

abstract class CatalogImport
{
    protected const REPOSITORY = '';
    public static function columns(): array
    {
        $repo = static::REPOSITORY; $columns = [];
        foreach ($repo::fields() as $key => $field) {
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required') && !isset($field['default']), 'aliases' => [$key],
                'help' => $field['help'] ?? (isset($field['options']) ? 'Allowed: ' . implode(', ', array_keys($field['options'])) : '')];
            if (isset($repo::REFERENCES[$key])) { $columns[$key]['help'] = 'Existing code or unambiguous name. Custodians: username, email or unambiguous user name.'; }
            if (isset($field['default'])) { $columns[$key]['help'] .= ' Empty uses default: ' . $field['default'] . '.'; }
            if (isset($repo::PROTECTED[$key])) { $columns[$key]['help'] .= ' Requires financial value permission; leave blank to omit.'; }
        }
        return $columns;
    }
    protected static function input(array $row): array
    {
        $repo = static::REPOSITORY;
        foreach ($repo::fields() as $key => $field) {
            if (($row[$key] ?? '') === '' || ($row[$key] ?? null) === null) { if (isset($field['default'])) { $row[$key] = $field['default']; } }
            if (isset($row[$key]) && is_scalar($row[$key]) && str_contains($field['rules'], 'string')) { $row[$key] = (string) $row[$key]; }
            if (isset($field['options'])) { $row[$key] = str_replace([' ', '-'], '_', mb_strtolower(trim((string) ($row[$key] ?? '')))); }
            if (str_contains($field['rules'], 'date') && isset($row[$key]) && is_numeric($row[$key])) { $row[$key] = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $row[$key])->format('Y-m-d'); }
        }
        foreach ($repo::REFERENCES as $key => $table) {
            $value = trim((string) ($row[$key] ?? ''));
            $row[$key] = $value !== '' ? $repo::resolveReference($table, $value) : null;
            if ($value !== '' && !$row[$key]) { throw new HttpException(422, $repo::fields()[$key]['label'] . ' was not found or is ambiguous.'); }
        }
        return $row;
    }
    public static function validate(array $row, array &$ctx): array
    {
        $repo = static::REPOSITORY;
        try { $input = static::input($row); } catch (HttpException $e) { return ['reference' => $e->getMessage()]; }
        [, $errors] = $repo::validate($input);
        $code = mb_strtolower(trim((string) ($row[$repo::CODE] ?? '')));
        if ($code !== '') {
            if (isset($ctx['codes'][$code])) { $errors[$repo::CODE] = 'Code repeated in the file.'; }
            $ctx['codes'][$code] = true;
        }
        return $errors;
    }
    public static function save(array $row, array &$ctx): int
    {
        $errors = static::validate($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        $repo = static::REPOSITORY; return $repo::save(static::input($row));
    }
}
