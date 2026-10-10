<?php
declare(strict_types=1);

namespace App\Modules\Vendors;

use App\Core\HttpException;

final class VendorImport
{
    public static function columns(): array
    {
        $columns = [];
        foreach (VendorRepository::fields(false) as $key => $field) {
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required') && $key !== 'payment_terms_days',
                'help' => $field['help'] ?? '', 'aliases' => [$key]];
        }
        $columns['name']['aliases'] = ['vendor', 'supplier', 'supplier name'];
        $columns['commercial_register_no']['aliases'] = ['commercial register no', 'cr no', 'cr'];
        $columns['tax_card_no']['aliases'] = ['tax card no', 'tax card'];
        $columns['is_approved_supplier'] = ['label' => 'Approved supplier?', 'aliases' => ['approved supplier', 'approved', 'approved supplier? (Y/N)'],
            'help' => 'Yes/No. Empty means No. Yes requires supplier approval permission.'];
        return $columns;
    }

    private static function input(array $row): array
    {
        foreach (VendorRepository::fields(false) as $key => $field) {
            if (str_contains($field['rules'], 'string') && isset($row[$key]) && is_scalar($row[$key])) { $row[$key] = (string) $row[$key]; }
        }
        if (($row['payment_terms_days'] ?? '') === '' || $row['payment_terms_days'] === null) { $row['payment_terms_days'] = 0; }
        return $row;
    }

    public static function approved(array $row): bool
    {
        return in_array(strtolower(trim((string) ($row['is_approved_supplier'] ?? ''))), ['yes', 'y', 'true', '1'], true);
    }

    public static function validate(array $row, array &$ctx): array
    {
        [$data, $errors] = VendorRepository::validate(self::input($row));
        $code = mb_strtolower(trim((string) ($data['code'] ?? '')));
        if ($code !== '') {
            if (isset($ctx['codes'][$code])) { $errors['code'] = 'Vendor code repeated in the file.'; }
            $ctx['codes'][$code] = true;
        }
        if (!in_array(strtolower(trim((string) ($row['is_approved_supplier'] ?? ''))), ['', 'yes', 'no', 'y', 'n', 'true', 'false', '1', '0'], true)) {
            $errors['is_approved_supplier'] = 'Approved supplier must be Yes or No.';
        } elseif (self::approved($row) && !can('vendors.approve')) {
            $errors['is_approved_supplier'] = 'You do not have supplier approval permission.';
        } elseif (self::approved($row) && !VendorRepository::registered($data)) {
            $errors['is_approved_supplier'] = 'Approved suppliers need commercial register and tax card numbers.';
        }
        return $errors;
    }

    public static function save(array $row, array &$ctx): int
    {
        $errors = self::validate($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        $id = VendorRepository::save(self::input($row));
        if (self::approved($row)) { VendorRepository::setApproved($id, true, 'Supplier approval supplied in the vendor import.'); }
        return $id;
    }
}
