<?php
declare(strict_types=1);

// Writes permissions declared in app/Modules/*/module.php into the database.
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
require __DIR__ . '/../app/bootstrap.php';

[$added, $updated, $deactivated] = App\Core\Permission::sync();
echo "Permissions: $added added, $updated updated, $deactivated deactivated.\n";
