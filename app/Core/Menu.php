<?php
declare(strict_types=1);

namespace App\Core;

/** Main entry points only; secondary pages use their accessible parent, with permission-aware fallbacks. */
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
            if (isset($item['visible']) && !($item['visible'])()) {
                continue;
            }
            // Only declare a parent when that page actually links to this destination.
            if (array_filter($item['parent_routes'] ?? [], [self::class, 'canAccessRoute'])) {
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

        foreach ($groups as &$group) {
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
