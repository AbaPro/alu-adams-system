<?php
return [
    'key' => 'roles',
    'name' => 'Roles',
    'order' => 810,
    'menu' => [
        ['group' => 'admin', 'label' => 'Roles & permissions', 'icon' => 'shield-check', 'route' => 'roles.index', 'permission' => 'roles.view', 'order' => 2],
    ],
    'permissions' => [
        'roles.view' => ['View roles and permissions', 'roles' => ['system_admin', 'hr']],
        'roles.manage' => ['Create and edit roles', 'roles' => ['system_admin'], 'sensitive' => true],
    ],
    'search' => [
        'role' => ['label' => 'Roles', 'icon' => 'shield-check', 'rebuild' => fn () => array_map(
            fn ($r) => [(int) $r['id'], $r['name'], $r['description'], $r['slug'], route('roles.edit', ['id' => $r['id']]), 'roles.view'],
            App\Core\DB::all('SELECT * FROM roles WHERE deleted_at IS NULL')
        )],
    ],
    'routes' => [
        ['GET',  '/roles',               'RoleController@index',   'roles.view',   'roles.index'],
        ['GET',  '/roles/create',        'RoleController@create',  'roles.manage', 'roles.create'],
        ['POST', '/roles',               'RoleController@store',   'roles.manage', 'roles.store'],
        ['GET',  '/roles/{id}',          'RoleController@edit',    'roles.view',   'roles.edit'],
        ['POST', '/roles/{id}',          'RoleController@update',  'roles.manage', 'roles.update'],
        ['POST', '/roles/{id}/clone',    'RoleController@duplicate', 'roles.manage', 'roles.clone'],
        ['POST', '/roles/{id}/delete',   'RoleController@destroy', 'roles.manage', 'roles.delete'],
    ],
    'lists' => [
        'roles' => [
            'title' => 'Roles',
            'permission' => 'roles.view',
            'id' => 'r.id',
            'from' => 'roles r',
            'where' => 'r.deleted_at IS NULL',
            'default_sort' => ['name', 'asc'],
            'row_url' => fn ($row) => route('roles.edit', ['id' => $row['__id']]),
            'columns' => [
                'name' => ['label' => 'Role', 'sql' => 'r.name', 'searchable' => true],
                'description' => ['label' => 'Description', 'sql' => 'r.description', 'searchable' => true],
                'is_super' => ['label' => 'Access', 'sql' => 'r.is_super', 'map' => ['1' => ['Full access', 'brand'], '0' => ['Custom', 'neutral']]],
                'permissions' => ['label' => 'Permissions', 'sql' => '(SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id)', 'type' => 'number'],
                'users' => ['label' => 'Users', 'sql' => '(SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL)', 'type' => 'number'],
            ],
        ],
    ],
];
