<?php
use App\Core\Search;

return [
    'key' => 'search',
    'name' => 'Search',
    'order' => 960,
    'routes' => [
        ['GET', '/search',         'SearchController@index',   'auth', 'search'],
        ['GET', '/search/suggest', 'SearchController@suggest', 'auth', 'search.suggest'],
    ],
    'cron' => [
        'search:reindex' => ['every' => 10080, 'label' => 'Rebuild the search index (weekly safety net)', 'run' => fn () => Search::rebuild()],
    ],
];
