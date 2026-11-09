<?php
declare(strict_types=1);

namespace App\Modules\Lookups;

use App\Core\HttpException;

/** Trusted identifiers and field metadata shared by forms, lists and imports. */
final class LookupDefinition
{
    public static function all(): array
    {
        $name = ['label' => 'Name', 'rules' => 'required|string|max:120'];
        $manager = ['label' => 'Manager', 'rules' => 'nullable|int', 'reference' => 'users'];
        return [
            'departments' => ['label' => 'Departments', 'fields' => ['name' => $name, 'manager_user_id' => $manager]],
            'units' => ['label' => 'Units', 'fields' => [
                'code' => ['label' => 'Code', 'rules' => 'required|string|max:30'], 'name' => $name,
                'decimals' => ['label' => 'Decimal places', 'rules' => 'required|int|min_value:0|max_value:3', 'default' => 0],
            ]],
            'finishes' => ['label' => 'Finishes (RAL)', 'fields' => [
                'code' => ['label' => 'Code', 'rules' => 'required|string|max:30'], 'name' => $name,
                'type' => ['label' => 'Type', 'rules' => 'required|string|in:powder,anodize,mill', 'options' => ['powder' => 'Powder coating', 'anodize' => 'Anodized', 'mill' => 'Mill finish']],
            ]],
            'systems' => ['label' => 'Systems', 'fields' => [
                'name' => $name, 'vendor_id' => ['label' => 'Vendor', 'rules' => 'nullable|int', 'reference' => 'vendors'],
                'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:2000', 'textarea' => true],
            ]],
            'material_categories' => ['label' => 'Material categories', 'fields' => [
                'name' => $name, 'parent_id' => ['label' => 'Parent category', 'rules' => 'nullable|int', 'reference' => 'material_categories'],
            ]],
            'asset_categories' => ['label' => 'Asset categories', 'fields' => ['name' => $name]],
            'warehouses' => ['label' => 'Warehouses', 'fields' => [
                'name' => $name, 'location' => ['label' => 'Location', 'rules' => 'nullable|string|max:255'],
                'manager_user_id' => $manager, 'is_factory_store' => ['label' => 'Factory store', 'rules' => 'bool'],
                'category_id' => ['label' => 'Store category (only this material category and its sub-categories; empty for any)', 'rules' => 'nullable|int', 'reference' => 'material_categories'],
                'project_id' => ['label' => 'Project store (issues only to this project; empty for a company store)', 'rules' => 'nullable|int', 'reference' => 'projects'],
            ]],
        ];
    }

    public static function get(string $type): array
    {
        return self::all()[$type] ?? throw new HttpException(404, 'Lookup not found.');
    }

    public static function entity(string $type): string
    {
        self::get($type);
        return 'lookup_' . $type;
    }
}
