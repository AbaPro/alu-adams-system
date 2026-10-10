<?php
use App\Modules\Materials\{MaterialImport, MaterialRepository};

$viewRoles = ['system_admin', 'supply_chain_manager', 'purchasing', 'estimation', 'operation_manager', 'technical_office', 'project_manager', 'storekeeper', 'production_manager', 'production_supervisor', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'supply_chain_manager', 'purchasing', 'data_entry'];
$columns = [];
foreach (MaterialRepository::fields() as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "m.`$key`", 'searchable' => str_contains($field['rules'], 'string'),
        'visible' => in_array($key, ['code', 'name', 'category_id', 'unit_id', 'default_vendor_id', 'length', 'min_stock', 'last_price', 'is_active'], true)];
    if ($key === 'code') { $columns[$key]['type'] = 'code'; }
    if (str_contains($field['rules'], 'decimal')) { $columns[$key]['type'] = $key === 'last_price' ? 'money' : 'qty'; }
    if (isset($field['options'])) { $columns[$key]['map'] = array_map('t', $field['options']); }
    if (in_array($key, MaterialRepository::PRICE_FIELDS, true)) { $columns[$key]['permission'] = 'materials.view_prices'; $columns[$key]['searchable'] = false; }
}
foreach (['category_id' => 'cat.name', 'unit_id' => 'u.code', 'system_id' => 's.name', 'default_vendor_id' => 'v.name', 'finish_id' => "CONCAT(f.code, ' · ', f.name)"] as $key => $sql) { $columns[$key]['sql'] = $sql; $columns[$key]['searchable'] = true; }
$columns['supplier_codes'] = ['label' => 'All supplier item codes', 'sql' => "(SELECT GROUP_CONCAT(mv.vendor_item_code ORDER BY mv.id SEPARATOR ', ') FROM material_vendors mv WHERE mv.material_id = m.id AND mv.deleted_at IS NULL)", 'searchable' => true, 'visible' => false];
$columns['is_active']['type'] = 'bool';
$columns['created_at'] = ['label' => 'Created', 'sql' => 'm.created_at', 'type' => 'date', 'visible' => false];
$supplierColumns = ['material_code' => ['label' => 'Material', 'sql' => 'm.code', 'searchable' => true],
    'vendor' => ['label' => 'Vendor', 'sql' => 'v.name', 'searchable' => true]];
