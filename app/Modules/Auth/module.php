<?php
return [
    'key' => 'auth',
    'order' => 0,
    'routes' => [
        ['GET',  '/login',            'AuthController@showLogin',     'public', 'login'],
        ['POST', '/login',            'AuthController@login',         'public'],
        ['POST', '/logout',           'AuthController@logout',        'auth',   'logout'],
        ['GET',  '/account/password', 'AuthController@showPassword',  'auth',   'account.password'],
        ['POST', '/account/password', 'AuthController@changePassword','auth'],
    ],
];
