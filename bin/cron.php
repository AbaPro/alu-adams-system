<?php
declare(strict_types=1);

// Scheduler entry point. cPanel → Cron Jobs, every 5 minutes:
//   */5 * * * * /usr/local/bin/php /home/USER/alu-adams-system/bin/cron.php >/dev/null 2>&1
// Options: --force (run all jobs now)   --job=mail:send (run one job)
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
require __DIR__ . '/../app/bootstrap.php';
App\Core\Router::load(); // jobs build links with route()

$opts = getopt('', ['force', 'job:']);
$report = App\Core\Cron::runDue(isset($opts['force']) || isset($opts['job']), $opts['job'] ?? null);
foreach ($report as $job => $result) {
    echo date('H:i:s') . "  $job  $result\n";
}
if (!$report) {
    echo "Nothing due.\n";
}
