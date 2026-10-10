<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Loads every app/Modules/<Name>/module.php manifest. Manifests are the single place where a module declares
 * its routes, menu entries, permissions, settings, list definitions, search config, alarms and cron jobs.
 */
final class Modules
{
    private static ?array $modules = null;

    public static function all(): array
    {
        if (self::$modules !== null) {
            return self::$modules;
        }
        self::$modules = [];
        foreach (glob(BASE_PATH . '/app/Modules/*/module.php') ?: [] as $file) {
            $dir = dirname($file);
            $manifest = require $file;
            $manifest['dir'] = $dir;
            $manifest['namespace'] = 'App\\Modules\\' . basename($dir);
            $manifest['key'] ??= strtolower(basename($dir));
            $manifest['order'] ??= 100;
            self::$modules[$manifest['key']] = $manifest;
        }
        uasort(self::$modules, fn ($a, $b) => $a['order'] <=> $b['order']);
        return self::$modules;
    }

    /** Collect one manifest section from every module, e.g. collect('permissions'). */
    public static function collect(string $section): array
    {
        $out = [];
        foreach (self::all() as $module) {
            foreach ($module[$section] ?? [] as $key => $value) {
                if (is_int($key)) {
                    $value = is_array($value) ? $value + ['_module' => $module['key']] : $value;
                    $out[] = $value;
                } else {
                    $out[$key] = is_array($value) ? $value + ['_module' => $module['key']] : $value;
                }
            }
        }
        return $out;
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
