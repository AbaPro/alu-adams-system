<?php
declare(strict_types=1);
namespace App\Modules\Materials;

use App\Core\{Audit, Auth, DB, HttpException, Permission, Search, Validator};

final class MaterialRepository
{
    public const PRICE_FIELDS = ['last_price', 'price_unit', 'vat_rate', 'last_price_date'];
    public const PRICE_UNITS = ['per_kg' => 'Per kg', 'per_unit' => 'Per stock unit', 'per_m' => 'Per metre'];
    public const GLASS_TYPES = ['clear' => 'Clear', 'reflective' => 'Reflective', 'laminated' => 'Laminated', 'double' => 'Double'];
    public const REFERENCES = ['category_id' => 'material_categories', 'system_id' => 'systems', 'unit_id' => 'units', 'default_vendor_id' => 'vendors', 'finish_id' => 'finishes'];

    public static function fields(bool $withOptions = false): array
    {
        $qty = ['rules' => 'nullable|decimal|min_value:0|max_value:99999999999.999', 'type' => 'number', 'min' => 0, 'step' => '0.001'];
        $fields = [
            'code' => ['label' => 'Code / Art No.', 'rules' => 'required|string|max:80', 'help' => 'Material identifier or catalogue article number.'],
            'die_no' => ['label' => 'Die no.', 'rules' => 'nullable|string|max:80', 'help' => 'Profile die identifier, if different from the article number.'],
            'brand' => ['label' => 'Brand', 'rules' => 'nullable|string|max:80', 'help' => 'Maker of the item (El Sherif, Alumil, Reynaers…), which can differ from the supplier.'],
            'name' => ['label' => 'Description', 'rules' => 'required|string|max:190'],
            'category_id' => ['label' => 'Category', 'rules' => 'required|int|min_value:1'],
            'system_id' => ['label' => 'System', 'rules' => 'nullable|int|min_value:1'],
            'unit_id' => ['label' => 'Stock unit', 'rules' => 'required|int|min_value:1'],
            'default_vendor_id' => ['label' => 'Default vendor', 'rules' => 'required|int|min_value:1'],
            'vendor_item_code' => ['label' => 'Default vendor item code', 'rules' => 'nullable|string|max:100'],
            'finish_id' => ['label' => 'Finish', 'rules' => 'nullable|int|min_value:1'],
            'colour' => ['label' => 'Colour', 'rules' => 'nullable|string|max:100'],
            'width' => ['label' => 'Width (mm)'] + $qty,
            'length' => ['label' => 'Bar / sheet length (m)'] + $qty,
            'thickness' => ['label' => 'Thickness (mm)'] + $qty,
            'weight_per_m' => ['label' => 'Weight per metre (kg/m)'] + $qty,
            'glass_type' => ['label' => 'Glass type', 'rules' => 'nullable|string|in:' . implode(',', array_keys(self::GLASS_TYPES)), 'options' => self::GLASS_TYPES],
            'min_stock' => ['label' => 'Minimum stock', 'rules' => 'required|decimal|min_value:0|max_value:99999999999.999', 'default' => 0] + $qty,
            'reorder_qty' => ['label' => 'Reorder quantity', 'rules' => 'required|decimal|min_value:0|max_value:99999999999.999', 'default' => 0] + $qty,
            'last_price' => ['label' => 'Reference last price', 'rules' => 'nullable|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0],
            'price_unit' => ['label' => 'Reference price basis', 'rules' => 'nullable|string|in:' . implode(',', array_keys(self::PRICE_UNITS)), 'options' => self::PRICE_UNITS],
            'vat_rate' => ['label' => 'VAT rate (%)', 'rules' => 'nullable|decimal|min_value:0|max_value:100', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'max' => 100],
            'is_active' => ['label' => 'Active', 'rules' => 'bool', 'default' => 1],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:5000', 'textarea' => true],
        ];
        if ($withOptions) { foreach (self::REFERENCES as $key => $table) { $fields[$key]['options'] = self::referenceOptions($table); } }
        return $fields;
    }

    public static function visibleFields(bool $withOptions = false): array
    {
        $fields = self::fields($withOptions);
        return can('materials.view_prices') ? $fields : array_diff_key($fields, array_flip(self::PRICE_FIELDS));
    }

    public static function supplierFields(bool $withOptions = false): array
    {
        $all = self::fields();
        $fields = ['vendor_id' => ['label' => 'Vendor', 'rules' => 'required|int|min_value:1'],
            'vendor_item_code' => ['label' => 'Vendor item code', 'rules' => 'nullable|string|max:100'],
            'last_price' => array_replace($all['last_price'], ['label' => 'Supplier last price']),
            'price_unit' => array_replace($all['price_unit'], ['label' => 'Supplier price basis']),
            'last_price_date' => ['label' => 'Price date', 'rules' => 'nullable|date', 'type' => 'date'],
            'lead_time_days' => ['label' => 'Lead time (days)', 'rules' => 'nullable|int|min_value:0|max_value:3650', 'type' => 'number', 'min' => 0, 'max' => 3650]];
        if ($withOptions) { $fields['vendor_id']['options'] = self::referenceOptions('vendors'); }
        return $fields;
    }

    public static function visibleSupplierFields(bool $withOptions = false): array
    {
        $fields = self::supplierFields($withOptions);
        return can('materials.view_prices') ? $fields : array_diff_key($fields, array_flip(self::PRICE_FIELDS));
    }

    public static function scope(string $permission = 'materials.view', string $alias = 'm'): array
    {
        return Permission::scopeSql($permission, ['owner' => "$alias.created_by"]);
    }

    private static function raw(int $id, string $permission, bool $lock = false): ?array
    {
        [$sql, $params] = self::scope($permission);
        return DB::one("SELECT m.* FROM materials m WHERE m.id = ? AND m.deleted_at IS NULL AND ($sql)" . ($lock ? ' FOR UPDATE' : ''), [$id, ...$params]);
    }

    public static function publicRow(array $row): array
    {
        return can('materials.view_prices') ? $row : array_diff_key($row, array_flip(self::PRICE_FIELDS));
    }

    public static function find(int $id, string $permission = 'materials.view'): ?array
    {
        $row = self::raw($id, $permission);
        return $row ? self::publicRow($row) : null;
    }

    public static function referenceOptions(string $table): array
    {
        if (!in_array($table, self::REFERENCES, true)) { throw new \InvalidArgumentException('Unsupported material reference.'); }
        $label = in_array($table, ['units', 'finishes', 'vendors'], true) ? "CONCAT(code, ' · ', name)" : 'name';
        return array_column(DB::all("SELECT id, $label AS label FROM `$table` WHERE deleted_at IS NULL ORDER BY name"), 'label', 'id');
    }

    public static function resolveReference(string $table, string $value): ?int
    {
        if (!in_array($table, self::REFERENCES, true)) { throw new \InvalidArgumentException('Unsupported material reference.'); }
        if (in_array($table, ['units', 'finishes', 'vendors'], true)) {
            $id = DB::value("SELECT id FROM `$table` WHERE code = ? AND deleted_at IS NULL", [$value]);
            if ($id) { return (int) $id; }
        }
        $rows = DB::all("SELECT id FROM `$table` WHERE name = ? AND deleted_at IS NULL", [$value]);
        return count($rows) === 1 ? (int) $rows[0]['id'] : null;
    }

    public static function resolve(string $code): ?int
    {
        [$sql, $params] = self::scope();
        $id = DB::value("SELECT m.id FROM materials m WHERE m.code = ? AND m.deleted_at IS NULL AND ($sql)", [$code, ...$params]);
        return $id ? (int) $id : null;
    }

    private static function validateFields(array $input, array $fields): array
    {
        $rules = array_map(fn ($f) => $f['rules'], $fields);
        $forbidden = [];
        if (!can('materials.view_prices')) {
            foreach (self::PRICE_FIELDS as $key) {
                if (isset($input[$key]) && $input[$key] !== '') { $forbidden[$key] = 'You do not have material price permission.'; }
                unset($rules[$key]);
            }
        }
        [$data, $errors] = Validator::make($input, $rules, array_map(fn ($f) => $f['label'], $fields));
        $errors += $forbidden;
        foreach ($data as $key => $value) {
            if ($value !== null && isset($fields[$key]) && str_contains($fields[$key]['rules'], 'decimal')) {
                $precision = in_array($key, ['last_price', 'vat_rate'], true) ? 2 : 3;
                if (!preg_match('/^\d+(?:\.\d{1,' . $precision . '})?$/', (string) $value)) { $errors[$key] = $fields[$key]['label'] . " must have at most $precision decimal places."; }
            }
        }
        if (isset($data['last_price']) && empty($data['price_unit'])) { $errors['price_unit'] = 'Select a price basis when supplying a price.'; }
        return [$data, $errors];
    }

    public static function validate(array $input, ?int $id = null): array
    {
        [$data, $errors] = self::validateFields($input, self::fields());
        if (isset($data['code']) && DB::value('SELECT id FROM materials WHERE code = ? AND deleted_at IS NULL AND id <> ?', [$data['code'], $id ?? 0])) { $errors['code'] = 'Material code is already taken.'; }
        foreach (self::REFERENCES as $key => $table) {
            if (!empty($data[$key]) && !DB::value("SELECT id FROM `$table` WHERE id = ? AND deleted_at IS NULL", [$data[$key]])) { $errors[$key] = 'Select an active ' . strtolower(self::fields()[$key]['label']) . '.'; }
        }
        return [$data, $errors];
    }

    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            $before = $id ? self::raw($id, 'materials.edit', true) : null;
            if ($id && !$before) { throw new HttpException(404, 'Material not found.'); }
            if (!$id && !can('materials.create') && !can('materials.import')) { throw new HttpException(403, 'You cannot create materials.'); }
            [$data, $errors] = self::validate($input, $id);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($before && (int) $data['unit_id'] !== (int) $before['unit_id']
                && DB::one('SELECT id FROM stock_movements WHERE material_id = ? LIMIT 1 FOR UPDATE', [$id])) {
                throw new HttpException(409, 'Stock unit cannot change after inventory movements have been recorded.');
            }
            // References lock before the write so a concurrent lookup/vendor deletion cannot leave a live orphan.
            $locks = [];
            foreach (self::REFERENCES as $key => $table) { if (!empty($data[$key])) { $locks[$table . ':' . $data[$key]] = [$table, $data[$key]]; } }
            ksort($locks);
            foreach ($locks as [$table, $target]) {
                if (!DB::one("SELECT id FROM `$table` WHERE id = ? AND deleted_at IS NULL FOR UPDATE", [$target])) { throw new HttpException(422, 'A selected record is no longer available.'); }
            }
            try {
                if ($id) { DB::update('materials', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]); Audit::updated('material', $id, $before, $data, $reason); }
                else { $id = DB::insert('materials', $data + ['created_by' => Auth::id()]); Audit::created('material', $id, $data); }
                $supplier = DB::one('SELECT * FROM material_vendors WHERE material_id = ? AND vendor_id = ? AND deleted_at IS NULL FOR UPDATE', [$id, $data['default_vendor_id']]);
                $code = ['vendor_item_code' => $data['vendor_item_code']];
                if ($supplier) {
                    DB::update('material_vendors', $code + ['updated_by' => Auth::id()], 'id = ?', [$supplier['id']]);
                    Audit::updated('material_vendor', (int) $supplier['id'], $supplier, $code, $reason);
                } else {
                    $linkData = $code + ['material_id' => $id, 'vendor_id' => $data['default_vendor_id']];
                    $link = DB::insert('material_vendors', $linkData + ['created_by' => Auth::id()]); Audit::created('material_vendor', $link, $linkData);
                }
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Material code or supplier link is already taken.'); }
                throw $e;
            }
            self::reindex($id);
            return $id;
        });
    }

    public static function suppliers(int $id): array
    {
        if (!self::find($id)) { throw new HttpException(404, 'Material not found.'); }
        return array_map([self::class, 'publicRow'], DB::all('SELECT mv.*, v.code AS vendor_code, v.name AS vendor_name FROM material_vendors mv JOIN vendors v ON v.id = mv.vendor_id WHERE mv.material_id = ? AND mv.deleted_at IS NULL AND v.deleted_at IS NULL ORDER BY v.name', [$id]));
    }

    public static function supplier(int $material, int $link): ?array
    {
        if (!self::find($material, 'materials.edit')) { return null; }
        $row = DB::one('SELECT * FROM material_vendors WHERE id = ? AND material_id = ? AND deleted_at IS NULL', [$link, $material]);
        return $row ? self::publicRow($row) : null;
    }

    public static function validateSupplier(array $input, int $material, ?int $link = null): array
    {
        [$data, $errors] = self::validateFields($input, self::supplierFields());
        if (!empty($data['vendor_id'])) {
            if (!DB::value('SELECT id FROM vendors WHERE id = ? AND deleted_at IS NULL', [$data['vendor_id']])) { $errors['vendor_id'] = 'Select an active vendor.'; }
            if (DB::value('SELECT id FROM material_vendors WHERE material_id = ? AND vendor_id = ? AND deleted_at IS NULL AND id <> ?', [$material, $data['vendor_id'], $link ?? 0])) { $errors['vendor_id'] = 'This vendor is already linked to the material.'; }
        }
        return [$data, $errors];
    }

    public static function saveSupplier(int $material, array $input, ?int $link = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($material, $input, $link, $reason) {
            $record = self::raw($material, 'materials.edit', true) ?? throw new HttpException(404, 'Material not found.');
            $before = $link ? DB::one('SELECT * FROM material_vendors WHERE id = ? AND material_id = ? AND deleted_at IS NULL FOR UPDATE', [$link, $material]) : null;
            if ($link && !$before) { throw new HttpException(404, 'Supplier link not found.'); }
            [$data, $errors] = self::validateSupplier($input, $material, $link);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($before && (int) $before['vendor_id'] === (int) $record['default_vendor_id'] && (int) $data['vendor_id'] !== (int) $before['vendor_id']) { throw new HttpException(409, 'Change the default vendor on the material before reassigning this link.'); }
            if (!DB::one('SELECT id FROM vendors WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$data['vendor_id']])) { throw new HttpException(422, 'Vendor is no longer available.'); }
            try {
                if ($link) { DB::update('material_vendors', $data + ['updated_by' => Auth::id()], 'id = ?', [$link]); Audit::updated('material_vendor', $link, $before, $data, $reason); }
                else { $link = DB::insert('material_vendors', $data + ['material_id' => $material, 'created_by' => Auth::id()]); Audit::created('material_vendor', $link, $data + ['material_id' => $material]); }
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'This vendor is already linked to the material.'); } throw $e;
            }
            if ((int) $data['vendor_id'] === (int) $record['default_vendor_id']) {
                DB::update('materials', ['vendor_item_code' => $data['vendor_item_code'], 'updated_by' => Auth::id()], 'id = ?', [$material]);
                Audit::updated('material', $material, $record, ['vendor_item_code' => $data['vendor_item_code']], $reason);
            }
            self::reindex($material);
            return $link;
        });
    }

    public static function deleteSupplier(int $material, int $link, string $reason): void
    {
        DB::transaction(function () use ($material, $link, $reason) {
            $record = self::raw($material, 'materials.edit', true) ?? throw new HttpException(404, 'Material not found.');
            $before = DB::one('SELECT * FROM material_vendors WHERE id = ? AND material_id = ? AND deleted_at IS NULL FOR UPDATE', [$link, $material]) ?? throw new HttpException(404, 'Supplier link not found.');
            if ((int) $before['vendor_id'] === (int) $record['default_vendor_id']) { throw new HttpException(409, 'Change the default vendor before removing its link.'); }
            DB::update('material_vendors', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$link]); Audit::deleted('material_vendor', $link, $before, $reason);
            self::reindex($material);
        });
    }

    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $before = self::raw($id, 'materials.delete', true) ?? throw new HttpException(404, 'Material not found.');
            $refs = DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', ['materials', 'id']);
            foreach ($refs as $ref) {
                if ($ref['TABLE_NAME'] === 'material_vendors') { continue; }
                $table = str_replace('`', '``', $ref['TABLE_NAME']); $column = str_replace('`', '``', $ref['COLUMN_NAME']);
                $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$ref['TABLE_NAME'], 'deleted_at']);
                if (DB::one("SELECT id FROM `$table` WHERE `$column` = ?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$id])) { throw new HttpException(409, 'This material is used by linked records. Reassign them first.'); }
            }
            foreach (DB::all('SELECT * FROM material_vendors WHERE material_id = ? AND deleted_at IS NULL FOR UPDATE', [$id]) as $link) {
                DB::update('material_vendors', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$link['id']]); Audit::deleted('material_vendor', (int) $link['id'], $link, $reason);
            }
            DB::update('materials', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]); Audit::deleted('material', $id, $before, $reason); Search::remove('material', $id);
        });
    }

    public static function searchRow(array $row): array
    {
        $codes = $row['supplier_codes'] ?? implode(' ', array_column(DB::all('SELECT vendor_item_code FROM material_vendors WHERE material_id = ? AND deleted_at IS NULL', [$row['id']]), 'vendor_item_code'));
        return [(int) $row['id'], $row['name'], $row['code'] . ($row['is_active'] ? '' : ' · ' . t('Inactive')),
            implode(' ', array_filter([$row['die_no'], $row['brand'] ?? null, $row['colour'], $row['vendor_item_code'], $codes])), route('materials.show', ['id' => $row['id']]), 'materials.view'];
    }

    public static function reindex(int $id): void
    {
        $row = DB::one('SELECT * FROM materials WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row) { Search::index('material', ...self::searchRow($row)); } else { Search::remove('material', $id); }
    }

    public static function searchRows(): array
    {
        return array_map([self::class, 'searchRow'], DB::all("SELECT m.*, (SELECT GROUP_CONCAT(mv.vendor_item_code SEPARATOR ' ') FROM material_vendors mv WHERE mv.material_id = m.id AND mv.deleted_at IS NULL) AS supplier_codes FROM materials m WHERE m.deleted_at IS NULL"));
    }

    public static function searchVisibility(): array
    {
        [$sql, $params] = self::scope();
        return ["entity_id IN (SELECT m.id FROM materials m WHERE m.deleted_at IS NULL AND ($sql))", $params];
    }
}
