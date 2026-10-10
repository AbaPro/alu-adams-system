<?php
declare(strict_types=1);
/**
 * Test data from the company's 2025 Supply Chain Drive (database/seeds/company/import/, docs 11).
 * The company starts production from zero; this data is only for testing with realistic codes and volumes.
 * Never run on production.
 *
 *   docker compose exec -T --user www-data app php bin/seed-company.php            # import + post opening stock
 *   docker compose exec -T --user www-data app php bin/seed-company.php --no-post  # leave opening counts pending
 *   docker compose exec -T --user www-data app php bin/seed-company.php --no-files # skip drawings/catalogues (~180 MB)
 *   docker compose exec -T -e DB_NAME=aluadams_dryrun app php bin/seed-company.php # validate against a DB clone
 *
 * Every file goes through the real importer. Safe to re-run: rows that already exist are skipped and
 * reported; any other row error is printed with its row numbers.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\{Approval, Attachments, Auth, DB, Importer, Pdf, Permission, Router};
use App\Modules\Clients\ClientRepository;
use App\Modules\Inventory\OpeningRepository;
use App\Modules\Projects\ProjectRepository;

if (env('APP_ENV') === 'production') {
    fwrite(STDERR, "Refusing to load company test data in production.\n");
    exit(1);
}
Router::load();
const SOURCE = 'Company Drive 2025 test data';
$dir = dirname(__DIR__) . '/database/seeds/company/import';

function actAs(int $userId): void
{
    $_SESSION = ['user_id' => $userId];
    $auth = new ReflectionClass(Auth::class);
    $auth->setStaticPropertyValue('loaded', false);
    $auth->setStaticPropertyValue('user', null);
    Permission::reset();
}

/** Import one CSV; rows that already exist are skipped. $patch rewrites a row (header => value) first. */
function importFile(string $type, string $file, ?callable $patch = null, ?string $label = null): int
{
    global $dir;
    $path = str_starts_with($file, '/') ? $file : "$dir/$file";
    $file = $label ?? basename($file);
    if ($patch) {
        $in = fopen($path, 'r');
        $path = tempnam(sys_get_temp_dir(), 'seed') . '.csv';
        $out = fopen($path, 'w');
        $head = fgetcsv($in, escape: '');
        fputcsv($out, $head, escape: '');
        while (($row = fgetcsv($in, escape: '')) !== false) {
            fputcsv($out, array_values($patch(array_combine($head, $row))), escape: '');
        }
        fclose($in);
        fclose($out);
    }
    $def = Importer::definition($type);
    $parsed = Importer::read($def, $path);
    $errors = Importer::validate($def, $parsed['rows']);
    $skipped = $failed = [];
    foreach ($errors as $n => $rowErrors) {
        $messages = array_map('strval', (array) $rowErrors);
        $existing = !array_filter($messages, fn ($m) => !preg_match('/already|repeated in the file/i', $m));
        $existing ? $skipped[] = $n : $failed[implode(' ', $messages)][] = $n;
    }
    $valid = array_diff_key($parsed['rows'], $errors);
    $created = $valid ? Importer::commit($def, $valid)['created'] : 0;
    printf("%-44s %5d rows · %5d imported · %5d already present · %5d errors\n", $file, count($parsed['rows']), $created, count($skipped), count($errors) - count($skipped));
    foreach (array_slice($failed, 0, 6, true) as $message => $rows) {
        printf("      %s (%d rows, e.g. %s)\n", $message, count($rows), implode(',', array_slice($rows, 0, 5)));
    }
    if ($parsed['unmatched'] || $parsed['missing']) {
        printf("      headers unmatched: %s · missing: %s\n", implode(', ', $parsed['unmatched']), implode(', ', $parsed['missing']));
    }
    return $created;
}

/** Rows of a CSV in import/ as header => value arrays. */
function rows(string $file): array
{
    global $dir;
    $in = fopen("$dir/$file", 'r');
    $head = fgetcsv($in, escape: '');
    $out = [];
    while (($row = fgetcsv($in, escape: '')) !== false) {
        $out[] = array_combine($head, $row);
    }
    fclose($in);
    return $out;
}

/** Write rows to a temporary CSV for importFile(). */
function tempCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'seed') . '.csv';
    $out = fopen($path, 'w');
    fputcsv($out, array_keys($rows[0]), escape: '');
    foreach ($rows as $row) {
        fputcsv($out, array_values($row), escape: '');
    }
    fclose($out);
    return $path;
}

$admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1');
actAs($admin);

