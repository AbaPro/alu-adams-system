<?php
declare(strict_types=1);

namespace App\Core;

/** UI strings. English only for now; add resources/lang/<locale>.php + module lang files to translate. */
final class Lang
{
    private static ?array $lines = null;

    public static function get(string $key, array $replace = []): string
    {
        if (self::$lines === null) {
            self::load();
        }
        $text = self::$lines[$key] ?? self::humanize($key);
        foreach ($replace as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
        return $text;
    }

    private static function load(): void
    {
        $locale = 'en';
        self::$lines = [];
        $core = BASE_PATH . "/resources/lang/$locale.php";
        if (is_file($core)) {
            self::$lines = require $core;
        }
        foreach (Modules::all() as $module) {
            $file = $module['dir'] . "/lang/$locale.php";
            if (is_file($file)) {
                self::$lines = array_merge(self::$lines, require $file);
            }
        }
    }

    /** Humanize identifier keys only; literal UI text must retain punctuation and full sentences. */
    private static function humanize(string $key): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)*$/D', $key)) {
            return $key;
        }
        $parts = explode('.', $key);
        return ucfirst(str_replace('_', ' ', end($parts)));
    }
}
