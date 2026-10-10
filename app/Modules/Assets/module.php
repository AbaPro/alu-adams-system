<?php
use App\Modules\Assets\{AssetImport, AssetRepository};
$viewRoles = ['system_admin', 'operation_manager', 'supply_chain_manager', 'purchasing', 'production_manager', 'production_supervisor', 'storekeeper', 'technical_office', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'operation_manager', 'supply_chain_manager', 'data_entry'];
$assigned = array_fill_keys(['production_manager', 'production_supervisor', 'storekeeper', 'technical_office'], 'assigned');
$columns = [];
foreach (AssetRepository::fields() as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "r.`$key`", 'searchable' => str_contains($field['rules'], 'string'), 'visible' => in_array($key, ['asset_code', 'name', 'category_id', 'location', 'custodian_user_id', 'status', 'warranty_until', 'next_maintenance_at'], true)];
    if (isset($field['options'])) { $columns[$key]['map'] = array_map('t', $field['options']); }
    if (($field['type'] ?? '') === 'date') { $columns[$key]['type'] = 'date'; }
    if ($key === 'purchase_value') { $columns[$key]['permission'] = 'assets.view_values'; $columns[$key]['type'] = 'money'; $columns[$key]['searchable'] = false; }
}
$columns['asset_code']['type'] = 'code';
foreach (['category_id' => 'cat.name', 'custodian_user_id' => 'u.name', 'vendor_id' => 'v.name'] as $key => $sql) { $columns[$key]['sql'] = $sql; $columns[$key]['searchable'] = true; }
$maintenanceColumns = ['asset_code' => ['label' => 'Asset code', 'sql' => 'r.asset_code', 'searchable' => true], 'asset_name' => ['label' => 'Asset name', 'sql' => 'r.name', 'searchable' => true],
    'date' => ['label' => 'Maintenance date', 'sql' => 'am.date', 'type' => 'date'], 'type' => ['label' => 'Maintenance type', 'sql' => 'am.type', 'searchable' => true],
    'cost' => ['label' => 'Cost', 'sql' => 'am.cost', 'type' => 'money', 'permission' => 'assets.view_values'], 'vendor' => ['label' => 'Vendor', 'sql' => 'v.name', 'searchable' => true],
    'next_due_at' => ['label' => 'Next maintenance date', 'sql' => 'am.next_due_at', 'type' => 'date'], 'notes' => ['label' => 'Notes', 'sql' => 'am.notes']];
