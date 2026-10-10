<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Global search over the search_index table. Modules index records on save:
 *   Search::index('vendor', $id, $name, $taxCard, "$code $phone", route('vendors.show', ['id' => $id]), 'vendors.view');
 * and declare a rebuild source + label in their manifest:
 *   'search' => ['vendor' => ['label' => 'Vendors', 'icon' => 'building-store', 'rebuild' => fn () => [[id, title, subtitle, keywords, url, permission, project_id?], …]]]
 */
final class Search
{
    public static function index(string $entityType, int $id, string $title, ?string $subtitle, ?string $keywords, string $url, string $permission, ?int $projectId = null): void
    {
        DB::run(
            'INSERT INTO search_index (entity_type, entity_id, title, subtitle, keywords, url, permission_key, project_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title = VALUES(title), subtitle = VALUES(subtitle), keywords = VALUES(keywords),
                                     url = VALUES(url), permission_key = VALUES(permission_key), project_id = VALUES(project_id)',
            [$entityType, $id, mb_substr($title, 0, 255), $subtitle ? mb_substr($subtitle, 0, 255) : null, $keywords, $url, $permission, $projectId]
        );
    }

    public static function remove(string $entityType, int $id): void
    {
        DB::run('DELETE FROM search_index WHERE entity_type = ? AND entity_id = ?', [$entityType, $id]);
    }

    /** @return array<int, array> rows the current user may see, best matches first */
    public static function query(string $q, int $limit = 50): array
    {
        $q = trim(preg_replace('/\s+/', ' ', $q));
        if (mb_strlen($q) < 2) {
            return [];
        }
        [$permSql, $permParams] = self::permissionFilter();

        // FULLTEXT for whole words (prefix match), LIKE for codes/short fragments like "CL10-B0" or "46/26".
        $terms = array_filter(preg_split('/[\s\-\/\.,+]+/', $q), fn ($t) => mb_strlen($t) >= 3);
        $boolean = implode(' ', array_map(fn ($t) => '+' . preg_replace('/[^\p{L}\p{N}_]/u', '', $t) . '*', $terms));
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';

        $where = '(title LIKE ? OR subtitle LIKE ? OR keywords LIKE ?)';
        $params = [$like, $like, $like];
        $score = '(title LIKE ?) * 2';
        $scoreParams = [$like];
        if ($boolean !== '' && trim(str_replace(['+', '*'], '', $boolean)) !== '') {
            $where = "($where OR MATCH(title, subtitle, keywords) AGAINST (? IN BOOLEAN MODE))";
            $params[] = $boolean;
            $score .= ' + MATCH(title, subtitle, keywords) AGAINST (? IN BOOLEAN MODE)';
            $scoreParams[] = $boolean;
        }

        return DB::all(
            "SELECT entity_type, entity_id, title, subtitle, url, $score AS score
               FROM search_index WHERE $where AND $permSql
              ORDER BY score DESC, title LIMIT " . (int) $limit,
            [...$scoreParams, ...$params, ...$permParams]
        );
    }

    public static function types(): array
    {
        return Modules::collect('search');
    }

    /** Rebuild the whole index from every module's 'rebuild' source. */
    public static function rebuild(): string
    {
        $counts = [];
        foreach (self::types() as $type => $def) {
            if (!isset($def['rebuild'])) {
                continue;
            }
            DB::run('DELETE FROM search_index WHERE entity_type = ?', [$type]);
            $n = 0;
            foreach (($def['rebuild'])() as $r) {
                self::index($type, (int) $r[0], (string) $r[1], $r[2] ?? null, $r[3] ?? null, (string) $r[4], (string) $r[5], isset($r[6]) ? (int) $r[6] : null);
                $n++;
            }
            $counts[] = "$type: $n";
        }
        return implode(', ', $counts) ?: 'nothing to index';
    }

    private static function permissionFilter(): array
    {
        if (Permission::isSuper()) {
            return ['1=1', []];
        }
        $keys = array_values(array_filter(
            array_unique(array_column(DB::all('SELECT DISTINCT permission_key FROM search_index'), 'permission_key')),
            fn ($k) => Permission::can($k)
        ));
        if (!$keys) {
            return ['1=0', []];
        }
        $sql = 'permission_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ')';
        $params = $keys;
        foreach (self::types() as $type => $def) {
            if (isset($def['visibility'])) {
                [$visibility, $values] = ($def['visibility'])();
                $sql .= " AND (entity_type <> ? OR ($visibility))";
                $params = [...$params, $type, ...$values];
            }
        }
        return [$sql, $params];
    }
}
