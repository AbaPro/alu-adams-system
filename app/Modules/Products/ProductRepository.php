<?php
declare(strict_types=1);
namespace App\Modules\Products;
use App\Core\{Audit, Auth, CatalogRepository, DB, HttpException, Validator};
use App\Modules\Materials\MaterialRepository;
final class ProductRepository extends CatalogRepository
{
    protected const TABLE = 'products';
    protected const ENTITY = 'product';
    public const REFERENCES = ['system_id' => 'systems', 'default_finish_id' => 'finishes'];
    public const CHILDREN = ['product_bom' => ['product_id', 'product_bom']];
    public const CATEGORIES = ['window' => 'Window', 'door' => 'Door', 'curtain_wall' => 'Curtain wall', 'cladding' => 'Cladding', 'skylight' => 'Skylight', 'railing' => 'Railing', 'other' => 'Other'];
    public static function fields(bool $options = false): array
    {
        $fields = [
            'code' => ['label' => 'Product code', 'rules' => 'required|string|max:60', 'help' => 'For example TYPE 103.'],
            'name' => ['label' => 'Product name', 'rules' => 'required|string|max:190'],
            'category' => ['label' => 'Category', 'rules' => 'required|string|in:' . implode(',', array_keys(self::CATEGORIES)), 'options' => self::CATEGORIES],
            'system_id' => ['label' => 'System', 'rules' => 'required|int|min_value:1'],
            'default_finish_id' => ['label' => 'Default finish', 'rules' => 'nullable|int|min_value:1'],
            'default_glass' => ['label' => 'Default glass', 'rules' => 'nullable|string|max:190', 'help' => 'For example 6 mm clear.'],
            'description' => ['label' => 'Description', 'rules' => 'nullable|string|max:5000', 'textarea' => true],
        ];
        if ($options) { foreach (self::REFERENCES as $key => $table) { $fields[$key]['options'] = self::referenceOptions($table); } }
        return $fields;
    }
    public static function materialOptions(): array
    {
        [$sql, $params] = MaterialRepository::scope('materials.view', 'm');
        return array_column(DB::all("SELECT m.id, CONCAT(m.code, ' · ', m.name) AS label FROM materials m WHERE m.deleted_at IS NULL AND m.is_active = 1 AND ($sql) ORDER BY m.name", $params), 'label', 'id');
    }
    public const BASES = ['fixed'=>'Fixed per piece', 'width_m'=>'Width in metres', 'height_m'=>'Height in metres', 'perimeter_m'=>'Perimeter in metres', 'area_m2'=>'Area in square metres'];
    public static function bomFields(bool $options = false): array
    {
        $fields = ['material_id' => ['label' => 'Material', 'rules' => 'required|int|min_value:1'],
            'qty_per_unit' => ['label' => 'Quantity coefficient (stock unit)', 'rules' => 'required|decimal|min_value:0.001|max_value:99999999999.999', 'type' => 'number', 'min' => '0.001', 'step' => '0.001'],
            'quantity_basis' => ['label'=>'Quantity basis','rules'=>'required|string|in:' . implode(',',array_keys(self::BASES)), 'options'=>self::BASES,'default'=>'fixed','help'=>'Coefficient × selected dimension for one piece. Dimensions use metres; results use the material stock unit. Choose coefficients that match that unit.'],
            'cut_angle' => ['label' => 'Cut angle / ends', 'rules' => 'nullable|string|max:30', 'help' => 'For example 45–45 or 90–90.'],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:2000', 'textarea' => true]];
        if ($options) { $fields['material_id']['options'] = self::materialOptions(); }
        return $fields;
    }
    public static function bom(int $id, bool $lock = false): array
    {
        if (!self::find($id)) { throw new HttpException(404, 'Product not found.'); }
        [$sql, $params] = MaterialRepository::scope('materials.view', 'm');
        return DB::all("SELECT b.*, m.code AS material_code, m.name AS material_name, m.is_active, u.code AS unit_code FROM product_bom b JOIN materials m ON m.id=b.material_id JOIN units u ON u.id=m.unit_id WHERE b.product_id=? AND b.deleted_at IS NULL AND m.deleted_at IS NULL AND ($sql) ORDER BY m.code" . ($lock ? ' FOR UPDATE' : ''), [$id, ...$params]);
    }
    public static function bomLine(int $id, int $line): ?array
    {
        if (!self::find($id, 'products.edit')) { return null; }
        $row = DB::one('SELECT * FROM product_bom WHERE id=? AND product_id=? AND deleted_at IS NULL', [$line, $id]);
        return $row && MaterialRepository::find((int) $row['material_id']) ? $row : null;
    }
    public static function validateBom(array $input, int $id, ?int $line = null): array
    {
        $input['quantity_basis']=$input['quantity_basis'] ?? 'fixed';
        $fields = self::bomFields();
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        if (!empty($data['material_id'])) {
            $material = MaterialRepository::find($data['material_id']);
            if (!$material || !$material['is_active']) { $errors['material_id'] = 'Select an accessible, active material.'; }
            if (DB::value('SELECT id FROM product_bom WHERE product_id=? AND material_id=? AND deleted_at IS NULL AND id<>?', [$id, $data['material_id'], $line ?? 0])) { $errors['material_id'] = 'Material is already in this bill of materials.'; }
        }
        if (isset($data['qty_per_unit']) && !preg_match('/^\d+(?:\.\d{1,3})?$/', (string) $data['qty_per_unit'])) { $errors['qty_per_unit'] = 'Quantity must have at most three decimal places.'; }
        return [$data, $errors];
    }
    public static function saveBom(int $id, array $input, ?int $line = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($id, $input, $line, $reason) {
            self::raw($id, 'products.edit', true) ?? throw new HttpException(404, 'Product not found.');
            $before = $line ? self::bomLine($id, $line) : null;
            if ($line && !$before) { throw new HttpException(404, 'BOM line not found.'); }
            [$data, $errors] = self::validateBom($input, $id, $line);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if (!DB::one('SELECT id FROM materials WHERE id=? AND is_active=1 AND deleted_at IS NULL FOR UPDATE', [$data['material_id']])) { throw new HttpException(422, 'Material is no longer available.'); }
            try {
                if ($line) { DB::update('product_bom', $data + ['updated_by' => Auth::id()], 'id=?', [$line]); Audit::updated('product_bom', $line, $before, $data, $reason); }
                else { $line = DB::insert('product_bom', $data + ['product_id' => $id, 'created_by' => Auth::id()]); Audit::created('product_bom', $line, $data + ['product_id' => $id]); }
            } catch (\PDOException $e) { if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Material is already in this bill of materials.'); } throw $e; }
            return $line;
        });
    }
    public static function deleteBom(int $id, int $line, string $reason): void
    {
        DB::transaction(function () use ($id, $line, $reason) {
            self::raw($id, 'products.edit', true) ?? throw new HttpException(404, 'Product not found.');
            $before = self::bomLine($id, $line) ?? throw new HttpException(404, 'BOM line not found.');
            DB::update('product_bom', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id=?', [$line]); Audit::deleted('product_bom', $line, $before, $reason);
        });
    }
}
