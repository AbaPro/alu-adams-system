<?php
declare(strict_types=1);

namespace App\Modules\Search;

use App\Core\Controller;
use App\Core\Search;

final class SearchController extends Controller
{
    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $groups = [];
        $types = Search::types();
        foreach (Search::query($q, 200) as $r) {
            $groups[$r['entity_type']]['label'] ??= $types[$r['entity_type']]['label'] ?? ucfirst($r['entity_type']);
            $groups[$r['entity_type']]['icon'] ??= $types[$r['entity_type']]['icon'] ?? 'file';
            $groups[$r['entity_type']]['items'][] = $r;
        }
        $this->view('search::index', ['title' => $q === '' ? 'Search' : "Search: $q", 'q' => $q, 'groups' => $groups]);
    }

    public function suggest(): void
    {
        $types = Search::types();
        $out = [];
        foreach (Search::query((string) ($_GET['q'] ?? ''), 8) as $r) {
            $out[] = [
                'title' => $r['title'],
                'subtitle' => $r['subtitle'],
                'url' => $r['url'],
                'type' => $types[$r['entity_type']]['label'] ?? ucfirst($r['entity_type']),
                'icon' => $types[$r['entity_type']]['icon'] ?? 'file',
            ];
        }
        $this->json(['results' => $out]);
    }
}