importFile('lookups_units', '01_units_new.csv');
importFile('lookups_material_categories', '02_material_categories_new.csv');
importFile('lookups_finishes', '03_finishes.csv');
importFile('vendors', '06_vendors.csv');
importFile('lookups_systems', '04_systems.csv');
importFile('lookups_systems', '04b_systems_extra.csv');
importFile('lookups_warehouses', '05_warehouses.csv');
foreach (['07_materials.csv', '07b_materials_alumil_pricelist.csv', '07c_materials_glass.csv', '07d_materials_catalogue_profiles.csv'] as $file) {
    importFile('materials', $file);
}
importFile('material_vendors', '08_material_suppliers.csv');
importFile('products', '10_products.csv');
importFile('product_bom', '11_product_bom.csv');

// Clients and projects: 2025 cost centres (test codes T25-nn) and the 2019–2021 MTO lookup (company codes).
$created = 0;
foreach (rows('12_projects.csv') as $p) {
    $client = DB::value('SELECT id FROM clients WHERE name=? AND deleted_at IS NULL', [$p['client']])
        ?: ClientRepository::save(['name' => $p['client'], 'type' => $p['client_type'], 'notes' => SOURCE]);
    if (!DB::value('SELECT id FROM projects WHERE (code=? OR name=?) AND deleted_at IS NULL', [$p['code'], $p['name']])) {
        ProjectRepository::save(['code' => $p['code'], 'name' => $p['name'], 'client_id' => $client, 'project_manager_id' => $admin,
            'stage' => 'production', 'status' => 'active',
            'notes' => trim(SOURCE . '. ' . ($p['project_manager_name'] ? 'Project manager on paper: ' . $p['project_manager_name'] . '. ' : '') . $p['notes'])]);
        $created++;
    }
}
printf("%-44s %5d projects created\n", '12_projects.csv', $created);
importFile('project_zones', '13_project_zones.csv');
importFile('project_items', '14_project_items.csv');

// MTOs from the 2021 template: the allocation sheet and its material balance, as drafts on Defense House.
$project = DB::value("SELECT id FROM projects WHERE code='37/2019' AND deleted_at IS NULL");
$headers = [
    'allocation' => ['date' => '2021-03-13', 'location_ref' => 'Build 7&3&13&6', 'boq_type' => 'master', 'notes' => 'For 126 fly-screen sashes, sliding models of buildings 6, 7, 3 and 13. Paper MTO 37/2019/121 rev 1 (prepared Eng. Bassant Mohamed, reviewed Eng. Omnia Ibrahim, approved Eng. Mohamed El Tahawy).'],
    'balance' => ['date' => '2021-03-13', 'location_ref' => 'Defense House', 'boq_type' => 'master', 'notes' => 'Material balance sheet of MTO 37/2019/121 (Napco/Al Jaber facade profiles, allocations 0–9 on paper).'],
];
$lines = rows('15_mto_lines_defense_house.csv');
foreach ($project ? $headers : [] as $key => $header) {
    $marker = SOURCE . " – MTO $key";
    $mto = DB::value("SELECT id FROM mtos WHERE project_id=? AND origin=? AND is_current=1 AND status='draft' AND deleted_at IS NULL", [$project, $marker])
        ?: \App\Modules\Mto\MtoRepository::save($header + ['project_id' => $project, 'zone_id' => null, 'origin' => $marker, 'vat_rate' => '14']);
    $number = DB::value('SELECT s.number FROM mtos r JOIN mto_series s ON s.id=r.series_id WHERE r.id=?', [$mto]);
    $present = array_flip(array_map(fn ($l) => $l['art_no'] . '|' . $l['description'], DB::all('SELECT art_no, description FROM mto_items WHERE mto_id=? AND deleted_at IS NULL', [$mto])));
    $group = array_values(array_filter($lines, fn ($l) => $l['mto'] === $key && !isset($present[$l['Art / code reference'] . '|' . $l['Description']])));
    if (!$group) {
        printf("%-44s already loaded\n", "MTO $key ($number)");
        continue;
    }
    $group = array_map(fn ($l) => ['MTO number' => $number, 'Required date' => date('Y-m-d', strtotime('+30 days'))] + array_diff_key($l, ['mto' => 1]), $group);
    importFile('mto_items', tempCsv($group), null, "MTO $key ($number)");
}