foreach (MaterialRepository::supplierFields() as $key => $field) {
    if ($key === 'vendor_id') { continue; }
    $supplierColumns[$key] = ['label' => $field['label'], 'sql' => "mv.`$key`", 'searchable' => $key === 'vendor_item_code'];
    if (in_array($key, MaterialRepository::PRICE_FIELDS, true)) { $supplierColumns[$key]['permission'] = 'materials.view_prices'; }
    if ($key === 'last_price') { $supplierColumns[$key]['type'] = 'money'; }
    if ($key === 'last_price_date') { $supplierColumns[$key]['type'] = 'date'; }
    if ($key === 'price_unit') { $supplierColumns[$key]['map'] = array_map('t', MaterialRepository::PRICE_UNITS); }
}
return [
    'key' => 'materials', 'name' => 'Materials', 'order' => 130,
    'menu' => [['group' => 'master_data', 'label' => 'Materials', 'icon' => 'stack', 'route' => 'materials.index', 'permission' => 'materials.view', 'order' => 4]],
    'permissions' => [
        'materials.view' => ['View materials and supplier codes', 'roles' => $viewRoles],
        'materials.create' => ['Create materials', 'roles' => $editRoles],
        'materials.edit' => ['Edit materials, supplier links and documents', 'roles' => $editRoles],
        'materials.delete' => ['Delete unused materials', 'roles' => ['system_admin', 'supply_chain_manager'], 'sensitive' => true],
        'materials.export' => ['Export materials and supplier links', 'roles' => array_values(array_diff($viewRoles, ['data_entry']))],
        'materials.import' => ['Import materials and supplier links', 'roles' => $editRoles, 'sensitive' => true],
        'materials.view_prices' => ['View and enter material/supplier prices', 'roles' => ['system_admin', 'supply_chain_manager', 'purchasing', 'estimation', 'operation_manager', 'technical_office', 'finance_manager', 'accountant', 'hr'], 'sensitive' => true],
    ],
    'attachments' => ['material' => ['view' => 'materials.view', 'manage' => 'materials.edit',
        'exists' => fn ($id) => MaterialRepository::find($id) !== null, 'can_manage' => fn ($id) => MaterialRepository::find($id, 'materials.edit') !== null]],
    'audit_fields' => ['material' => array_fill_keys(MaterialRepository::PRICE_FIELDS, 'materials.view_prices'), 'material_vendor' => array_fill_keys(MaterialRepository::PRICE_FIELDS, 'materials.view_prices')],
    'routes' => [
        ['GET', '/materials', 'MaterialController@index', 'materials.view', 'materials.index'],
        ['GET', '/materials/create', 'MaterialController@create', 'materials.create', 'materials.create'],
        ['POST', '/materials', 'MaterialController@store', 'materials.create', 'materials.store'],
        ['GET', '/materials/{id}', 'MaterialController@show', 'materials.view', 'materials.show'],
        ['GET', '/materials/{id}/edit', 'MaterialController@edit', 'materials.edit', 'materials.edit'],
        ['POST', '/materials/{id}', 'MaterialController@update', 'materials.edit', 'materials.update'],
        ['POST', '/materials/{id}/delete', 'MaterialController@destroy', 'materials.delete', 'materials.delete'],
        ['GET', '/materials/{id}/vendors/create', 'MaterialController@createSupplier', 'materials.edit', 'materials.suppliers.create'],
        ['POST', '/materials/{id}/vendors', 'MaterialController@storeSupplier', 'materials.edit', 'materials.suppliers.store'],
        ['GET', '/materials/{id}/vendors/{link}/edit', 'MaterialController@editSupplier', 'materials.edit', 'materials.suppliers.edit'],
        ['POST', '/materials/{id}/vendors/{link}', 'MaterialController@updateSupplier', 'materials.edit', 'materials.suppliers.update'],
        ['POST', '/materials/{id}/vendors/{link}/delete', 'MaterialController@deleteSupplier', 'materials.edit', 'materials.suppliers.delete'],
    ],
    'lists' => [
        'materials' => ['title' => 'Materials', 'permission' => 'materials.view', 'export_permission' => 'materials.export', 'id' => 'm.id',
            'from' => 'materials m JOIN material_categories cat ON cat.id = m.category_id JOIN units u ON u.id = m.unit_id JOIN vendors v ON v.id = m.default_vendor_id LEFT JOIN systems s ON s.id = m.system_id LEFT JOIN finishes f ON f.id = m.finish_id',
            'where' => 'm.deleted_at IS NULL', 'default_sort' => ['code', 'asc'], 'scope' => ['permission' => 'materials.view', 'owner' => 'm.created_by'], 'export_scope' => ['permission' => 'materials.export', 'owner' => 'm.created_by'],
            'columns' => $columns, 'row_url' => fn ($r) => route('materials.show', ['id' => $r['__id']]),
            'filters' => [
                'category_id' => ['label' => 'Category', 'type' => 'select', 'sql' => 'm.category_id', 'options' => fn () => MaterialRepository::referenceOptions('material_categories')],
                'unit_id' => ['label' => 'Unit', 'type' => 'select', 'sql' => 'm.unit_id', 'options' => fn () => MaterialRepository::referenceOptions('units')],
                'system_id' => ['label' => 'System', 'type' => 'select', 'sql' => 'm.system_id', 'options' => fn () => MaterialRepository::referenceOptions('systems')],
                'vendor_id' => ['label' => 'Any supplier', 'type' => 'select', 'options' => fn () => MaterialRepository::referenceOptions('vendors'), 'where' => fn ($value) => ['EXISTS (SELECT 1 FROM material_vendors mv WHERE mv.material_id = m.id AND mv.vendor_id = ? AND mv.deleted_at IS NULL)', [(int) $value]]],
                'finish_id' => ['label' => 'Finish', 'type' => 'select', 'sql' => 'm.finish_id', 'options' => fn () => MaterialRepository::referenceOptions('finishes')],
                'is_active' => ['label' => 'Status', 'type' => 'select', 'sql' => 'm.is_active', 'options' => ['1' => 'Active', '0' => 'Inactive']],
            ]],
        'material_vendors' => ['title' => 'Material suppliers', 'permission' => 'materials.view', 'export_permission' => 'materials.export', 'id' => 'mv.id',
            'from' => 'material_vendors mv JOIN materials m ON m.id = mv.material_id JOIN vendors v ON v.id = mv.vendor_id', 'where' => 'm.deleted_at IS NULL AND mv.deleted_at IS NULL AND v.deleted_at IS NULL',
            'scope' => ['permission' => 'materials.view', 'owner' => 'm.created_by'], 'export_scope' => ['permission' => 'materials.export', 'owner' => 'm.created_by'],
            'columns' => $supplierColumns, 'default_sort' => ['vendor', 'asc'], 'row_url' => fn ($r) => route('materials.show', ['id' => $r['material_id']]), 'extra_select' => ['material_id' => 'm.id'],
            'filters' => ['material_id' => ['label' => 'Material ID', 'type' => 'text', 'where' => fn ($value) => ['m.id = ?', [(int) $value]]]]],
    ],
    'search' => ['material' => ['label' => 'Materials', 'icon' => 'stack', 'rebuild' => [MaterialRepository::class, 'searchRows'], 'visibility' => [MaterialRepository::class, 'searchVisibility']]],
    'imports' => [
        'materials' => ['label' => 'Materials', 'icon' => 'stack', 'description' => 'Material specifications. Import lookups and vendors first. Stock balances are loaded with the inventory ledger.',
            'permission' => 'materials.import', 'entry_route' => 'materials.index', 'columns' => MaterialImport::columns(), 'validate' => [MaterialImport::class, 'validate'], 'save' => [MaterialImport::class, 'save']],
        'material_vendors' => ['label' => 'Material suppliers', 'icon' => 'building-store', 'description' => 'Additional suppliers for existing editable materials. Default supplier codes are managed on the material.',
            'permission' => 'materials.import', 'entry_route' => 'materials.index', 'columns' => MaterialImport::columns(true), 'validate' => [MaterialImport::class, 'validateSupplier'], 'save' => [MaterialImport::class, 'saveSupplier']],
    ],
];
