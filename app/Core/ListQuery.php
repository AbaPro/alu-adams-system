<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side list engine. A list is declared once in a module manifest ('lists' section) and powers the
 * on-screen table (DataTables server-side), filters, saved views and exports.
 *
 * Definition keys:
 *   title, permission ('auth' = any signed-in user), export_permission?, id (SQL for the row id), from (FROM … JOINs),
 *   where? (base condition: SQL string, or callable returning [sql, params]),
 *   export_scope? same map as scope, or callable returning [sql, params] (intersects the view scope),
 *   scope? ['permission' => key, 'owner' => col, 'department' => col, 'project' => col],
 *   columns: key => [label, sql, type?, searchable?, sortable?, visible?, export?, permission?, render?(row): html,
 *            map? (value => [label, chip colour]), class?]
 *   filters: key => [label, type (select|multiselect|text|date_range|number_range|bool), sql, options? (array|callable),
 *            where? (callable(value): [sql, params])]
 *   default_sort: [columnKey, 'asc'|'desc'], row_url?: callable(row): string
 */
final class ListQuery
{
    public const MAX_PAGE = 250;

    public static function definition(string $key): array
    {
        $def = Modules::collect('lists')[$key] ?? null;
        if (!$def) {
            throw new HttpException(404, 'List not found.');
        }
        $def['key'] = $key;
        $def['columns'] = array_filter($def['columns'], fn ($c) => empty($c['permission']) || can($c['permission']));
        // Resolve SQL factories after all manifests are loaded (e.g. shared contact owner tables).
        foreach ($def['columns'] as &$column) {
            if (isset($column['sql']) && is_callable($column['sql'])) { $column['sql'] = ($column['sql'])(); }
        }
        unset($column);
        $def['filters'] ??= [];
        return $def;
    }

    public static function authorize(array $def, bool $export = false): void
    {
        if ($def['permission'] !== 'auth' && !can($def['permission'])) {
            throw new HttpException(403, 'You do not have permission to view this list.');
        }
        $exportPerm = $def['export_permission'] ?? $def['permission'];
        if ($export && $exportPerm !== 'auth' && !can($exportPerm)) {
            throw new HttpException(403, 'You do not have permission to export this list.');
        }
    }

    /**
     * @param array $p ['search' => string, 'f' => filters, 'sort' => key, 'dir' => asc|desc, 'start' => int, 'length' => int]
     * @return array{total: int, filtered: int, rows: array}
     */
    public static function run(array $def, array $p, bool $paginate = true): array
    {
        [$baseWhere, $baseParams] = self::baseWhere($def, !$paginate);
        [$filterWhere, $filterParams] = self::filterWhere($def, $p);
        $from = $def['from'];

        $total = (int) DB::value("SELECT COUNT(*) FROM $from WHERE $baseWhere", $baseParams);
        $where = $filterWhere ? "$baseWhere AND $filterWhere" : $baseWhere;
        $params = [...$baseParams, ...$filterParams];
        $filtered = $filterWhere ? (int) DB::value("SELECT COUNT(*) FROM $from WHERE $where", $params) : $total;

        $select = ["{$def['id']} AS `__id`"];
        foreach ($def['columns'] as $key => $col) {
            if (!empty($col['sql'])) {
                $select[] = "{$col['sql']} AS `$key`";
            }
        }
        foreach ($def['extra_select'] ?? [] as $alias => $sql) {
            $select[] = "$sql AS `$alias`";
        }

        $sql = 'SELECT ' . implode(', ', $select) . " FROM $from WHERE $where ORDER BY " . self::orderBy($def, $p);
        if ($paginate) {
            $length = max(1, min(self::MAX_PAGE, (int) ($p['length'] ?? 25)));
            $start = max(0, (int) ($p['start'] ?? 0));
            $sql .= " LIMIT $length OFFSET $start";
        } else {
            $sql .= ' LIMIT ' . (int) setting('exports.max_rows', 50000);
        }

        return ['total' => $total, 'filtered' => $filtered, 'rows' => DB::all($sql, $params)];
    }

