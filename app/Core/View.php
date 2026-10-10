<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Plain-PHP templates.
 *   'users::index'      → app/Modules/Users/views/index.php
 *   'partials/sidebar'  → app/Views/partials/sidebar.php
 */
final class View
{
    public static function render(string $view, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::capture(self::resolve($view), $data);
        if ($layout === null) {
            return $content;
        }
        return self::capture(self::resolve($layout), $data + ['content' => $content]);
    }

    public static function partial(string $view, array $data = []): string
    {
        return self::capture(self::resolve($view), $data);
    }

    private static function resolve(string $view): string
    {
        if (str_contains($view, '::')) {
            [$moduleKey, $name] = explode('::', $view, 2);
            $module = Modules::get($moduleKey);
            if (!$module) {
                throw new \RuntimeException("Unknown module [$moduleKey] for view [$view]");
            }
            $file = $module['dir'] . '/views/' . $name . '.php';
        } else {
            $file = BASE_PATH . '/app/Views/' . $view . '.php';
        }
        if (!is_file($file)) {
            throw new \RuntimeException("View not found: $view");
        }
        return $file;
    }

    private static function capture(string $__file, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
