<?php
return [
    'key' => 'imports',
    'name' => 'Imports',
    'order' => 870,
    'menu' => [
        ['group' => 'admin', 'label' => 'Import data', 'icon' => 'file-import', 'route' => 'imports.index', 'order' => 15,
            // Normal access is through each owning list's Import button. Keep a fallback for import-only grants.
            'visible' => fn () => (bool) array_filter(\App\Core\Importer::types(), fn ($def) => empty($def['entry_route']) || !\App\Core\Menu::canAccessRoute($def['entry_route']))],
    ],
    'routes' => [
        ['GET',  '/import',                       'ImportController@index',       'auth', 'imports.index'],
        ['GET',  '/import/{type}',                'ImportController@show',        'auth', 'imports.show'],
        ['GET',  '/import/{type}/template',       'ImportController@template',    'auth', 'imports.template'],
        ['POST', '/import/{type}/preview',        'ImportController@preview',     'auth', 'imports.preview'],
        ['POST', '/import/{type}/commit',         'ImportController@commit',      'auth', 'imports.commit'],
        ['GET',  '/import/credentials/{token}',   'ImportController@credentials', 'auth', 'imports.credentials'],
    ],
];
