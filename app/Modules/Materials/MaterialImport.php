<?php
declare(strict_types=1);
namespace App\Modules\Materials;

use App\Core\HttpException;

final class MaterialImport
{
    public static function columns(bool $supplier = false): array
    {
        $fields = $supplier ? MaterialRepository::supplierFields() : MaterialRepository::fields();
        $columns = [];
        if ($supplier) { $columns['material_code'] = ['label' => 'Material code', 'required' => true, 'aliases' => ['material', 'art no'], 'help' => 'Existing accessible material code.']; }
        foreach ($fields as $key => $field) {
            $columns[$key] = ['label' => $field['label'], 'required' => str_contains($field['rules'], 'required') && !isset($field['default']), 'aliases' => [$key],
                'help' => isset($field['options']) ? 'Allowed: ' . implode(', ', array_keys($field['options'])) : ''];
            if (isset(MaterialRepository::REFERENCES[$key]) || $key === 'vendor_id') { $columns[$key]['help'] = 'Existing code or unambiguous name (category/system: name). Import lookups and vendors first.'; }
            if (in_array($key, MaterialRepository::PRICE_FIELDS, true)) { $columns[$key]['help'] .= ' Requires material price permission. Leave blank to omit.'; }
            if (isset($field['default'])) { $columns[$key]['help'] .= ' Empty uses default: ' . ($key === 'is_active' ? 'Yes' : $field['default']) . '.'; }
        }
        if (!$supplier) {
            $columns['code']['aliases'] = ['code', 'art no', 'art number', 'item code'];
            $columns['name']['aliases'] = ['name', 'description', 'material name'];
            $columns['unit_id']['aliases'] = ['unit', 'unit code'];
            $columns['default_vendor_id']['aliases'] = ['vendor', 'vendor code', 'vendor name', 'supplier'];
            $columns['vendor_item_code']['aliases'] = ['vendor item code', 'vendor code for this item', "vendor's code for this item"];
            $columns['min_stock']['aliases'] = ['minimum stock level', 'minimum stock', 'min stock'];
            $columns['length']['aliases'] = ['bar length', 'bar length m', 'length'];
            $columns['weight_per_m']['aliases'] = ['weight per metre', 'weight per meter', 'kg/m'];
            $columns['last_price']['aliases'] = ['last price', 'price'];
            $columns['price_unit']['aliases'] = ['price basis'];
        }
        return $columns;
    }

    private static function input(array $row, bool $supplier): array
    {
        $fields = $supplier ? MaterialRepository::supplierFields() : MaterialRepository::fields();
        foreach ($fields as $key => $field) {
            if (($row[$key] ?? '') === '' || ($row[$key] ?? null) === null) {
                if (isset($field['default'])) { $row[$key] = $field['default']; }
            }
            if (isset($row[$key]) && is_scalar($row[$key]) && str_contains($field['rules'], 'string')) { $row[$key] = (string) $row[$key]; }
            if (isset($field['options'])) {
                $value = mb_strtolower(trim((string) ($row[$key] ?? '')));
                $aliases = ['per kg' => 'per_kg', 'per kg.' => 'per_kg', 'per unit' => 'per_unit', 'per stock unit' => 'per_unit', 'per pcs' => 'per_unit', 'per m' => 'per_m', 'per metre' => 'per_m'];
                $row[$key] = $key === 'price_unit' ? ($aliases[$value] ?? $value) : $value;
            }
        }
        $refs = $supplier ? ['vendor_id' => 'vendors'] : MaterialRepository::REFERENCES;
        foreach ($refs as $key => $table) {
            $value = trim((string) ($row[$key] ?? ''));
            $row[$key] = $value !== '' ? MaterialRepository::resolveReference($table, $value) : null;
            if ($value !== '' && !$row[$key]) { throw new HttpException(422, $fields[$key]['label'] . ' was not found or its name is ambiguous. Use a code where available.'); }
        }
        if ($supplier && isset($row['last_price_date']) && is_numeric($row['last_price_date'])) {
            $row['last_price_date'] = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $row['last_price_date'])->format('Y-m-d');
        }
        if (!$supplier) { $row['is_active'] = in_array(strtolower(trim((string) ($row['is_active'] ?? 1))), ['yes', 'y', 'true', '1'], true) ? 1 : 0; }
        return $row;
    }

    public static function validate(array $row, array &$ctx): array
    {
        try { $input = self::input($row, false); } catch (HttpException $e) { return ['reference' => $e->getMessage()]; }
        [, $errors] = MaterialRepository::validate($input);
        if (!in_array(strtolower(trim((string) ($row['is_active'] ?? ''))), ['', 'yes', 'no', 'y', 'n', 'true', 'false', '1', '0'], true)) { $errors['is_active'] = 'Active must be Yes or No.'; }
        $code = mb_strtolower(trim((string) ($row['code'] ?? '')));
        if (isset($ctx['codes'][$code])) { $errors['code'] = 'Material code repeated in the file.'; }
        $ctx['codes'][$code] = true;
        return $errors;
    }

    public static function save(array $row, array &$ctx): int
    {
        $errors = self::validate($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        return MaterialRepository::save(self::input($row, false));
    }

    public static function validateSupplier(array $row, array &$ctx): array
    {
        try { $input = self::input($row, true); } catch (HttpException $e) { return ['reference' => $e->getMessage()]; }
        $id = MaterialRepository::resolve(trim((string) ($row['material_code'] ?? '')));
        if (!$id || !MaterialRepository::find($id, 'materials.edit')) { return ['material_code' => 'Select an accessible material you can edit.']; }
        [, $errors] = MaterialRepository::validateSupplier($input, $id);
        $key = $id . ':' . ($input['vendor_id'] ?? 0);
        if (isset($ctx['suppliers'][$key])) { $errors['vendor_id'] = 'Material/vendor pair repeated in the file.'; }
        $ctx['suppliers'][$key] = true;
        return $errors;
    }

    public static function saveSupplier(array $row, array &$ctx): int
    {
        $errors = self::validateSupplier($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        return MaterialRepository::saveSupplier(MaterialRepository::resolve(trim((string) $row['material_code'])), self::input($row, true));
    }
}
