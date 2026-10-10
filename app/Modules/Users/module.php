<?php
use App\Core\DB;

return [
    'key' => 'users',
    'name' => 'Users',
    'order' => 800,
    'menu' => [
        ['group' => 'admin', 'label' => 'Users', 'icon' => 'users', 'route' => 'users.index', 'permission' => 'users.view', 'order' => 1],
    ],
    'permissions' => [
        'users.view' => ['View users', 'roles' => ['system_admin', 'hr']],
        'users.create' => ['Create users', 'roles' => ['system_admin']],
        'users.edit' => ['Edit users', 'roles' => ['system_admin']],
        'users.delete' => ['Delete users', 'roles' => ['system_admin'], 'sensitive' => true],
        'users.export' => ['Export users', 'roles' => ['system_admin', 'hr']],
        'users.reset_password' => ['Reset passwords and end sessions', 'roles' => ['system_admin'], 'sensitive' => true],
        'users.manage_permissions' => ['Grant/deny individual permissions', 'roles' => ['system_admin'], 'sensitive' => true],
        'users.set_ip_exempt' => ['Mark users as IP-exempt', 'sensitive' => true],
        'users.import' => ['Import users from Excel', 'roles' => ['system_admin'], 'sensitive' => true],
    ],
    'imports' => [
        'users' => [
            'label' => 'Users',
            'icon' => 'users',
            'description' => 'People who sign in, with role and department. Temporary passwords are generated.',
            'permission' => 'users.import',
            'entry_route' => 'users.index',
            'columns' => App\Modules\Users\UserImport::columns(),
            'validate' => [App\Modules\Users\UserImport::class, 'validate'],
            'save' => [App\Modules\Users\UserImport::class, 'save'],
        ],
    ],
    'search' => [
        'user' => ['label' => 'Users', 'icon' => 'user', 'rebuild' => fn () => array_map(
            fn ($u) => App\Modules\Users\UserRepository::searchRow($u),
            DB::all('SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.deleted_at IS NULL')
        )],
    ],
    'attachments' => [
        'user' => ['view' => 'users.view', 'manage' => 'users.edit'],
    ],
    'routes' => [
        ['GET',  '/users',                      'UserController@index',          'users.view',   'users.index'],
        ['GET',  '/users/create',               'UserController@create',         'users.create', 'users.create'],
        ['POST', '/users',                      'UserController@store',          'users.create', 'users.store'],
        ['GET',  '/users/{id}',                 'UserController@show',           'users.view',   'users.show'],
        ['GET',  '/users/{id}/edit',            'UserController@edit',           'users.edit',   'users.edit'],
        ['POST', '/users/{id}',                 'UserController@update',         'users.edit',   'users.update'],
        ['POST', '/users/{id}/delete',          'UserController@destroy',        'users.delete', 'users.delete'],
        ['POST', '/users/{id}/reset-password',  'UserController@resetPassword',  'users.reset_password', 'users.reset_password'],
        ['POST', '/users/{id}/revoke-sessions', 'UserController@revokeSessions', 'users.reset_password', 'users.revoke_sessions'],
        ['POST', '/users/{id}/overrides',       'UserController@addOverride',    'users.manage_permissions', 'users.overrides.add'],
        ['POST', '/users/{id}/overrides/{override_id}/delete', 'UserController@removeOverride', 'users.manage_permissions', 'users.overrides.remove'],
    ],
    'lists' => [
        'users' => [
            'title' => 'Users',
            'permission' => 'users.view',
            'export_permission' => 'users.export',
            'id' => 'u.id',
            'from' => 'users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN departments d ON d.id = u.department_id',
            'where' => 'u.deleted_at IS NULL',
            'default_sort' => ['name', 'asc'],
            'row_url' => fn ($row) => route('users.show', ['id' => $row['__id']]),
            'columns' => [
                'name' => ['label' => 'Name', 'sql' => 'u.name', 'searchable' => true],
                'username' => ['label' => 'Username', 'sql' => 'u.username', 'searchable' => true, 'type' => 'code'],
                'email' => ['label' => 'Email', 'sql' => 'u.email', 'searchable' => true, 'type' => 'email'],
                'phone' => ['label' => 'Phone', 'sql' => 'u.phone', 'searchable' => true, 'visible' => false],
                'job_title' => ['label' => 'Job title', 'sql' => 'u.job_title', 'searchable' => true, 'visible' => false],
                'role' => ['label' => 'Role', 'sql' => 'r.name', 'searchable' => true],
                'department' => ['label' => 'Department', 'sql' => 'd.name'],
                'is_active' => ['label' => 'Status', 'sql' => 'u.is_active', 'map' => ['1' => ['Active', 'success'], '0' => ['Disabled', 'neutral']]],
                'ip_exempt' => ['label' => 'IP exempt', 'sql' => 'u.ip_exempt', 'type' => 'bool', 'visible' => false],
                'last_login_at' => ['label' => 'Last login', 'sql' => 'u.last_login_at', 'type' => 'datetime'],
                'created_at' => ['label' => 'Created', 'sql' => 'u.created_at', 'type' => 'date', 'visible' => false],
            ],
            'filters' => [
                'role_id' => ['label' => 'Role', 'type' => 'multiselect', 'sql' => 'u.role_id',
                    'options' => fn () => array_column(DB::all('SELECT id, name FROM roles WHERE deleted_at IS NULL ORDER BY name'), 'name', 'id')],
                'department_id' => ['label' => 'Department', 'type' => 'select', 'sql' => 'u.department_id',
                    'options' => fn () => array_column(DB::all('SELECT id, name FROM departments WHERE deleted_at IS NULL ORDER BY name'), 'name', 'id')],
                'is_active' => ['label' => 'Status', 'type' => 'select', 'sql' => 'u.is_active', 'options' => ['1' => 'Active', '0' => 'Disabled']],
                'last_login' => ['label' => 'Last login', 'type' => 'date_range', 'sql' => 'u.last_login_at'],
            ],
        ],
    ],
];
