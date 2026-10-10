<?php
declare(strict_types=1);

// Applies pending database/migrations/*.sql in filename order and records them in schema_migrations.
// Usage: php bin/migrate.php [--status]

if (PHP_SAPI !== 'cli') {
    exit("CLI only. Use Admin → System → Migrations in the web UI.\n");
}

require __DIR__ . '/../app/bootstrap.php';

use App\Core\DB;

DB::pdo()->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    filename VARCHAR(190) PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$applied = array_column(DB::all('SELECT filename FROM schema_migrations'), 'filename');
$files = glob(BASE_PATH . '/database/migrations/*.sql');
sort($files);

$pending = array_filter($files, fn ($f) => !in_array(basename($f), $applied, true));

if (in_array('--status', $argv, true)) {
    echo count($applied) . " applied, " . count($pending) . " pending\n";
    foreach ($pending as $f) {
        echo "  pending: " . basename($f) . "\n";
    }
    exit(0);
}

foreach ($pending as $file) {
    $name = basename($file);
    echo "Applying $name … ";
    // MySQL DDL auto-commits, so each file should be safe to re-run (use IF NOT EXISTS).
    // Statements run one by one so an error in any of them stops the run with a clear message.
    foreach (split_sql(file_get_contents($file)) as $statement) {
        DB::pdo()->exec($statement);
    }
    DB::run('INSERT INTO schema_migrations (filename) VALUES (?)', [$name]);
    echo "done\n";
}

/** Split a SQL file on semicolons that end a line, ignoring "--" comment lines. */
function split_sql(string $sql): array
{
    $lines = array_filter(explode("\n", str_replace("\r", '', $sql)), fn ($l) => !str_starts_with(ltrim($l), '--'));
    $statements = preg_split('/;\s*$/m', implode("\n", $lines));
    return array_values(array_filter(array_map('trim', $statements), fn ($s) => $s !== ''));
}

echo $pending ? "All migrations applied.\n" : "Nothing to migrate.\n";
