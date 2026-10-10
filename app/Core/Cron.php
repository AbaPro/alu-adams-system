<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Scheduled jobs declared in manifests:
 *   'cron' => ['mail:send' => ['every' => 5, 'label' => 'Send queued emails', 'run' => fn () => …]]
 *   'every' is in minutes; 'at' => 'HH:MM' runs once a day at/after that time ('at_setting' reads the time from a setting).
 * bin/cron.php is called every 5 minutes by the server and runs whatever is due.
 */
final class Cron
{
    public static function jobs(): array
    {
        return Modules::collect('cron');
    }

    public static function runDue(bool $force = false, ?string $only = null): array
    {
        $report = [];
        foreach (self::jobs() as $key => $job) {
            if ($only !== null && $only !== $key) {
                continue;
            }
            $state = DB::one('SELECT * FROM cron_jobs WHERE `key` = ?', [$key]);
            if (!$force && !self::isDue($job, $state)) {
                continue;
            }
            $report[$key] = self::runOne($key, $job);
        }
        return $report;
    }

    public static function isDue(array $job, ?array $state): bool
    {
        $last = $state && $state['last_run_at'] ? strtotime($state['last_run_at']) : 0;
        if (isset($job['at'])) {
            $at = isset($job['at_setting']) ? (string) setting($job['at_setting'], $job['at']) : $job['at'];
            $todayAt = strtotime(date('Y-m-d') . ' ' . (preg_match('/^\d{1,2}:\d{2}$/', $at) ? $at : $job['at']));
            return time() >= $todayAt && $last < $todayAt;
        }
        // 30s tolerance so a 5-minute job is not skipped when cron fires slightly early.
        return time() - $last >= ((int) ($job['every'] ?? 5)) * 60 - 30;
    }

    private static function runOne(string $key, array $job): string
    {
        DB::run('INSERT IGNORE INTO cron_jobs (`key`) VALUES (?)', [$key]);
        // Lock: only one process may run a job at a time (stale locks expire after 30 minutes).
        $locked = DB::run(
            'UPDATE cron_jobs SET locked_until = NOW() + INTERVAL 30 MINUTE WHERE `key` = ? AND (locked_until IS NULL OR locked_until < NOW())',
            [$key]
        )->rowCount();
        if (!$locked) {
            return 'skipped (already running)';
        }
        $status = 'ok';
        try {
            $result = ($job['run'])();
            $message = is_string($result) ? $result : json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\Throwable $e) {
            $status = 'error';
            $message = $e->getMessage();
            Log::error("Cron job [$key] failed", ['error' => $e->getMessage(), 'file' => $e->getFile() . ':' . $e->getLine()]);
        }
        DB::update('cron_jobs', [
            'last_run_at' => date('Y-m-d H:i:s'),
            'last_status' => $status,
            'last_message' => mb_substr((string) $message, 0, 1000),
            'locked_until' => null,
        ], '`key` = ?', [$key]);
        return "$status: $message";
    }
}
