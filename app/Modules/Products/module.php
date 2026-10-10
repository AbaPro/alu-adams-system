<?php
use App\Modules\Products\{ProductImport, ProductRepository};
use App\Modules\Materials\MaterialRepository;
$viewRoles = ['system_admin', 'operation_manager', 'technical_office', 'estimation', 'supply_chain_manager', 'purchasing', 'project_manager', 'storekeeper', 'production_manager', 'production_supervisor', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'operation_manager', 'technical_office', 'estimation', 'data_entry'];
$columns = [];
foreach (ProductRepository::fields() as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "r.`$key`", 'searchable' => str_contains($field['rules'], 'string'), 'visible' => !in_array($key, ['description', 'default_glass'], true)];
    if (isset($field['options'])) { $columns[$key]['map'] = array_map('t', $field['options']); }
}
$columns['code']['type'] = 'code';
$columns['system_id']['sql'] = 's.name'; $columns['system_id']['searchable'] = true;
$columns['default_finish_id']['sql'] = "CONCAT(f.code, ' · ', f.name)"; $columns['default_finish_id']['searchable'] = true;
$columns['created_at'] = ['label' => 'Created', 'sql' => 'r.created_at', 'type' => 'date', 'visible' => false];
return [
    'key' => 'products', 'name' => 'Products', 'order' => 140,
    'menu' => [['group' => 'master_data', 'label' => 'Products', 'icon' => 'stack', 'route' => 'products.index', 'permission' => 'products.view', 'order' => 5]],
    'permissions' => [
        'products.view' => ['View product catalog and BOM', 'roles' => $viewRoles],
        'products.create' => ['Create products', 'roles' => $editRoles],
        'products.edit' => ['Edit products, BOM and drawings', 'roles' => $editRoles],
        'products.delete' => ['Delete unused products', 'roles' => ['system_admin', 'operation_manager'], 'sensitive' => true],
        'products.export' => ['Export products and BOM', 'roles' => array_values(array_diff($viewRoles, ['data_entry']))],
        'products.import' => ['Import products and BOM', 'roles' => $editRoles, 'sensitive' => true],
    ],
    'routes' => [
        ['GET', '/products', 'ProductController@index', 'products.view', 'products.index'],
        ['GET', '/products/create', 'ProductController@create', 'products.create', 'products.create'],
        ['POST', '/products', 'ProductController@store', 'products.create', 'products.store'],
        ['GET', '/products/{id}', 'ProductController@show', 'products.view', 'products.show'],
        ['GET', '/products/{id}/edit', 'ProductController@edit', 'products.edit', 'products.edit'],
        ['POST', '/products/{id}', 'ProductController@update', 'products.edit', 'products.update'],
        ['POST', '/products/{id}/delete', 'ProductController@destroy', 'products.delete', 'products.delete'],
        ['GET', '/products/{id}/bom/create', 'ProductController@createBom', 'products.edit', 'products.bom.create'],
        ['POST', '/products/{id}/bom', 'ProductController@storeBom', 'products.edit', 'products.bom.store'],
        ['GET', '/products/{id}/bom/{link}/edit', 'ProductController@editBom', 'products.edit', 'products.bom.edit'],
        ['POST', '/products/{id}/bom/{link}', 'ProductController@updateBom', 'products.edit', 'products.bom.update'],
        ['POST', '/products/{id}/bom/{link}/delete', 'ProductController@deleteBom', 'products.edit', 'products.bom.delete'],
    ],
    'attachments' => ['product' => ['view' => 'products.view', 'manage' => 'products.edit', 'exists' => fn ($id) => ProductRepository::find($id) !== null, 'can_manage' => fn ($id) => ProductRepository::find($id, 'products.edit') !== null]],
    'lists' => [
        'products' => ['title' => 'Products', 'permission' => 'products.view', 'export_permission' => 'products.export', 'id' => 'r.id',
            'from' => 'products r JOIN systems s ON s.id=r.system_id LEFT JOIN finishes f ON f.id=r.default_finish_id', 'where' => 'r.deleted_at IS NULL',
            'scope' => ['permission' => 'products.view', 'owner' => 'r.created_by'], 'export_scope' => ['permission' => 'products.export', 'owner' => 'r.created_by'],
            'columns' => $columns, 'default_sort' => ['code', 'asc'], 'row_url' => fn ($r) => route('products.show', ['id' => $r['__id']]),
            'filters' => ['category' => ['label' => 'Category', 'type' => 'select', 'sql' => 'r.category', 'options' => ProductRepository::CATEGORIES],
                'system_id' => ['label' => 'System', 'type' => 'select', 'sql' => 'r.system_id', 'options' => fn () => ProductRepository::referenceOptions('systems')],
                'default_finish_id' => ['label' => 'Default finish', 'type' => 'select', 'sql' => 'r.default_finish_id', 'options' => fn () => ProductRepository::referenceOptions('finishes')]]],
        'product_bom' => ['title' => 'Product BOM', 'permission' => 'products.view', 'export_permission' => 'products.export', 'id' => 'b.id',
            'from' => 'product_bom b JOIN products r ON r.id=b.product_id JOIN materials m ON m.id=b.material_id JOIN units u ON u.id=m.unit_id',
            'where' => function () { [$sql, $params] = MaterialRepository::scope('materials.view', 'm'); return ["b.deleted_at IS NULL AND r.deleted_at IS NULL AND m.deleted_at IS NULL AND ($sql)", $params]; },
            'scope' => ['permission' => 'products.view', 'owner' => 'r.created_by'], 'export_scope' => ['permission' => 'products.export', 'owner' => 'r.created_by'],
            'columns' => ['product' => ['label' => 'Product', 'sql' => 'r.code', 'searchable' => true], 'material' => ['label' => 'Material code', 'sql' => 'm.code', 'searchable' => true],
                'description' => ['label' => 'Material name', 'sql' => 'm.name', 'searchable' => true], 'qty_per_unit' => ['label' => 'Quantity coefficient', 'sql' => 'b.qty_per_unit', 'type' => 'qty'],
                'quantity_basis'=>['label'=>'Quantity basis','sql'=>'b.quantity_basis','map'=>array_map('t',ProductRepository::BASES)],
                'unit' => ['label' => 'Stock unit', 'sql' => 'u.code'], 'cut_angle' => ['label' => 'Cut angle / ends', 'sql' => 'b.cut_angle'], 'notes' => ['label' => 'Notes', 'sql' => 'b.notes']],
            'default_sort' => ['material', 'asc'], 'extra_select' => ['product_id' => 'r.id'], 'row_url' => fn ($r) => route('products.show', ['id' => $r['product_id']]),
            'filters' => ['product_id' => ['label' => 'Product ID', 'type' => 'text', 'where' => fn ($v) => ['r.id=?', [(int) $v]]]]],
    ],
    'search' => ['product' => ['label' => 'Products', 'icon' => 'stack', 'rebuild' => [ProductRepository::class, 'searchRows'], 'visibility' => [ProductRepository::class, 'searchVisibility']]],
    'imports' => [
        'products' => ['label' => 'Products', 'icon' => 'stack', 'description' => 'Product catalog. Import systems and finishes first; drawings are uploaded on each product.', 'permission' => 'products.import', 'entry_route' => 'products.index',
            'columns' => ProductImport::columns(), 'validate' => [ProductImport::class, 'validate'], 'save' => [ProductImport::class, 'save']],
        'product_bom' => ['label' => 'Product BOM', 'icon' => 'stack', 'description' => 'Material coefficients per product with optional dimension basis, in the material stock unit. Requires edit access to existing products and view access to active materials.', 'permission' => 'products.import', 'entry_route' => 'products.index',
            'columns' => ProductImport::bomColumns(), 'validate' => [ProductImport::class, 'validateBom'], 'save' => [ProductImport::class, 'saveBom']],
    ],
];
