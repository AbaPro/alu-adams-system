<?php
declare(strict_types=1);

use App\Core\App;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Lang;
use App\Core\Permission;
use App\Core\Router;
use App\Core\Settings;

/** Escape for HTML output. Use in every view: <?= e($value) ?> */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function t(string $key, array $replace = []): string
{
    return Lang::get($key, $replace);
}

/** Absolute path URL inside the app, e.g. url('/vendors') → /vendors (or /sub/vendors). */
function url(string $path = '/'): string
{
    return App::basePath() . '/' . ltrim($path, '/');
}

function route(string $name, array $params = [], array $query = []): string
{
    return Router::url($name, $params, $query);
}

/** Asset URL with cache-busting by modification time. */
function asset(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('/assets/' . ltrim($path, '/')) . $version;
}

function can(string $permission): bool
{
    return Permission::can($permission);
}

function user(?string $field = null): mixed
{
    $user = Auth::user();
    return $field === null ? $user : ($user[$field] ?? null);
}

function setting(string $key, mixed $default = null): mixed
{
    return Settings::get($key, $default);
}

function env(string $key, ?string $default = null): ?string
{
    return Env::get($key, $default);
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

/** Previous input after a failed validation, else $default. */
function old(string $key, mixed $default = null): mixed
{
    return $GLOBALS['_old'][$key] ?? $default;
}

function error_for(string $key): ?string
{
    return $GLOBALS['_errors'][$key] ?? null;
}

function redirect(string $url): never
{
    header('Location: ' . $url, true, 302);
    exit;
}

function abort(int $status, string $message = ''): never
{
    throw new App\Core\HttpException($status, $message);
}

function money(mixed $amount, bool $withCurrency = false): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    $decimals = (int) setting('finance.decimal_places', 2);
    $out = number_format((float) $amount, $decimals);
    return $withCurrency ? $out . ' ' . setting('finance.currency', 'EGP') : $out;
}

function qty(mixed $value, int $maxDecimals = 3): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return rtrim(rtrim(number_format((float) $value, $maxDecimals, '.', ','), '0'), '.');
}

function fmt_date(?string $value, bool $withTime = false): string
{
    if (!$value) {
        return '';
    }
    $ts = strtotime($value);
    return $ts ? date((string) setting('app.date_format', 'd-M-Y') . ($withTime ? ' H:i' : ''), $ts) : '';
}

/** Tabler icon markup. */
function icon(string $name, string $class = ''): string
{
    return '<i class="ti ti-' . e($name) . ($class ? ' ' . e($class) : '') . '" aria-hidden="true"></i>';
}
