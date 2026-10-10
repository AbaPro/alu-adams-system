<?php
use App\Modules\Projects\{ProjectImport, ProjectRepository};
$viewRoles = ['system_admin', 'ceo', 'commercial_director', 'operation_manager', 'project_manager', 'technical_office', 'site_engineer', 'estimation', 'supply_chain_manager', 'purchasing', 'storekeeper', 'production_manager', 'production_supervisor', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'operation_manager', 'project_manager', 'data_entry'];
$assigned = array_fill_keys(['project_manager', 'technical_office', 'site_engineer', 'production_supervisor'], 'assigned');
$columns = [];
foreach (ProjectRepository::fields() as $key => $field) {
    $columns[$key] = ['label' => $field['label'], 'sql' => "r.`$key`", 'searchable' => str_contains($field['rules'], 'string'), 'visible' => in_array($key, ['code', 'name', 'client_id', 'project_manager_id', 'stage', 'status', 'planned_end_date'], true)];
    if (isset($field['options'])) { $columns[$key]['map'] = array_map('t', $field['options']); }
    if (($field['type'] ?? '') === 'date') { $columns[$key]['type'] = 'date'; }
}
$columns['code']['type'] = 'code';
foreach (['client_id', 'sub_client_id'] as $key) { $columns[$key]['sql'] = fn () => ProjectRepository::clientNameSql($key); $columns[$key]['searchable'] = true; }
$columns['project_manager_id']['sql'] = 'u.name'; $columns['project_manager_id']['searchable'] = true;
$columns['operation_manager_id']['sql'] = 'o.name'; $columns['operation_manager_id']['searchable'] = true;
$lists = ['projects' => ['title' => 'Projects', 'permission' => 'projects.view', 'export_permission' => 'projects.export', 'id' => 'r.id',
    'from' => 'projects r JOIN users u ON u.id=r.project_manager_id LEFT JOIN users o ON o.id=r.operation_manager_id',
    'where' => function () { [$sql, $params] = ProjectRepository::scope(); return ["r.deleted_at IS NULL AND ($sql)", $params]; }, 'export_scope' => fn () => ProjectRepository::scope('projects.export'),
    'columns' => $columns, 'default_sort' => ['code', 'asc'], 'row_url' => fn ($r) => route('projects.show', ['id' => $r['__id']]),
    'filters' => ['status' => ['label' => 'Status', 'type' => 'select', 'sql' => 'r.status', 'options' => ProjectRepository::STATUSES],
        'stage' => ['label' => 'Stage', 'type' => 'select', 'sql' => 'r.stage', 'options' => ProjectRepository::STAGES],
        'client_id' => ['label' => 'Client', 'type' => 'select', 'sql' => 'r.client_id', 'options' => fn () => ProjectRepository::referenceOptions('clients')],
        'project_manager_id' => ['label' => 'Project manager', 'type' => 'select', 'sql' => 'r.project_manager_id', 'options' => fn () => ProjectRepository::referenceOptions('users')],
        'planned_end_date' => ['label' => 'Planned end date', 'type' => 'date_range', 'sql' => 'r.planned_end_date']]]];
