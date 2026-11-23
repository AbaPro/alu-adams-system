<?php
declare(strict_types=1);

namespace App\Core;

/** Permission-aware register navigation grouped by department. */
final class Menu
{
    public static function build(): array
    {
        $groups = require BASE_PATH . '/config/menu.php';
        $path = Request::path();
        foreach ($groups as $key => &$group) {
            $group['key'] = $key;
            $group['items'] = [];
        }
        unset($group);

        $seen = [];
        foreach (Modules::collect('menu') as $item) {
            $permission = $item['permission'] ?? null;
            if ($permission && !Permission::can($permission)) {
                continue;
            }
            if (!self::canAccessRoute($item['route'])) {
                continue;
            }
            // Manifests explicitly identify pages that provide this register's navigation.
            // Keep the fallback only when none of those parent pages is accessible.
            $hasParent = false;
            foreach ($item['parent_routes'] ?? [] as $parent) {
                if ($parent !== $item['route'] && self::canAccessRoute($parent)) {
                    $hasParent = true;
                    break;
                }
            }
            if ($hasParent) {
                continue;
            }
            if (isset($item['visible']) && !($item['visible'])()) {
                continue;
            }
            $href = Router::url($item['route']);
            if (isset($seen[$href])) {
                continue;
            }
            $seen[$href] = true;
            $itemPath = '/' . trim(substr(parse_url($href, PHP_URL_PATH) ?: '/', strlen(App::basePath())), '/');
            $item['href'] = $href;
            $item['active'] = $itemPath === '/' ? $path === '/' : ($path === $itemPath || str_starts_with($path, $itemPath . '/'));
            $groups[$item['group'] ?? 'main']['items'][] = $item;
        }

        // A nested register should highlight only its most specific navigation entry.
        $activeLength = 0;
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if ($item['active']) {
                    $activeLength = max($activeLength, strlen(parse_url($item['href'], PHP_URL_PATH) ?: '/'));
                }
            }
        }
        foreach ($groups as &$group) {
            foreach ($group['items'] as &$item) {
                $item['active'] = $item['active'] && strlen(parse_url($item['href'], PHP_URL_PATH) ?: '/') === $activeLength;
            }
            unset($item);
            usort($group['items'], fn ($a, $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));
        }
        unset($group);

        return array_filter($groups, fn ($g) => $g['items']);
    }

    public static function canAccessRoute(string $route): bool
    {
        $access = Router::routeAccess($route);
        return $access !== null && (in_array($access, ['auth', 'public'], true) || Permission::can($access));
    }
}