// Files: product drawings, catalogue pages on materials, catalogues on suppliers, original workbooks on projects.
$company = dirname(__DIR__) . '/database/seeds/company';
$owners = [
    'product' => fn ($k) => \App\Modules\Products\ProductRepository::resolve($k),
    'material' => fn ($k) => \App\Modules\Materials\MaterialRepository::resolve($k),
    'vendor' => fn ($k) => DB::value('SELECT id FROM vendors WHERE code=? AND deleted_at IS NULL', [$k]),
    'project' => fn ($k) => DB::value('SELECT id FROM projects WHERE code=? AND deleted_at IS NULL', [$k]),
];
$stored = $skipped = $missing = 0;
$failures = [];
if (!in_array('--no-files', $argv, true)) {
    foreach (rows('16_files.csv') as $f) {
        $path = str_starts_with($f['path'], '@repo/') ? dirname(__DIR__) . '/' . substr($f['path'], 6) : "$company/{$f['path']}";
        $owner = isset($owners[$f['entity']]) ? (int) $owners[$f['entity']]($f['key']) : 0;
        if (!$owner || !is_file($path)) {
            $missing++;
            continue;
        }
        $name = basename($path);
        if (DB::value('SELECT id FROM attachments WHERE entity_type=? AND entity_id=? AND original_name=? AND deleted_at IS NULL', [$f['entity'], $owner, $name])) {
            $skipped++;
            continue;
        }
        try {
            Attachments::store(['name' => $name, 'tmp_name' => $path, 'size' => filesize($path), 'error' => UPLOAD_ERR_OK, 'type' => ''], $f['entity'], $owner, $f['category'], $f['note']);
            $stored++;
        } catch (Throwable $e) {
            $failures[$e->getMessage()] = ($failures[$e->getMessage()] ?? 0) + 1;
        }
    }
    printf("%-44s %5d stored · %5d already present · %5d missing · %5d failed\n", '16_files.csv', $stored, $skipped, $missing, array_sum($failures));
    foreach (array_slice($failures, 0, 5, true) as $message => $count) {
        printf("      %s (%d)\n", $message, $count);
    }
}

// Opening stock per store: draft count from the 2025 ledger closing, evidence, then second-person approval.
$approver = (int) DB::value("SELECT u.id FROM users u JOIN role_permissions rp ON rp.role_id=u.role_id JOIN permissions p ON p.id=rp.permission_id
    WHERE p.`key`='inventory.opening.approve' AND u.id<>? AND u.is_active=1 AND u.deleted_at IS NULL ORDER BY u.id LIMIT 1", [$admin]);
foreach (['aluminium' => 'Factory – aluminium store', 'accessories' => 'Factory – accessories & tools store'] as $key => $name) {
    $warehouse = DB::value('SELECT id FROM warehouses WHERE name=? AND deleted_at IS NULL', [$name]);
    $reference = SOURCE . " – $key store closing 31-12-2025";
    if (!$warehouse || DB::value('SELECT id FROM stock_openings WHERE reference=? AND deleted_at IS NULL', [$reference])) {
        echo $warehouse ? "$name: opening already loaded\n" : "$name: warehouse missing, opening skipped\n";
        continue;
    }
    $opening = OpeningRepository::save(['warehouse_id' => $warehouse, 'date' => date('Y-m-d'), 'reference' => $reference,
        'notes' => 'Expected quantities from the 2025 store ledger, for testing only.']);
    importFile('stock_opening_items', "09_opening_count_{$key}_store.csv", fn ($r) => ['Opening count record number *' => (string) $opening] + $r);
    if (in_array('--no-post', $argv, true)) {
        continue;
    }
    if (!$approver) {
        echo "$name: no second user with opening approval permission; count left as draft\n";
        continue;
    }
    $paper = tempnam(sys_get_temp_dir(), 'cnt') . '.pdf';
    $evidence = Pdf::make();
    $evidence->WriteHTML('<h2>' . e($reference) . '</h2><p>Test evidence: expected quantities from the company 2025 store ledger.</p>');
    file_put_contents($paper, $evidence->Output('', 'S'));
    try {
        Attachments::store(['name' => "$key-store-ledger-2025.pdf", 'tmp_name' => $paper, 'size' => filesize($paper), 'error' => UPLOAD_ERR_OK, 'type' => 'application/pdf'], 'stock_opening', $opening, 'document');
        $approval = OpeningRepository::submit($opening);
        actAs($approver);
        Approval::decide($approval, 'approve', 'Company 2025 ledger closing loaded as test opening stock');
        echo "$name: opening posted\n";
    } catch (Throwable $e) {
        echo "$name: opening left as draft – " . $e->getMessage() . "\n";
    } finally {
        actAs($admin);
        @unlink($paper);
    }
}
echo "Company test data loaded. It is not company go-live data (doc 09 #26).\n";