foreach (['zones', 'members'] as $kind) {
    $childColumns = ['project' => ['label' => 'Project', 'sql' => 'r.code', 'searchable' => true]];
    if ($kind === 'zones') {
        $childColumns += ['code' => ['label' => 'Zone code', 'sql' => 'ch.code', 'searchable' => true], 'name' => ['label' => 'Zone name', 'sql' => 'ch.name', 'searchable' => true], 'parent' => ['label' => 'Parent zone', 'sql' => 'p.code']];
        $from = 'project_zones ch JOIN projects r ON r.id=ch.project_id LEFT JOIN project_zones p ON p.id=ch.parent_id';
    } else {
        $childColumns += ['user_name' => ['label' => 'Team member', 'sql' => 'u.name', 'searchable' => true], 'role_in_project' => ['label' => 'Role in project', 'sql' => 'ch.role_in_project', 'searchable' => true]];
        $from = 'project_members ch JOIN projects r ON r.id=ch.project_id JOIN users u ON u.id=ch.user_id';
    }
    $lists['project_' . $kind] = ['title' => $kind === 'zones' ? 'Project zones' : 'Project team', 'permission' => 'projects.view', 'export_permission' => 'projects.export', 'id' => 'ch.id', 'from' => $from,
        'where' => function () { [$sql, $params] = ProjectRepository::scope(); return ["r.deleted_at IS NULL AND ch.deleted_at IS NULL AND ($sql)", $params]; }, 'export_scope' => fn () => ProjectRepository::scope('projects.export'),
        'columns' => $childColumns, 'default_sort' => [$kind === 'zones' ? 'code' : 'user_name', 'asc'], 'extra_select' => ['project_id' => 'r.id'], 'row_url' => fn ($r) => route('projects.show', ['id' => $r['project_id']]),
        'filters' => ['project_id' => ['label' => 'Project ID', 'type' => 'text', 'where' => fn ($v) => ['r.id=?', [(int) $v]]]]];
}
return [
    'key' => 'projects', 'name' => 'Projects', 'order' => 200,
    'menu' => [['group' => 'projects', 'label' => 'Projects', 'icon' => 'building-skyscraper', 'route' => 'projects.index', 'permission' => 'projects.view', 'order' => 1]],
    'permissions' => [
        'projects.view' => ['View projects, zones and team', 'roles' => $viewRoles, 'role_scopes' => $assigned],
        'projects.create' => ['Create projects', 'roles' => ['system_admin', 'commercial_director', 'data_entry']],
        'projects.edit' => ['Edit projects, zones, team and documents', 'roles' => $editRoles, 'role_scopes' => ['project_manager' => 'assigned']],
        'projects.delete' => ['Delete unused projects', 'roles' => ['system_admin', 'operation_manager'], 'sensitive' => true],
        'projects.export' => ['Export projects, zones and team', 'roles' => array_values(array_diff($viewRoles, ['data_entry'])), 'role_scopes' => $assigned],
        'projects.import' => ['Import projects, zones and team', 'roles' => ['system_admin', 'operation_manager', 'data_entry'], 'sensitive' => true],
    ],
    'routes' => [
        ['GET', '/projects', 'ProjectController@index', 'projects.view', 'projects.index'],
        ['GET', '/projects/create', 'ProjectController@create', 'projects.create', 'projects.create'],
        ['POST', '/projects', 'ProjectController@store', 'projects.create', 'projects.store'],
        ['GET', '/projects/{id}', 'ProjectController@show', 'projects.view', 'projects.show'],
        ['GET', '/projects/{id}/edit', 'ProjectController@edit', 'projects.edit', 'projects.edit'],
        ['POST', '/projects/{id}', 'ProjectController@update', 'projects.edit', 'projects.update'],
        ['POST', '/projects/{id}/delete', 'ProjectController@destroy', 'projects.delete', 'projects.delete'],
        ['GET', '/projects/{id}/{kind}/create', 'ProjectController@createChild', 'projects.edit', 'projects.children.create'],
        ['POST', '/projects/{id}/{kind}', 'ProjectController@storeChild', 'projects.edit', 'projects.children.store'],
        ['GET', '/projects/{id}/{kind}/{link}/edit', 'ProjectController@editChild', 'projects.edit', 'projects.children.edit'],
        ['POST', '/projects/{id}/{kind}/{link}', 'ProjectController@updateChild', 'projects.edit', 'projects.children.update'],
        ['POST', '/projects/{id}/{kind}/{link}/delete', 'ProjectController@deleteChild', 'projects.edit', 'projects.children.delete'],
    ],
    'attachments' => ['project' => ['view' => 'projects.view', 'manage' => 'projects.edit', 'exists' => fn ($id) => ProjectRepository::find($id) !== null, 'can_manage' => fn ($id) => ProjectRepository::find($id, 'projects.edit') !== null]],
    'lists' => $lists,
    'search' => ['project' => ['label' => 'Projects', 'icon' => 'building-skyscraper', 'rebuild' => [ProjectRepository::class, 'searchRows'], 'visibility' => [ProjectRepository::class, 'searchVisibility']]],
    'imports' => [
        'projects' => ['label' => 'Projects', 'icon' => 'building-skyscraper', 'description' => 'Project register. Import clients and users first. Contracts, budgets and output lists are handled separately.', 'permission' => 'projects.import', 'entry_route' => 'projects.index', 'columns' => ProjectImport::columns(), 'validate' => [ProjectImport::class, 'validate'], 'save' => [ProjectImport::class, 'save']],
        'project_zones' => ['label' => 'Project zones', 'icon' => 'building-skyscraper', 'description' => 'Zones for existing editable projects. Import root zones before children.', 'permission' => 'projects.import', 'entry_route' => 'projects.index', 'columns' => ProjectImport::childColumns('zones'), 'validate' => [ProjectImport::class, 'validateZones'], 'save' => [ProjectImport::class, 'saveZones']],
        'project_members' => ['label' => 'Project team', 'icon' => 'users-group', 'description' => 'Active users assigned to existing editable projects. Assignment does not grant system permissions.', 'permission' => 'projects.import', 'entry_route' => 'projects.index', 'columns' => ProjectImport::childColumns('members'), 'validate' => [ProjectImport::class, 'validateMembers'], 'save' => [ProjectImport::class, 'saveMembers']],
    ],
];
