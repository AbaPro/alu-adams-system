<?php
// Generic endpoints shared by every list declared in a manifest's 'lists' section.
// Permission checks happen per list inside the controller (each list names its own permission).
return [
    'key' => 'lists',
    'order' => 950,
    'routes' => [
        ['GET',  '/lists/{list}/data',          'ListController@data',       'auth', 'lists.data'],
        ['GET',  '/lists/{list}/export',        'ListController@export',     'auth', 'lists.export'],
        ['POST', '/lists/{list}/views',         'ListController@saveView',   'auth', 'lists.views.save'],
        ['POST', '/lists/{list}/views/{id}/delete', 'ListController@deleteView', 'auth', 'lists.views.delete'],
    ],
];
