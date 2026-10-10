<?php
use App\Modules\Lookups\{LookupDefinition, LookupImport, LookupRepository};

$module = [
    'key' => 'lookups', 'name' => 'Lookups', 'order' => 890,
    'menu' => [
        ['group' => 'admin', 'label' => 'Lookups', 'icon' => 'list', 'route' => 'lookups.index', 'permission' => 'lookups.view', 'parent_routes' => ['settings.index'], 'order' => 12],
    ],
    'permissions' => [
        'lookups.view' => ['View master data lookups', 'roles' => ['system_admin', 'hr']],
        'lookups.create' => ['Create master data lookups', 'roles' => ['system_admin']],
        'lookups.edit' => ['Edit master data lookups', 'roles' => ['system_admin']],
        'lookups.delete' => ['Delete unused master data lookups', 'roles' => ['system_admin'], 'sensitive' => true],
        'lookups.export' => ['Export master data lookups', 'roles' => ['system_admin', 'hr']],
        'lookups.import' => ['Import master data lookups', 'roles' => ['system_admin'], 'sensitive' => true],
    ],
    'routes' => [
        ['GET', '/settings/lookups', 'LookupController@index', 'lookups.view', 'lookups.index'],
        ['GET', '/settings/lookups/{type}', 'LookupController@listing', 'lookups.view', 'lookups.list'],
        ['GET', '/settings/lookups/{type}/create', 'LookupController@create', 'lookups.create', 'lookups.create'],
        ['POST', '/settings/lookups/{type}', 'LookupController@store', 'lookups.create', 'lookups.store'],
        ['GET', '/settings/lookups/{type}/{id}', 'LookupController@show', 'lookups.view', 'lookups.show'],
        ['GET', '/settings/lookups/{type}/{id}/edit', 'LookupController@edit', 'lookups.edit', 'lookups.edit'],
        ['POST', '/settings/lookups/{type}/{id}', 'LookupController@update', 'lookups.edit', 'lookups.update'],
        ['POST', '/settings/lookups/{type}/{id}/delete', 'LookupController@destroy', 'lookups.delete', 'lookups.delete'],
    ],
];
foreach (LookupDefinition::all() as $type => $def) {
    $columns = ['id' => ['label' => 'ID', 'sql' => 'l.id', 'type' => 'code', 'visible' => false]];
    $from = "`$type` l";
    foreach ($def['fields'] as $key => $field) {
        $column = ['label' => $field['label'], 'sql' => "l.`$key`", 'searchable' => !isset($field['reference']) && str_contains($field['rules'], 'string')];
        if (isset($field['reference'])) {
            $alias = 'ref_' . $key;
            $from .= " LEFT JOIN `{$field['reference']}` $alias ON $alias.id = l.`$key`";
            $column['sql'] = "$alias.name";
            $column['searchable'] = true;
        } elseif ($field['rules'] === 'bool') {
            $column['type'] = 'bool';
        } elseif (isset($field['options'])) {
            $column['map'] = array_map(fn ($label) => [$label, 'neutral'], $field['options']);
        }
        $columns[$key] = $column;
    }
    $columns['created_at'] = ['label' => 'Created', 'sql' => 'l.created_at', 'type' => 'date', 'visible' => false];
    $filters = [];
    foreach ($def['fields'] as $key => $field) {
        if (isset($field['reference'])) {
            $filters[$key] = ['label' => $field['label'], 'type' => 'select', 'sql' => "l.`$key`", 'options' => fn () => LookupRepository::options($field['reference'])];
        } elseif (isset($field['options']) || $field['rules'] === 'bool') {
            $filters[$key] = ['label' => $field['label'], 'type' => 'select', 'sql' => "l.`$key`", 'options' => $field['options'] ?? ['1' => 'Yes', '0' => 'No']];
        }
    }
    $module['lists']['lookups_' . $type] = [
        'title' => $def['label'], 'permission' => 'lookups.view', 'export_permission' => 'lookups.export',
        'id' => 'l.id', 'from' => $from, 'where' => 'l.deleted_at IS NULL', 'default_sort' => ['name', 'asc'],
        'row_url' => fn ($row) => route('lookups.show', ['type' => $type, 'id' => $row['__id']]),
        'columns' => $columns, 'filters' => $filters,
    ];
    $module['search'][LookupDefinition::entity($type)] = ['label' => $def['label'], 'icon' => 'list', 'rebuild' => fn () => LookupRepository::searchRows($type)];
    $module['imports']['lookups_' . $type] = [
        'label' => $def['label'], 'icon' => 'list', 'description' => 'Add master data lookups. Existing records are not overwritten.',
        'permission' => 'lookups.import', 'entry_route' => 'lookups.index', 'columns' => LookupImport::columns($type),
        'validate' => fn (array $row, array &$ctx) => LookupImport::validate($type, $row, $ctx),
        'save' => fn (array $row, array &$ctx) => LookupImport::save($type, $row, $ctx),
    ];
}
return $module;
