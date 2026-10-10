<?php
declare(strict_types=1);

namespace App\Modules\Clients;

use App\Core\HttpException;

final class ClientImport
{
    public static function columns(): array
    {
        $columns = [];
        foreach (ClientRepository::fields() as $key => $field) {
            if ($key === 'parent_client_id') { continue; }
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required'), 'aliases' => [$key], 'help' => $field['help'] ?? ''];
        }
        $columns['name']['aliases'] = ['name', 'client', 'customer', 'customer name'];
        $columns['type']['help'] = 'Developer, Contractor, Individual or Government.';
        $columns['parent'] = ['label' => 'Parent client', 'aliases' => ['parent', 'parent client code', 'parent client name'],
            'help' => 'Existing or same-file client code / unambiguous name. Empty means a main client. Rows may be in any order.'];
        return $columns;
    }

    private static function key(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    /** Build the same-file dependency graph before validating any row. */
    public static function prepare(array $rows): array
    {
        $ctx = ['codes' => [], 'names' => [], 'parents' => [], 'errors' => [], 'order' => []];
        foreach ($rows as $n => $row) {
            if (self::key($row['code'] ?? '') !== '') { $ctx['codes'][self::key($row['code'])][] = $n; }
            if (self::key($row['name'] ?? '') !== '') { $ctx['names'][self::key($row['name'])][] = $n; }
        }
        foreach ($ctx['codes'] as $numbers) {
            if (count($numbers) > 1) {
                foreach ($numbers as $n) { $ctx['errors'][$n]['code'] = 'Client code repeated in the file.'; }
            }
        }
        foreach ($rows as $n => $row) {
            $value = trim((string) ($row['parent'] ?? ''));
            if ($value === '') { continue; }
            $key = self::key($value);
            $plannedCodes = $ctx['codes'][$key] ?? [];
            $existing = ClientRepository::references($value);
            $existingCode = array_filter($existing, fn ($r) => self::key($r['code']) === $key);
            if ($plannedCodes) {
                if (count($plannedCodes) !== 1 || $existingCode) { $ctx['errors'][$n]['parent'] = 'Parent code is ambiguous or already used by an existing client.'; }
                else { $ctx['parents'][$n] = $plannedCodes[0]; }
            } elseif ($existingCode) {
                continue;
            } else {
                $plannedNames = $ctx['names'][$key] ?? [];
                if (count($plannedNames) + count($existing) !== 1) {
                    $ctx['errors'][$n]['parent'] = 'Parent was not found or its name is ambiguous. Use a client code.';
                } elseif ($plannedNames) { $ctx['parents'][$n] = $plannedNames[0]; }
            }
        }
        $state = [];
        $visit = function ($n) use (&$visit, &$state, &$ctx) {
            if (($state[$n] ?? 0) === 2) { return; }
            if (($state[$n] ?? 0) === 1) { $ctx['errors'][$n]['parent'] = 'The file contains a client hierarchy cycle.'; return; }
            $state[$n] = 1;
            if (isset($ctx['parents'][$n])) { $visit($ctx['parents'][$n]); }
            $state[$n] = 2;
            $ctx['order'][] = $n;
        };
        foreach (array_keys($rows) as $n) { $visit($n); }
        return $ctx;
    }

    public static function orderRows(array $rows, array $ctx): array
    {
        return array_map(fn ($n) => $rows[$n], $ctx['order']);
    }

    private static function input(array $row, bool $preview = false): array
    {
        foreach (ClientRepository::fields() as $key => $field) {
            if (isset($row[$key]) && is_scalar($row[$key]) && str_contains($field['rules'], 'string')) { $row[$key] = (string) $row[$key]; }
        }
        $row['type'] = self::key($row['type'] ?? '');
        $value = trim((string) ($row['parent'] ?? ''));
        $row['parent_client_id'] = $value !== '' ? ClientRepository::resolve($value) : null;
        if (!$preview && $value !== '' && !$row['parent_client_id']) {
            throw new HttpException(422, 'Parent client is no longer available or its name is ambiguous.');
        }
        return $row;
    }

    public static function validate(array $row, array &$ctx): array
    {
        [, $errors] = ClientRepository::validate(self::input($row, true));
        // prepare() validates missing/ambiguous/same-file parents and detects cycles.
        return $errors;
    }

    public static function save(array $row, array &$ctx): int
    {
        return ClientRepository::save(self::input($row));
    }
}
