<?php
declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Core\HttpException;

final class ContactImport
{
    public static function columns(): array
    {
        $columns = [
            'owner_type' => ['label' => 'Contact for', 'help' => 'vendor, client or other. Empty means vendor.'],
            'owner' => ['label' => 'Owner', 'aliases' => ['vendor / owner', 'vendor', 'vendor name', 'supplier', 'supplier name', 'client', 'client code', 'client name', 'owner'],
                'help' => 'Existing vendor/client code or unambiguous name. Import owners first. Leave empty for other contacts.'],
        ];
        foreach (ContactRepository::fields() as $key => $field) {
            if (in_array($key, ['owner_type', 'owner_id'], true)) { continue; }
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required'), 'aliases' => [$key]];
        }
        $columns['name']['aliases'] = ['name', 'contact person name', 'contact person'];
        $columns['mobile']['aliases'] = ['mobile number', 'contact mobile'];
        $columns['is_primary']['help'] = 'Yes/No. Only one primary per owner. Replacing a primary requires contact edit permission.';
        return $columns;
    }

    private static function input(array $row): array
    {
        foreach (ContactRepository::fields() as $key => $field) {
            if (isset($row[$key]) && is_scalar($row[$key]) && str_contains($field['rules'], 'string')) { $row[$key] = (string) $row[$key]; }
        }
        $row['owner_type'] = strtolower(trim((string) ($row['owner_type'] ?? ''))) ?: 'vendor';
        $row['owner_id'] = $row['owner_type'] === 'other' ? null : ContactRepository::resolveOwner($row['owner_type'], trim((string) ($row['owner'] ?? '')));
        $row['is_primary'] = in_array(strtolower(trim((string) ($row['is_primary'] ?? ''))), ['yes', 'y', 'true', '1'], true) ? 1 : 0;
        return $row;
    }

    public static function validate(array $row, array &$ctx): array
    {
        $input = self::input($row);
        [, $errors] = ContactRepository::validate($input);
        if ($input['owner_type'] !== 'other' && !$input['owner_id']) {
            $errors['owner'] = 'Owner was not found or its name is ambiguous. Use an existing owner code.';
            unset($errors['owner_id']);
        }
        if (!in_array(strtolower(trim((string) ($row['is_primary'] ?? ''))), ['', 'yes', 'no', 'y', 'n', 'true', 'false', '1', '0'], true)) {
            $errors['is_primary'] = 'Primary must be Yes or No.';
        }
        if ($input['is_primary'] && $input['owner_id']) {
            $group = $input['owner_type'] . ':' . $input['owner_id'];
            if (isset($ctx['primaries'][$group])) { $errors['is_primary'] = 'More than one primary contact for this owner in the file.'; }
            $ctx['primaries'][$group] = true;
            if (!can('contacts.edit') && array_filter(ContactRepository::forOwner($input['owner_type'], $input['owner_id']), fn ($c) => $c['is_primary'])) {
                $errors['is_primary'] = 'Replacing the current primary contact requires edit permission.';
            }
        }
        return $errors;
    }

    public static function save(array $row, array &$ctx): int
    {
        $errors = self::validate($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        return ContactRepository::save(self::input($row));
    }
}
