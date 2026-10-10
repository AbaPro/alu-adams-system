<?php
declare(strict_types=1);
namespace App\Modules\Products;
use App\Core\{CatalogImport, HttpException};
use App\Modules\Materials\MaterialRepository;
final class ProductImport extends CatalogImport
{
    protected const REPOSITORY = ProductRepository::class;
    public static function columns(): array
    {
        $columns = parent::columns();
        $columns['name']['aliases'] = ['name', 'name / description'];
        $columns['default_finish_id']['aliases'] = ['finish', 'default finish'];
        return $columns;
    }
    public static function bomColumns(): array
    {
        $columns = ['product_code' => ['label' => 'Product code', 'required' => true, 'help' => 'Existing accessible product code.']];
        foreach (ProductRepository::bomFields() as $key => $field) {
            $columns[$key] = ['label' => $field['label'], 'required' => $key !== 'quantity_basis' && str_contains($field['rules'], 'required'), 'aliases' => [$key], 'help' => $field['help'] ?? ''];
        }
        $columns['material_id']['help'] = 'Existing accessible active material code / art no.';
        $columns['qty_per_unit']['aliases'] = ['quantity', 'qty', 'qty per unit'];
        return $columns;
    }
    private static function bomInput(array $row): array
    {
        $row['quantity_basis']=trim((string)($row['quantity_basis'] ?? '')) ?: 'fixed';
        $row['material_id'] = MaterialRepository::resolve(trim((string) ($row['material_id'] ?? '')));
        foreach (['cut_angle', 'notes'] as $key) { if (isset($row[$key]) && is_scalar($row[$key])) { $row[$key] = (string) $row[$key]; } }
        return $row;
    }
    public static function validateBom(array $row, array &$ctx): array
    {
        $id = ProductRepository::resolve(trim((string) ($row['product_code'] ?? '')));
        if (!$id || !ProductRepository::find($id, 'products.edit')) { return ['product_code' => 'Select a product you can edit.']; }
        $input = self::bomInput($row); [, $errors] = ProductRepository::validateBom($input, $id);
        $key = $id . ':' . ($input['material_id'] ?? 0);
        if (isset($ctx['bom'][$key])) { $errors['material_id'] = 'Product/material pair repeated in the file.'; }
        $ctx['bom'][$key] = true; return $errors;
    }
    public static function saveBom(array $row, array &$ctx): int
    {
        $errors = self::validateBom($row, $ctx);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        return ProductRepository::saveBom(ProductRepository::resolve(trim((string) $row['product_code'])), self::bomInput($row));
    }
}
