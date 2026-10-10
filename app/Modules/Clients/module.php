<?php
use App\Modules\Clients\{ClientImport, ClientRepository};

$viewRoles = ['system_admin', 'commercial_director', 'sales', 'estimation', 'project_manager', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'commercial_director', 'sales', 'data_entry'];
$columns = [];
foreach (ClientRepository::fields() as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "c.`$key`", 'searchable' => str_contains($field['rules'], 'string'),
        'visible' => in_array($key, ['code', 'name', 'parent_client_id', 'type', 'phone', 'email'], true)];
}
$columns['code']['type'] = 'code';
$columns['parent_client_id']['sql'] = fn () => ClientRepository::parentNameSql();
$columns['type']['map'] = array_map(fn ($label) => [$label, 'neutral'], ClientRepository::TYPES);
$columns['created_at'] = ['label' => 'Created', 'sql' => 'c.created_at', 'type' => 'date', 'visible' => false];
return [
    'key' => 'clients', 'name' => 'Clients', 'order' => 120,
    'menu' => [['group' => 'master_data', 'label' => 'Clients', 'icon' => 'building', 'route' => 'clients.index', 'permission' => 'clients.view', 'order' => 3]],
    'permissions' => [
        'clients.view' => ['View clients and sub-clients', 'roles' => $viewRoles, 'role_scopes' => ['sales' => 'own']],
        'clients.create' => ['Create clients and sub-clients', 'roles' => $editRoles, 'role_scopes' => ['sales' => 'own']],
        'clients.edit' => ['Edit clients and manage documents', 'roles' => $editRoles, 'role_scopes' => ['sales' => 'own']],
        'clients.delete' => ['Delete unused clients', 'roles' => ['system_admin', 'commercial_director'], 'sensitive' => true],
        'clients.export' => ['Export clients', 'roles' => ['system_admin', 'commercial_director', 'finance_manager', 'accountant', 'hr']],
        'clients.import' => ['Import clients and sub-clients', 'roles' => ['system_admin', 'commercial_director'], 'sensitive' => true],
    ],
    'contact_owners' => ['client' => ['label' => 'Client', 'table' => 'clients', 'code' => 'code', 'view' => 'clients.view', 'route' => 'clients.show',
        'options' => fn () => ClientRepository::options(), 'resolve' => fn ($value) => ClientRepository::resolve($value),
        'can_assign' => fn ($id) => ClientRepository::find($id) !== null]],
    'attachments' => ['client' => ['view' => 'clients.view', 'manage' => 'clients.edit',
        'exists' => fn ($id) => ClientRepository::find($id) !== null,
        'can_manage' => fn ($id) => ClientRepository::find($id, 'clients.edit') !== null]],
    'routes' => [
        ['GET', '/clients', 'ClientController@index', 'clients.view', 'clients.index'],
        ['GET', '/clients/create', 'ClientController@create', 'clients.create', 'clients.create'],
        ['POST', '/clients', 'ClientController@store', 'clients.create', 'clients.store'],
        ['GET', '/clients/{id}/total', 'ClientController@total', 'clients.view', 'clients.total'],
        ['GET', '/clients/{id}', 'ClientController@show', 'clients.view', 'clients.show'],
        ['GET', '/clients/{id}/edit', 'ClientController@edit', 'clients.edit', 'clients.edit'],
        ['POST', '/clients/{id}', 'ClientController@update', 'clients.edit', 'clients.update'],
        ['POST', '/clients/{id}/delete', 'ClientController@destroy', 'clients.delete', 'clients.delete'],
    ],
    'lists' => ['clients' => ['title' => 'Clients', 'permission' => 'clients.view', 'export_permission' => 'clients.export',
        'id' => 'c.id', 'from' => 'clients c', 'where' => 'c.deleted_at IS NULL', 'default_sort' => ['name', 'asc'],
        'scope' => ['permission' => 'clients.view', 'owner' => 'c.created_by'], 'export_scope' => ['permission' => 'clients.export', 'owner' => 'c.created_by'],
        'columns' => $columns, 'row_url' => fn ($r) => route('clients.show', ['id' => $r['__id']]),
        'filters' => [
            'type' => ['label' => 'Type', 'type' => 'select', 'sql' => 'c.type', 'options' => ClientRepository::TYPES],
            'parent_client_id' => ['label' => 'Parent client', 'type' => 'select', 'sql' => 'c.parent_client_id', 'options' => fn () => ClientRepository::options()],
            'level' => ['label' => 'Level', 'type' => 'select', 'options' => ['main' => 'Main clients', 'sub' => 'Sub-clients'],
                'where' => fn ($value) => [$value === 'main' ? 'c.parent_client_id IS NULL' : 'c.parent_client_id IS NOT NULL', []]],
            'family_id' => ['label' => 'Client family (total)', 'type' => 'select', 'options' => fn () => ClientRepository::options(), 'where' => fn ($value) => ClientRepository::familyFilter($value)],
            'created_at' => ['label' => 'Created', 'type' => 'date_range', 'sql' => 'c.created_at'],
        ],
    ]],
    'search' => ['client' => ['label' => 'Clients', 'icon' => 'building', 'rebuild' => [ClientRepository::class, 'searchRows'], 'visibility' => [ClientRepository::class, 'searchVisibility']]],
    'imports' => ['clients' => ['label' => 'Clients', 'icon' => 'building', 'description' => 'Clients and sub-clients. Same-file parents are imported first automatically; import contacts separately.',
        'permission' => 'clients.import', 'entry_route' => 'clients.index', 'columns' => ClientImport::columns(),
        'prepare' => [ClientImport::class, 'prepare'], 'order_rows' => [ClientImport::class, 'orderRows'],
        'validate' => [ClientImport::class, 'validate'], 'save' => [ClientImport::class, 'save']]],
    'settings' => ['numbering.client' => ['group' => 'numbering', 'type' => 'string', 'label' => 'Client codes', 'default' => 'CL-{seq:4}']],
];
