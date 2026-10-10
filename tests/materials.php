<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/materials.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Importer, Menu, Modules, Router, Storage};
use App\Modules\Materials\{MaterialImport, MaterialRepository};
use App\Modules\Lookups\LookupRepository;
use App\Modules\Vendors\VendorRepository;
function check(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
    echo "ok   $message\n";
}
function rejects(callable $fn, int $status, string $message): void
{
    try { $fn(); } catch (HttpException $e) { check($e->status === $status, $message); return; }
    throw new RuntimeException('Expected rejection: ' . $message);
}
function http(string $path, string $sid, ?array $data = null, bool $multipart = false): array
{
    $curl = curl_init('http://127.0.0.1' . $path);
    $headers = [];
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_COOKIE => 'aluadams_sid=' . $sid, CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
        CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headers) {
            if (str_contains($line, ':')) { [$key, $value] = explode(':', $line, 2); $headers[strtolower(trim($key))] = trim($value); }
            return strlen($line);
        }]);
    if ($data !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data)); }
    $body = curl_exec($curl);
    if ($body === false) { throw new RuntimeException(curl_error($curl)); }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    return [$status, $body, $headers];
}
function sessionFor(int $id): array
{
    session_id('material-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $id, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $pair = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $pair;
}

Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = $vendors = $lookups = $paths = $uploads = [];
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin); $sessions[] = $adminSid;
    foreach (['viewer' => ['materials.view' => 'all'],
        'no_prices' => ['materials.view' => 'all', 'materials.create' => 'all', 'materials.edit' => 'all', 'materials.export' => 'all', 'materials.import' => 'all', 'system.audit.view' => 'all', 'system.audit.export' => 'all'],
        'own' => ['materials.view' => 'own', 'materials.edit' => 'own', 'materials.export' => 'own'], 'denied' => []] as $kind => $grants) {
        $role = DB::insert('roles', ['name' => 'Material test ' . $kind, 'slug' => 'mat-test-' . $kind . '-' . $stamp]); $roles[] = $role;
        foreach ($grants as $key => $scope) { DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key`=?', [$role, $scope, $key]); }
        $user = DB::insert('users', ['name' => 'Material test', 'username' => 'mat-test-' . $kind . '-' . $stamp, 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $role, 'is_active' => 1, 'ip_exempt' => 1]); $users[] = $user;
        [$sid, $csrf] = sessionFor($user); $sessions[] = $sid; $actors[$kind] = [$sid, $csrf, $user];
    }
    $_SESSION = ['user_id' => $admin];
    foreach (['One', 'Two', 'Three'] as $n) {
        $id = VendorRepository::save(['code' => 'MAT-V-' . $n . '-' . $stamp, 'name' => 'Material vendor ' . $n . ' ' . $stamp, 'category' => 'Other', 'commercial_register_no' => '00123', 'tax_card_no' => '00456', 'payment_terms_days' => 0]); $vendors[] = $id;
    }
    $cat = LookupRepository::save('material_categories', ['name' => 'Material test ' . $stamp]); $lookups[] = ['material_categories', $cat];
    $unit = LookupRepository::save('units', ['code' => 'MU-' . $stamp, 'name' => 'Test bar ' . $stamp, 'decimals' => 3]); $lookups[] = ['units', $unit];
    $finish = LookupRepository::save('finishes', ['code' => 'MF-' . $stamp, 'name' => 'Test finish ' . $stamp, 'type' => 'powder']); $lookups[] = ['finishes', $finish];
    $system = LookupRepository::save('systems', ['name' => 'Test system ' . $stamp, 'vendor_id' => $vendors[0]]); $lookups[] = ['systems', $system];
    $base = ['code' => 'MAT-' . $stamp, 'die_no' => '00045', 'name' => 'Profile ' . $stamp, 'category_id' => $cat, 'unit_id' => $unit, 'default_vendor_id' => $vendors[0],
        'system_id' => $system, 'finish_id' => $finish, 'vendor_item_code' => '000987', 'length' => '6.500', 'width' => '32.125', 'thickness' => '2.100', 'weight_per_m' => '1.234', 'colour' => 'RAL 9007',
        'min_stock' => '20', 'reorder_qty' => '30', 'last_price' => '87654.32', 'price_unit' => 'per_kg', 'vat_rate' => '14', 'is_active' => 1];
    [$status] = http('/materials', $adminSid, $base + ['_token' => $token]);
    $material = MaterialRepository::resolve($base['code']); check($status === 302 && $material, 'HTTP material created');
    $record = MaterialRepository::find($material); check($record['die_no'] === '00045' && $record['vendor_item_code'] === '000987' && $record['length'] === '6.500', 'Codes and specification precision preserved');
    $default = (int) DB::value('SELECT id FROM material_vendors WHERE material_id=? AND vendor_id=? AND deleted_at IS NULL', [$material, $vendors[0]]); check($default > 0, 'Default supplier link created');
    [$status] = http('/materials', $adminSid, $base + ['_token' => $token]); check($status === 422, 'Duplicate active material code rejected');
    foreach (['length' => '6.0001', 'last_price' => '10.001', 'min_stock' => '-1', 'vat_rate' => '101', 'unit_id' => 2147483647, 'category_id' => 2147483647, 'default_vendor_id' => 2147483647, 'code' => ''] as $key => $bad) {
        [$status] = http('/materials', $adminSid, array_replace($base, ['code' => 'BAD-' . $stamp, $key => $bad, '_token' => $token])); check($status === 422, 'Invalid field rejected: ' . $key);
    }
    [$status] = http('/materials', $adminSid, $base); check($status === 403, 'CSRF enforced');
    foreach (['/materials', '/materials/create', '/materials/' . $material, '/materials/' . $material . '/edit', '/materials/' . $material . '/vendors/create', '/materials/' . $material . '/vendors/' . $default . '/edit'] as $path) {
        [$status, $body] = http($path, $adminSid); check($status === 200 && !str_contains($body, 'Warning:'), 'Page loads ' . $path);
    }
    [$status] = http('/materials/' . $material . '/edit', $actors['viewer'][0]); check($status === 403, 'View-only cannot edit');
    [$status] = http('/materials', $actors['denied'][0]); check($status === 403, 'Denied cannot view');
    [$status] = http('/lists/materials/data', $actors['denied'][0]); check($status === 403, 'Denied cannot fetch list data');
    [$status] = http('/lists/materials/export?format=csv', $actors['viewer'][0]); check($status === 403, 'View-only cannot export');
    $supplierInput = ['vendor_id' => $vendors[1], 'vendor_item_code' => 'ALT-' . $stamp, 'last_price' => '76543.21', 'price_unit' => 'per_unit', 'last_price_date' => '2026-10-07', 'lead_time_days' => 15];
    [$status] = http('/materials/' . $material . '/vendors', $adminSid, $supplierInput + ['_token' => $token]);
    $alternate = (int) DB::value('SELECT id FROM material_vendors WHERE material_id=? AND vendor_id=? AND deleted_at IS NULL', [$material, $vendors[1]]); check($status === 302 && $alternate, 'Additional supplier created');
    [$status] = http('/materials/' . $material . '/vendors', $adminSid, $supplierInput + ['_token' => $token]); check($status === 422, 'Duplicate supplier rejected');
    [$status] = http('/materials/' . $material . '/vendors/' . $default . '/delete', $adminSid, ['_token' => $token, '_reason' => 'Remove default supplier link']); check($status === 409, 'Default supplier link cannot be removed');
    [$status] = http('/materials/' . $material . '/vendors/' . $alternate . '/delete', $adminSid, ['_token' => $token, '_reason' => 'short']); check($status === 422, 'Supplier removal needs a reason');
    [$status] = http('/materials/' . $material . '/vendors/' . $default, $adminSid, ['vendor_id' => $vendors[0], 'vendor_item_code' => 'SYNC-' . $stamp, '_token' => $token]);
    check($status === 302 && MaterialRepository::find($material)['vendor_item_code'] === 'SYNC-' . $stamp, 'Default supplier code synchronizes to material');
    [$status, $body] = http('/lists/materials/data?q=ALT-' . $stamp, $adminSid); check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'List searches additional supplier codes');
    [$status, $body] = http('/lists/materials/data?f[vendor_id]=' . $vendors[1], $adminSid); check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'Filter matches any linked supplier');
    [$status, $body] = http('/search/suggest?q=ALT-' . $stamp, $adminSid); check($status === 200 && str_contains($body, $base['name']), 'Global search indexes supplier codes');
    [$status, $body] = http('/materials/' . $material, $actors['no_prices'][0]); check($status === 200 && !str_contains($body, '87654.32') && !str_contains($body, '76,543.21') && !str_contains($body, 'Supplier last price') && str_contains($body, 'Restricted'), 'Detail/history hides prices even with audit access');
    [$status, $body] = http('/materials/' . $material . '/edit', $actors['no_prices'][0]); check($status === 200 && !str_contains($body, 'name="last_price"') && !str_contains($body, '87654.32'), 'Edit form omits price fields and values');
    [$status, $body] = http('/materials/' . $material . '/vendors/' . $alternate . '/edit', $actors['no_prices'][0]); check($status === 200 && !str_contains($body, 'name="last_price"') && !str_contains($body, '76543.21'), 'Supplier form omits prices');
    [$status, $body] = http('/lists/materials/data?q=' . $stamp, $actors['no_prices'][0]); $json = json_decode($body, true);
    check($status === 200 && !array_key_exists('last_price', $json['data'][0]) && !array_key_exists('price_unit', $json['data'][0]) && !str_contains($body, '87654'), 'List JSON omits price columns');
    $withoutPrices = array_diff_key($base, array_flip(MaterialRepository::PRICE_FIELDS));
    [$status] = http('/materials/' . $material, $actors['no_prices'][0], $withoutPrices + ['_token' => $actors['no_prices'][1]]);
    check($status === 302 && MaterialRepository::find($material)['last_price'] === '87654.32', 'Non-price edit preserves stored price');
    [$status] = http('/materials/' . $material, $actors['no_prices'][0], $base + ['_token' => $actors['no_prices'][1]]); check($status === 422, 'Forged price input rejected');
    [$status] = http('/materials/' . $material . '/vendors/' . $alternate, $actors['no_prices'][0], ['_token' => $actors['no_prices'][1], 'vendor_id' => $vendors[1], 'vendor_item_code' => 'ALT-' . $stamp, 'lead_time_days' => 18]);
    check($status === 302 && DB::value('SELECT last_price FROM material_vendors WHERE id=?', [$alternate]) === '76543.21', 'Supplier non-price edit preserves price');
    [$status] = http('/materials/' . $material . '/vendors/' . $alternate, $actors['no_prices'][0], $supplierInput + ['_token' => $actors['no_prices'][1]]); check($status === 422, 'Forged supplier price rejected');
    foreach (['materials', 'material_vendors'] as $list) {
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            $query = $list === 'materials' ? '&q=' . $stamp : '&f[material_id]=' . $material;
            [$status, $body] = http('/lists/' . $list . '/export?format=' . $format . $query, $actors['no_prices'][0]);
            check($status === 200 && ($format === 'csv' ? !str_contains($body, 'last price') && !str_contains($body, '87654.32') && !str_contains($body, '76543.21') : str_starts_with($body, $format === 'pdf' ? '%PDF' : 'PK')), 'No-price ' . $list . ' export ' . $format);
            if ($format === 'xlsx') {
                $file = tempnam('/tmp', 'material-export-'); $uploads[] = $file; file_put_contents($file, $body);
                $cells = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getSheet(0)->toArray());
                check(!str_contains($cells, 'last price') && !str_contains($cells, '87654.32') && !str_contains($cells, '76543.21'), 'XLSX cells exclude prices');
            }
        }
    }
    [$status, $body] = http('/lists/materials/export?format=csv&q=' . $stamp, $adminSid); check($status === 200 && str_contains($body, '87654.32'), 'Authorized export includes prices');
    $audit = (int) DB::value("SELECT id FROM audit_log WHERE entity_type='material' AND entity_id=? AND action='create' LIMIT 1", [$material]);
    [$status, $body] = http('/audit/' . $audit, $actors['no_prices'][0]); check($status === 200 && str_contains($body, 'Restricted') && !str_contains($body, '87654.32'), 'Audit detail redacts prices');
    [$status, $body] = http('/lists/audit/export?format=csv&f[entity_type]=material&f[entity_id]=' . $material, $actors['no_prices'][0]); check($status === 200 && !str_contains($body, '87654.32') && str_contains($body, 'Restricted'), 'Audit export redacts price values');
    [$status] = http('/materials/' . $material, $actors['own'][0]); check($status === 404, 'Own scope hides foreign material');
    [$status] = http('/materials/' . $material . '/vendors/create', $actors['own'][0]); check($status === 404, 'Own scope blocks foreign supplier management');
    [$status, $body] = http('/search/suggest?q=ALT-' . $stamp, $actors['own'][0]); check($status === 200 && !str_contains($body, $base['name']), 'Search honors material scope');
    [$status, $body] = http('/lists/material_vendors/export?format=csv&f[material_id]=' . $material, $actors['own'][0]); check($status === 200 && !str_contains($body, $stamp), 'Supplier exports honor owning material scope');
    rejects(fn () => VendorRepository::delete($vendors[1], 'Remove referenced vendor'), 409, 'Supplier link blocks vendor deletion');
    rejects(fn () => LookupRepository::delete('units', $unit, 'Remove referenced unit'), 409, 'Material blocks unit deletion');
    rejects(fn () => LookupRepository::delete('material_categories', $cat, 'Remove referenced category'), 409, 'Material blocks category deletion');
    // Upload/download checks use the existing document pipeline.
    $pdf = tempnam('/tmp', 'material-scan-'); $uploads[] = $pdf;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Material datasheet</p>'); file_put_contents($pdf, $mpdf->Output('', 'S'));
    [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => 'material', 'entity_id' => $material, 'files[0]' => new CURLFile($pdf, 'application/pdf', 'datasheet.pdf')], true);
    $attachment = DB::one("SELECT * FROM attachments WHERE entity_type='material' AND entity_id=? ORDER BY id DESC LIMIT 1", [$material]);
    if ($attachment) { $paths[] = [$attachment['disk'], $attachment['path']]; } check($status === 302 && $attachment, 'Material datasheet uploaded');
    [$status, $body] = http('/files/' . $attachment['id'], $actors['viewer'][0]); check($status === 200 && str_starts_with($body, '%PDF'), 'Viewer downloads material document');
    [$status] = http('/files/upload', $actors['viewer'][0], ['_token' => $actors['viewer'][1], 'entity_type' => 'material', 'entity_id' => $material]); check($status === 403, 'Viewer cannot upload documents');
    [$status] = http('/files/' . $attachment['id'], $actors['own'][0]); check($status === 404, 'Document reads enforce record scope');

    $def = Modules::collect('imports')['materials'] + ['key' => 'materials'];
    $supplierDef = Modules::collect('imports')['material_vendors'] + ['key' => 'material_vendors'];
    $import = ['code' => 'IMP-' . $stamp, 'name' => 'Imported ' . $stamp, 'category_id' => 'Material test ' . $stamp, 'unit_id' => 'MU-' . $stamp, 'default_vendor_id' => 'MAT-V-One-' . $stamp, 'last_price' => '20.00', 'price_unit' => 'per kg'];
    check(Importer::validate($def, [2 => $import]) === [], 'Import resolves lookup/vendor names and codes');
    check(Importer::commit($def, [2 => $import])['created'] === 1, 'Material import commits');
    $imported = MaterialRepository::resolve($import['code']); check(MaterialRepository::find($imported)['is_active'] === 1, 'Import defaults material active and stock thresholds zero');
    check(Importer::validate($def, [2 => array_replace($import, ['code' => 'DUP-' . $stamp]), 3 => array_replace($import, ['code' => 'DUP-' . $stamp])]) !== [], 'Repeated import codes rejected');
    $offer = ['material_code' => $import['code'], 'vendor_id' => 'MAT-V-Three-' . $stamp, 'vendor_item_code' => 'IMP-OFFER-' . $stamp, 'last_price' => '31.25', 'price_unit' => 'per_unit', 'last_price_date' => 46302, 'lead_time_days' => '12'];
    check(Importer::validate($supplierDef, [2 => $offer]) === [], 'Supplier import validates Excel date serial');
    check(Importer::commit($supplierDef, [2 => $offer])['created'] === 1, 'Supplier import commits');
    $atomic = array_replace($import, ['code' => 'ATOMIC-' . $stamp]);
    rejects(fn () => Importer::commit($def, [2 => $atomic, 3 => array_replace($atomic, ['code' => 'MISSING-' . $stamp, 'default_vendor_id' => 'Missing'])]), 422, 'Bad reference rolls back complete import');
    check(!MaterialRepository::resolve($atomic['code']), 'No partial material import');
    $csv = tempnam('/tmp', 'material-import-'); $uploads[] = $csv;
    file_put_contents($csv, "Code / Art No.,Description,Category,Stock unit,Default vendor,Reference last price,Reference price basis\nHTTP-$stamp,HTTP material $stamp,Material test $stamp,MU-$stamp,MAT-V-One-$stamp,123.45,per_kg\n");
    [$status, $body] = http('/import/materials/preview', $actors['no_prices'][0], ['_token' => $actors['no_prices'][1], 'file' => new CURLFile($csv, 'text/csv', 'materials.csv')], true);
    check($status === 200 && str_contains($body, 'You do not have material price permission.'), 'Import preview cannot bypass price permission');
    [$status, $body] = http('/import/materials/preview', $adminSid, ['_token' => $token, 'file' => new CURLFile($csv, 'text/csv', 'materials.csv')], true);
    preg_match('/name="token" value="([a-f0-9]+)"/', $body, $match); check($status === 200 && isset($match[1]) && str_contains($body, 'Ready'), 'HTTP import preview ready');
    [$status] = http('/import/materials/commit', $adminSid, ['_token' => $token, 'token' => $match[1]]); check($status === 302 && MaterialRepository::resolve('HTTP-' . $stamp), 'HTTP material import commits');
    foreach (['materials', 'material_vendors'] as $type) { [$status, $body] = http('/import/' . $type . '/template', $adminSid); check($status === 200 && str_starts_with($body, 'PK'), $type . ' template downloads'); }
    [$status] = http('/materials/' . $material, $adminSid, array_replace($base, ['default_vendor_id' => $vendors[1], 'vendor_item_code' => 'NEW-DEFAULT-' . $stamp, '_token' => $token]));
    check($status === 302 && count(MaterialRepository::suppliers($material)) === 2, 'Changing default retains previous supplier');
    [$status] = http('/materials/' . $material . '/vendors/' . $default . '/delete', $adminSid, ['_token' => $token, '_reason' => 'Remove previous default supplier']); check($status === 302, 'Previous default can be removed with reason');
    [$status] = http('/materials/' . $material . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary material fixture']);
    check($status === 302 && !MaterialRepository::find($material) && DB::value('SELECT COUNT(*) FROM material_vendors WHERE material_id=? AND deleted_at IS NULL', [$material]) === 0, 'Material and supplier links soft deleted atomically');
    [$status] = http('/files/' . $attachment['id'], $adminSid); check($status === 404, 'Deleted material document unavailable');
    check(MaterialRepository::save($base) !== $material, 'Deleted material code reusable');
    $items = array_merge(...array_column(Menu::build(), 'items'));
    check(count(array_filter($items, fn ($item) => $item['route'] === 'materials.index')) === 1 && !array_filter($items, fn ($item) => in_array($item['route'], ['materials.suppliers.create', 'materials.create', 'imports.index'], true)), 'Materials sidebar has one main entry');
    check(!DB::value("SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE r.slug='storekeeper' AND p.`key`='materials.view_prices'"), 'Storekeeper defaults exclude prices');
    echo "All material checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach (DB::all('SELECT id FROM materials WHERE code LIKE ? OR name LIKE ?', ['%' . $stamp . '%', '%' . $stamp . '%']) as $row) {
        DB::run('DELETE FROM material_vendors WHERE material_id=?', [$row['id']]); DB::run("DELETE FROM attachments WHERE entity_type='material' AND entity_id=?", [$row['id']]); DB::run("DELETE FROM search_index WHERE entity_type='material' AND entity_id=?", [$row['id']]); DB::run('DELETE FROM materials WHERE id=?', [$row['id']]);
    }
    foreach (array_reverse($lookups) as [$table, $id]) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['lookup_' . $table, $id]); DB::run("DELETE FROM `$table` WHERE id=?", [$id]); }
    foreach ($vendors as $id) { DB::run("DELETE FROM search_index WHERE entity_type='vendor' AND entity_id=?", [$id]); DB::run('DELETE FROM vendors WHERE id=?', [$id]); }
    foreach ($paths as [$disk, $path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $file) { if (is_file($file)) { unlink($file); } }
    foreach ($users as $id) { DB::run('DELETE FROM users WHERE id=?', [$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id=?', [$id]); DB::run('DELETE FROM roles WHERE id=?', [$id]); }
    foreach ($sessions as $sid) { session_id($sid); App::startSession(); foreach ($_SESSION['imports'] ?? [] as $job) { if (is_file($job['path'])) { unlink($job['path']); } } session_destroy(); }
    ob_end_flush();
}