    /** HTML cell for the on-screen table. */
    public static function cell(array $col, array $row, string $key): string
    {
        if (isset($col['render'])) {
            return (string) $col['render']($row);
        }
        $value = $row[$key] ?? null;
        if (isset($col['map'])) {
            $entry = $col['map'][(string) $value] ?? null;
            if ($entry) {
                [$label, $tone] = is_array($entry) ? $entry : [$entry, self::chipTone((string) $value)];
                return '<span class="chip chip-' . e($tone) . '">' . e($label) . '</span>';
            }
        }
        return match ($col['type'] ?? 'text') {
            'code' => '<span class="code">' . e($value) . '</span>',
            'money' => e(money($value)),
            'qty', 'number' => e(qty($value)),
            'date' => e(fmt_date($value)),
            'datetime' => e(fmt_date($value, true)),
            'bool' => $value ? icon('check', 'text-success') : '<span class="text-muted">—</span>',
            'email' => $value ? '<a href="mailto:' . e($value) . '">' . e($value) . '</a>' : '',
            default => e($value),
        };
    }

    /** Shared colours for mapped workflow values; explicit column tones take precedence. */
    private static function chipTone(string $value): string
    {
        if (str_starts_with($value, 'pending') || str_starts_with($value, 'partially_')) {
            return 'warning';
        }
        return match ($value) {
            'draft', 'new', 'planned', 'blank' => 'purple',
            'signed', 'approved', 'approved_as_noted', 'accepted', 'active', 'won',
            'completed', 'ready', 'paid', 'posted', 'cleared', 'resolved', 'settled',
            'certified', 'received', 'received_on_site', 'installed', 'handed_over', 'selected' => 'success',
            'on_hold', 'maintenance', 'resubmit' => 'warning',
            'rejected', 'lost', 'bounced', 'disputed', 'overdue', 'failed' => 'danger',
            'open', 'in_progress', 'estimating', 'quoted', 'checked', 'sent', 'submitted',
            'issued', 'delivered', 'deposited', 'dispatched', 'shipped', 'cutting',
            'fabricated', 'assembled' => 'info',
            default => 'neutral',
        };
    }

    /** Plain value for exports. */
    public static function plain(array $col, array $row, string $key): string|int|float|null
    {
        if (isset($col['export_value'])) {
            return $col['export_value']($row);
        }
        $value = $row[$key] ?? null;
        if (isset($col['map'])) {
            $entry = $col['map'][(string) $value] ?? null;
            return $entry ? (is_array($entry) ? $entry[0] : $entry) : $value;
        }
        return match ($col['type'] ?? 'text') {
            'money', 'qty', 'number' => $value === null ? null : (float) $value,
            'date' => fmt_date($value),
            'datetime' => fmt_date($value, true),
            'bool' => $value ? 'Yes' : 'No',
            default => $value === null ? null : strip_tags((string) $value),
        };
    }

    public static function filterOptions(array $filter): array
    {
        $options = $filter['options'] ?? [];
        return is_callable($options) ? $options() : $options;
    }

    /** Human-readable summary of active filters, for export headers. */
    public static function describeFilters(array $def, array $p): array
    {
        $out = [];
        if (!empty($p['search'])) {
            $out[] = 'Search: ' . $p['search'];
        }
        foreach ($def['filters'] as $key => $filter) {
            $value = $p['f'][$key] ?? null;
            if ($value === null || $value === '' || $value === [] || (is_array($value) && !array_filter($value, fn ($v) => $v !== ''))) {
                continue;
            }
            $options = self::filterOptions($filter);
            $text = match ($filter['type']) {
                'select', 'bool' => $options[$value] ?? $value,
                'multiselect' => implode(', ', array_map(fn ($v) => $options[$v] ?? $v, (array) $value)),
                'date_range', 'number_range' => trim(($value['from'] ?? '') . ' – ' . ($value['to'] ?? ''), ' –'),
                default => $value,
            };
            $out[] = ($filter['label'] ?? $key) . ': ' . $text;
        }
        return $out;
    }

    public static function baseWhere(array $def, bool $export = false): array
    {
        $where = $def['where'] ?? '1=1';
        $params = $def['where_params'] ?? [];
        if (is_callable($where)) {
            // Per-request condition, e.g. limit rows to the current user: fn () => ['a.user_id = ?', [Auth::id()]]
            [$where, $params] = $where();
        }
        if (!empty($def['scope'])) {
            [$scopeSql, $scopeParams] = Permission::scopeSql($def['scope']['permission'] ?? $def['permission'], $def['scope']);
            $where = "($where) AND ($scopeSql)";
            $params = [...$params, ...$scopeParams];
        }
        if ($export && !empty($def['export_scope'])) {
            [$scopeSql, $scopeParams] = is_callable($def['export_scope']) ? ($def['export_scope'])() : Permission::scopeSql($def['export_scope']['permission'], $def['export_scope']);
            $where = "($where) AND ($scopeSql)";
            $params = [...$params, ...$scopeParams];
        }
        return [$where, $params];
    }

