<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Routes come from module manifests as [METHOD, '/path/{id}', 'Controller@method', access, name].
 * access: 'public' (no login), 'auth' (any logged-in user) or a permission key.
 * {id} matches digits; any other {param} matches one path segment.
 */
final class Router
{
    private static array $routes = [];
    private static array $named = [];

    public static function load(): void
    {
        foreach (Modules::all() as $module) {
            foreach ($module['routes'] ?? [] as $route) {
                [$method, $path, $action, $access] = $route;
                $name = $route[4] ?? null;
                $entry = [
                    'method' => strtoupper($method),
                    'path' => $path,
                    'regex' => self::compile($path),
                    'action' => $action,
                    'access' => $access,
                    'namespace' => $module['namespace'],
                    'module' => $module['key'],
                ];
                self::$routes[] = $entry;
                if ($name) {
                    self::$named[$name] = $entry;
                }
            }
        }
    }

    private static function compile(string $path): string
    {
        $regex = preg_replace_callback('/\{(\w+)\}/', function ($m) {
            return $m[1] === 'id' || str_ends_with($m[1], '_id') ? '(?P<' . $m[1] . '>\d+)' : '(?P<' . $m[1] . '>[^/]+)';
        }, $path);
        return '#^' . $regex . '$#';
    }

    /** @return array{0: array, 1: array}|null  [route, params] */
    public static function match(string $method, string $path): ?array
    {
        $pathMatched = false;
        foreach (self::$routes as $route) {
            if (!preg_match($route['regex'], $path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            return [$route, $params];
        }
        if ($pathMatched) {
            throw new HttpException(405, 'Method not allowed.');
        }
        return null;
    }

    public static function url(string $name, array $params = [], array $query = []): string
    {
        $route = self::$named[$name] ?? null;
        if (!$route) {
            throw new \InvalidArgumentException("Unknown route [$name]");
        }
        $path = preg_replace_callback('/\{(\w+)\}/', function ($m) use (&$params, $name) {
            if (!array_key_exists($m[1], $params)) {
                throw new \InvalidArgumentException("Missing parameter [{$m[1]}] for route [$name]");
            }
            $value = $params[$m[1]];
            unset($params[$m[1]]);
            return rawurlencode((string) $value);
        }, $route['path']);
        $query = array_merge($params, $query);
        return url($path) . ($query ? '?' . http_build_query($query) : '');
    }

    public static function has(string $name): bool
    {
        return isset(self::$named[$name]);
    }

    public static function routeAccess(string $name): ?string
    {
        return self::$named[$name]['access'] ?? null;
    }
}
