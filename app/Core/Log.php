<?php
declare(strict_types=1);

namespace App\Core;

/** Daily log files in storage/logs. */
final class Log
{
    public static function write(string $level, string $message, array $context = []): void
    {
        $line = sprintf(
            "[%s] %s: %s %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
        );
        if (@file_put_contents(BASE_PATH . '/storage/logs/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX) === false) {
            error_log(rtrim($line), 4);
        }
    }

    public static function error(string $message, array $context = []): void { self::write('error', $message, $context); }
    public static function warning(string $message, array $context = []): void { self::write('warning', $message, $context); }
    public static function info(string $message, array $context = []): void { self::write('info', $message, $context); }
}
