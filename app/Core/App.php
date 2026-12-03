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
        $reference = null;
        if ($status >= 500) {
            $reference = bin2hex(random_bytes(8));
            Log::error($e->getMessage(), [
                'reference' => $reference,
                'file' => $e->getFile() . ':' . $e->getLine(),
                'url' => $_SERVER['REQUEST_URI'] ?? '',
                'trace' => $e->getTraceAsString(),
            ]);
        }
        if (!headers_sent()) {
            // Apache rewrites non-standard codes (419) to 500, so send 403 on the wire.
            http_response_code($status === 419 ? 403 : $status);
        }
        $message = $e instanceof HttpException ? $e->getMessage() : self::serverErrorMessage($e);

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e . PHP_EOL);
            return;
        }
        if (Request::isAjax()) {
            header('Content-Type: application/json; charset=utf-8');
            $response = ['message' => $message];
            if ($reference !== null) {
                $response['reference'] = $reference;
                if (self::debug()) {
                    $response['error'] = $e->getMessage();
                }
            }
            echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        try {
            // Server errors must render even when the database is unavailable.
            $layout = $reference === null && Auth::check() ? 'layouts/app' : 'layouts/guest';
            echo View::render('errors/error', [
                'status' => $status,
                'message' => $message,
                'reference' => $reference,
                'companyName' => $reference === null ? null : 'ALU ADAMS',
                'debug' => self::debug() && $status >= 500 ? (string) $e : null,
                'title' => "Error $status",
            ], $layout);
        } catch (\Throwable) {
            echo '<h1>Error ' . $status . '</h1><p>' . htmlspecialchars($message) . '</p>';
            if ($reference !== null) {
                echo '<p>Error reference <code>' . e($reference) . '</code></p>';
            }
            if (self::debug()) {
                echo '<pre>' . htmlspecialchars((string) $e) . '</pre>';
            }
        }
    }

    private static function serverErrorMessage(\Throwable $e): string
    {
        if ($e instanceof \PDOException) {
            if ($e->getMessage() === 'could not find driver') {
                return 'PHP is missing the MySQL database driver. Ask your administrator to enable pdo_mysql.';
            }
            return match ((int) ($e->errorInfo[1] ?? 0)) {
                1044, 1045 => 'The database rejected the application login. Ask your administrator to check the database credentials and permissions.',
                1049 => 'The configured database could not be found. Ask your administrator to check which database the app is configured to use.',
                1054, 1146 => 'The database schema is incomplete or out of date. Ask your administrator to verify the database selected for this site and run the installer or pending migrations.',
                1142, 1143 => 'The database user lacks permission for this request. Ask your administrator to check the database user’s privileges.',
                2002, 2003, 2005, 2006, 2013 => 'The app could not reach the database. Ask your administrator to check the database service and connection settings.',
                default => 'The database could not complete this request. Share the error reference with your administrator.',
            };
        }

        return 'The app could not complete this request. Share the error reference with your administrator.';
    }

    private static function sendSecurityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; frame-ancestors 'self'");
    }
}
