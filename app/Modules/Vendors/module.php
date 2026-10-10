<?php
use App\Modules\Vendors\{VendorImport, VendorRepository};

$viewRoles = ['system_admin', 'supply_chain_manager', 'purchasing', 'estimation', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'supply_chain_manager', 'purchasing', 'data_entry'];
$columns = [];
foreach (VendorRepository::fields(false) as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "v.`$key`", 'searchable' => str_contains($field['rules'], 'string'),
        'visible' => in_array($key, ['code', 'name', 'category', 'phone', 'email', 'city'], true)];
    if ($key === 'code') { $columns[$key]['type'] = 'code'; }
    if ($key === 'credit_limit') { $columns[$key]['type'] = 'money'; }
}
$columns['is_approved_supplier'] = ['label' => 'Approved supplier', 'sql' => 'v.is_approved_supplier', 'map' => ['1' => ['Approved', 'success'], '0' => ['Not approved', 'neutral']]];
$columns['created_at'] = ['label' => 'Created', 'sql' => 'v.created_at', 'type' => 'date', 'visible' => false];
return [
    'key' => 'vendors', 'name' => 'Vendors', 'order' => 100,
    'menu' => [['group' => 'master_data', 'label' => 'Vendors', 'icon' => 'building-store', 'route' => 'vendors.index', 'permission' => 'vendors.view', 'order' => 1]],
    'permissions' => [
        'vendors.view' => ['View vendors', 'roles' => $viewRoles],
        'vendors.create' => ['Create vendors', 'roles' => $editRoles],
        'vendors.edit' => ['Edit vendors and manage scans', 'roles' => $editRoles],
        'vendors.delete' => ['Delete unused vendors', 'roles' => ['system_admin', 'supply_chain_manager'], 'sensitive' => true],
        'vendors.approve' => ['Approve or revoke suppliers', 'roles' => ['supply_chain_manager'], 'sensitive' => true],
        'vendors.export' => ['Export vendors', 'roles' => ['system_admin', 'supply_chain_manager', 'purchasing', 'finance_manager', 'accountant', 'hr']],
        'vendors.import' => ['Import vendors', 'roles' => ['system_admin', 'supply_chain_manager', 'purchasing'], 'sensitive' => true],
    ],
    'contact_owners' => ['vendor' => ['label' => 'Vendor', 'table' => 'vendors', 'code' => 'code', 'view' => 'vendors.view', 'route' => 'vendors.show']],
    'attachments' => ['vendor' => ['view' => 'vendors.view', 'manage' => 'vendors.edit', 'exists' => fn ($id) => VendorRepository::find($id) !== null]],
    'routes' => [
        ['GET', '/vendors', 'VendorController@index', 'vendors.view', 'vendors.index'],
        ['GET', '/vendors/create', 'VendorController@create', 'vendors.create', 'vendors.create'],
        ['POST', '/vendors', 'VendorController@store', 'vendors.create', 'vendors.store'],
        ['GET', '/vendors/{id}', 'VendorController@show', 'vendors.view', 'vendors.show'],
        ['GET', '/vendors/{id}/edit', 'VendorController@edit', 'vendors.edit', 'vendors.edit'],
        ['POST', '/vendors/{id}', 'VendorController@update', 'vendors.edit', 'vendors.update'],
        ['POST', '/vendors/{id}/delete', 'VendorController@destroy', 'vendors.delete', 'vendors.delete'],
        ['POST', '/vendors/{id}/approval', 'VendorController@approval', 'vendors.approve', 'vendors.approval'],
    ],
    'lists' => ['vendors' => [
        'title' => 'Vendors', 'permission' => 'vendors.view', 'export_permission' => 'vendors.export', 'id' => 'v.id', 'from' => 'vendors v',
        'where' => 'v.deleted_at IS NULL', 'default_sort' => ['name', 'asc'], 'columns' => $columns,
        'row_url' => fn ($r) => route('vendors.show', ['id' => $r['__id']]),
        'filters' => [
            'category' => ['label' => 'Category', 'type' => 'select', 'sql' => 'v.category', 'options' => fn () => VendorRepository::categories()],
            'approved' => ['label' => 'Approved supplier', 'type' => 'select', 'sql' => 'v.is_approved_supplier', 'options' => ['1' => 'Yes', '0' => 'No']],
            'city' => ['label' => 'City', 'type' => 'text', 'sql' => 'v.city'],
            'created_at' => ['label' => 'Created', 'type' => 'date_range', 'sql' => 'v.created_at'],
        ],
    ]],
    'search' => ['vendor' => ['label' => 'Vendors', 'icon' => 'building-store', 'rebuild' => [VendorRepository::class, 'searchRows']]],
    'imports' => ['vendors' => ['label' => 'Vendors', 'icon' => 'building-store', 'description' => 'Suppliers and registration details. Import contacts separately after vendors.',
        'permission' => 'vendors.import', 'entry_route' => 'vendors.index', 'columns' => VendorImport::columns(), 'validate' => [VendorImport::class, 'validate'], 'save' => [VendorImport::class, 'save']]],
    'setting_groups' => ['vendors' => ['label' => 'Vendors', 'icon' => 'building-store']],
    'settings' => [
        'vendors.categories' => ['group' => 'vendors', 'type' => 'list', 'label' => 'Vendor categories', 'default' => ['Aluminium', 'Glass', 'Accessories', 'Steel', 'Services', 'Other'], 'help' => 'One category per line. Add company-specific categories before importing them.'],
        'numbering.vendor' => ['group' => 'numbering', 'type' => 'string', 'label' => 'Vendor codes', 'default' => 'V-{seq:4}'],
    ],
];