return [
    'key' => 'assets', 'name' => 'Assets', 'order' => 150,
    'menu' => [['group' => 'master_data', 'label' => 'Assets', 'icon' => 'building-store', 'route' => 'assets.index', 'permission' => 'assets.view', 'order' => 6]],
    'permissions' => [
        'assets.view' => ['View assets and maintenance', 'roles' => $viewRoles, 'role_scopes' => $assigned],
        'assets.create' => ['Create assets', 'roles' => $editRoles], 'assets.edit' => ['Edit assets, maintenance and documents', 'roles' => $editRoles],
        'assets.delete' => ['Delete unused assets', 'roles' => ['system_admin', 'operation_manager'], 'sensitive' => true],
        'assets.export' => ['Export assets and maintenance', 'roles' => array_values(array_diff($viewRoles, ['data_entry'])), 'role_scopes' => $assigned],
        'assets.import' => ['Import assets', 'roles' => $editRoles, 'sensitive' => true],
        'assets.view_values' => ['View and enter asset values and maintenance costs', 'roles' => ['system_admin', 'operation_manager', 'supply_chain_manager', 'finance_manager', 'accountant', 'hr'], 'sensitive' => true],
    ],
    'routes' => [
        ['GET', '/asset-register', 'AssetController@index', 'assets.view', 'assets.index'],
        ['GET', '/asset-register/create', 'AssetController@create', 'assets.create', 'assets.create'],
        ['POST', '/asset-register', 'AssetController@store', 'assets.create', 'assets.store'],
        ['GET', '/asset-register/{id}', 'AssetController@show', 'assets.view', 'assets.show'],
        ['GET', '/asset-register/{id}/edit', 'AssetController@edit', 'assets.edit', 'assets.edit'],
        ['POST', '/asset-register/{id}', 'AssetController@update', 'assets.edit', 'assets.update'],
        ['POST', '/asset-register/{id}/delete', 'AssetController@destroy', 'assets.delete', 'assets.delete'],
        ['GET', '/asset-register/{id}/maintenance/create', 'AssetController@createMaintenance', 'assets.edit', 'assets.maintenance.create'],
        ['POST', '/asset-register/{id}/maintenance', 'AssetController@storeMaintenance', 'assets.edit', 'assets.maintenance.store'],
        ['GET', '/asset-register/{id}/maintenance/{link}/edit', 'AssetController@editMaintenance', 'assets.edit', 'assets.maintenance.edit'],
        ['POST', '/asset-register/{id}/maintenance/{link}', 'AssetController@updateMaintenance', 'assets.edit', 'assets.maintenance.update'],
        ['POST', '/asset-register/{id}/maintenance/{link}/delete', 'AssetController@deleteMaintenance', 'assets.edit', 'assets.maintenance.delete'],
    ],
    'attachments' => ['asset' => ['view' => 'assets.view', 'manage' => 'assets.edit', 'exists' => fn ($id) => AssetRepository::find($id) !== null, 'can_manage' => fn ($id) => AssetRepository::find($id, 'assets.edit') !== null]],
    'audit_fields' => ['asset' => ['purchase_value' => 'assets.view_values'], 'asset_maintenance' => ['cost' => 'assets.view_values']],
    'lists' => [
        'assets' => ['title' => 'Assets', 'permission' => 'assets.view', 'export_permission' => 'assets.export', 'id' => 'r.id',
            'from' => 'assets r JOIN asset_categories cat ON cat.id=r.category_id LEFT JOIN users u ON u.id=r.custodian_user_id LEFT JOIN vendors v ON v.id=r.vendor_id',
            'where' => function () { [$sql, $params] = AssetRepository::scope(); return ["r.deleted_at IS NULL AND ($sql)", $params]; }, 'export_scope' => fn () => AssetRepository::scope('assets.export'),
            'columns' => $columns, 'default_sort' => ['asset_code', 'asc'], 'row_url' => fn ($r) => route('assets.show', ['id' => $r['__id']]),
            'filters' => ['category_id' => ['label' => 'Category', 'type' => 'select', 'sql' => 'r.category_id', 'options' => fn () => AssetRepository::referenceOptions('asset_categories')],
                'custodian_user_id' => ['label' => 'Custodian', 'type' => 'select', 'sql' => 'r.custodian_user_id', 'options' => fn () => AssetRepository::referenceOptions('users')],
                'status' => ['label' => 'Status', 'type' => 'select', 'sql' => 'r.status', 'options' => AssetRepository::STATUSES],
                'location' => ['label' => 'Location', 'type' => 'text', 'sql' => 'r.location'], 'next_maintenance_at' => ['label' => 'Maintenance due', 'type' => 'date_range', 'sql' => 'r.next_maintenance_at']]],
        'asset_maintenance' => ['title' => 'Asset maintenance', 'permission' => 'assets.view', 'export_permission' => 'assets.export', 'id' => 'am.id',
            'from' => 'asset_maintenance am JOIN assets r ON r.id=am.asset_id LEFT JOIN vendors v ON v.id=am.vendor_id',
            'where' => function () { [$sql, $params] = AssetRepository::scope(); return ["r.deleted_at IS NULL AND am.deleted_at IS NULL AND ($sql)", $params]; }, 'export_scope' => fn () => AssetRepository::scope('assets.export'),
            'columns' => $maintenanceColumns, 'default_sort' => ['date', 'desc'], 'extra_select' => ['asset_id' => 'r.id'], 'row_url' => fn ($r) => route('assets.show', ['id' => $r['asset_id']]),
            'filters' => ['asset_id' => ['label' => 'Asset ID', 'type' => 'text', 'where' => fn ($v) => ['r.id=?', [(int) $v]]]]],
    ],
    'search' => ['asset' => ['label' => 'Assets', 'icon' => 'building-store', 'rebuild' => [AssetRepository::class, 'searchRows'], 'visibility' => [AssetRepository::class, 'searchVisibility']]],
    'imports' => ['assets' => ['label' => 'Assets', 'icon' => 'building-store', 'description' => 'Asset register with locations, custodians and maintenance/warranty dates. Import categories and vendors first.', 'permission' => 'assets.import', 'entry_route' => 'assets.index',
        'columns' => AssetImport::columns(), 'validate' => [AssetImport::class, 'validate'], 'save' => [AssetImport::class, 'save']]],
    'settings' => [
        'numbering.asset' => ['group' => 'numbering', 'type' => 'string', 'default' => 'AST-{seq:4}', 'label' => 'Asset codes'],
        'assets.maintenance_reminder_days' => ['group' => 'alarms', 'type' => 'list', 'default' => [7, 1, 0], 'label' => 'Asset maintenance reminder days', 'help' => 'Days before due date, from 0 to 365. Overdue maintenance remains active. Empty disables the rule.'],
        'assets.warranty_reminder_days' => ['group' => 'alarms', 'type' => 'list', 'default' => [30, 7, 1, 0], 'label' => 'Asset warranty reminder days', 'help' => 'Days before warranty end date, from 0 to 365. Empty disables the rule.'],
    ],
    'alarms' => [
        'asset_maintenance_due' => ['label' => 'Asset maintenance due', 'check' => fn () => AssetRepository::alarmItems('maintenance')],
        'asset_warranty_ending' => ['label' => 'Asset warranty ending', 'check' => fn () => AssetRepository::alarmItems('warranty')],
    ],
'deadlines'=>['assets'=>['rows'=>[AssetRepository::class,'deadlineRows']]],
];