    private static function filterWhere(array $def, array $p): array
    {
        $parts = [];
        $params = [];

        $search = trim((string) ($p['search'] ?? ''));
        if ($search !== '') {
            $or = [];
            foreach ($def['columns'] as $col) {
                if (!empty($col['searchable']) && !empty($col['sql'])) {
                    $or[] = "{$col['sql']} LIKE ?";
                    $params[] = '%' . $search . '%';
                }
            }
            if ($or) {
                $parts[] = '(' . implode(' OR ', $or) . ')';
            }
        }

        foreach ($def['filters'] as $key => $filter) {
            $value = $p['f'][$key] ?? null;
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            if (isset($filter['where'])) {
                [$sql, $fp] = $filter['where']($value);
                $parts[] = "($sql)";
                $params = [...$params, ...$fp];
                continue;
            }
            $col = $filter['sql'];
            switch ($filter['type']) {
                case 'select':
                case 'bool':
                    $parts[] = "$col = ?";
                    $params[] = $value;
                    break;
                case 'multiselect':
                    $values = array_values(array_filter((array) $value, fn ($v) => $v !== ''));
                    if ($values) {
                        $parts[] = "$col IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
                        $params = [...$params, ...$values];
                    }
                    break;
                case 'text':
                    $parts[] = "$col LIKE ?";
                    $params[] = '%' . $value . '%';
                    break;
                case 'date_range':
                    if (!empty($value['from']) && self::isDate($value['from'])) {
                        $parts[] = "$col >= ?";
                        $params[] = $value['from'] . ' 00:00:00';
                    }
                    if (!empty($value['to']) && self::isDate($value['to'])) {
                        $parts[] = "$col <= ?";
                        $params[] = $value['to'] . ' 23:59:59';
                    }
                    break;
                case 'number_range':
                    if (isset($value['from']) && is_numeric($value['from'])) {
                        $parts[] = "$col >= ?";
                        $params[] = $value['from'];
                    }
                    if (isset($value['to']) && is_numeric($value['to'])) {
                        $parts[] = "$col <= ?";
                        $params[] = $value['to'];
                    }
                    break;
            }
        }
        return [implode(' AND ', $parts), $params];
    }

    private static function orderBy(array $def, array $p): string
    {
        $sort = $p['sort'] ?? null;
        $dir = strtolower((string) ($p['dir'] ?? '')) === 'desc' ? 'DESC' : 'ASC';
        $col = $def['columns'][$sort] ?? null;
        if (!$col || empty($col['sql']) || (isset($col['sortable']) && !$col['sortable'])) {
            [$sort, $d] = $def['default_sort'] ?? [array_key_first($def['columns']), 'asc'];
            $col = $def['columns'][$sort];
            $dir = strtolower($d) === 'desc' ? 'DESC' : 'ASC';
        }
        return ($col['sort_sql'] ?? $col['sql']) . " $dir, {$def['id']} $dir";
    }

    private static function isDate(string $v): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
    }

    /** Normalise DataTables request params (or a plain query string) into ListQuery params. */
    public static function paramsFromRequest(array $def, array $q): array
    {
        $p = [
            'search' => $q['search']['value'] ?? ($q['q'] ?? ''),
            'f' => is_array($q['f'] ?? null) ? $q['f'] : [],
            'start' => (int) ($q['start'] ?? 0),
            'length' => (int) ($q['length'] ?? setting('lists.default_page_size', 25)),
        ];
        if (isset($q['order'][0])) {
            $index = (int) $q['order'][0]['column'];
            $p['sort'] = $q['columns'][$index]['data'] ?? null;
            $p['dir'] = $q['order'][0]['dir'] ?? 'asc';
        } else {
            $p['sort'] = $q['sort'] ?? null;
            $p['dir'] = $q['dir'] ?? null;
        }
        return $p;
    }
}
