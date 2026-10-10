<?php
declare(strict_types=1);

namespace App\Core;

final class App
{
    private static ?string $basePath = null;

    public static function basePath(): string
    {
        return self::$basePath ??= rtrim((string) parse_url((string) Env::get('APP_URL', ''), PHP_URL_PATH), '/');
    }

    public static function debug(): bool
    {
        return Env::bool('APP_DEBUG');
    }

    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('aluadams_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (self::basePath() ?: '') . '/',
            'secure' => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '28800');
        session_start();
    }

    /** Handle one HTTP request. */
    public static function run(): void
    {
        set_exception_handler([self::class, 'handleException']);
        self::sendSecurityHeaders();
        self::startSession();
        Flash::pull();
        Router::load();

        $method = Request::method();
        $path = Request::path();
        $match = Router::match($method, $path);
        if (!$match) {
            throw new HttpException(404, 'Page not found.');
        }
        [$route, $params] = $match;

        if ($route['access'] !== 'public') {
            if (!Auth::check()) {
                if (Request::isAjax()) {
                    throw new HttpException(401, 'Please log in again.');
                }
                $_SESSION['intended'] = $method === 'GET' ? ($_SERVER['REQUEST_URI'] ?? null) : null;
                redirect(url('/login'));
            }
            Auth::enforceSession();
            if (Auth::user()['must_change_password'] && !in_array($path, ['/account/password', '/logout'], true)) {
                Flash::set('warning', 'Please set a new password before continuing.');
                redirect(url('/account/password'));
            }
            if ($route['access'] !== 'auth' && !Permission::can($route['access'])) {
                throw new HttpException(403, 'You do not have permission to open this page.');
            }
        }

        if ($method === 'POST') {
            Csrf::verify();
        }

        [$class, $action] = explode('@', $route['action']);
        $class = $route['namespace'] . '\\' . $class;
        $controller = new $class();
        $args = array_map(fn ($v) => ctype_digit($v) ? (int) $v : $v, array_values($params));
        $controller->$action(...$args);
    }

    public static function handleException(\Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($status >= 500) {
            Log::error($e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine(), 'url' => $_SERVER['REQUEST_URI'] ?? '', 'trace' => $e->getTraceAsString()]);
        }
        if (!headers_sent()) {
            // Apache rewrites non-standard codes (419) to 500, so send 403 on the wire.
            http_response_code($status === 419 ? 403 : $status);
        }
        $message = $e instanceof HttpException ? $e->getMessage() : 'Something went wrong. The error was logged.';

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e . PHP_EOL);
            return;
        }
        if (Request::isAjax()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['message' => $message] + (self::debug() && $status >= 500 ? ['error' => $e->getMessage()] : []));
            return;
        }
        try {
            echo View::render('errors/error', [
                'status' => $status,
                'message' => $message,
                'debug' => self::debug() && $status >= 500 ? (string) $e : null,
                'title' => "Error $status",
            ], Auth::check() ? 'layouts/app' : 'layouts/guest');
        } catch (\Throwable) {
            echo '<h1>Error ' . $status . '</h1><p>' . htmlspecialchars($message) . '</p>';
            if (self::debug()) {
                echo '<pre>' . htmlspecialchars((string) $e) . '</pre>';
            }
        }
    }

    private static function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; frame-ancestors 'self'");
    }
}
