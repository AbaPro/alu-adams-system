<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/products_assets.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Importer, Menu, Modules, Router, Storage};
use App\Modules\Materials\MaterialRepository;
use App\Modules\Products\{ProductImport, ProductRepository};
use App\Modules\Assets\{AssetImport, AssetRepository};
use App\Core\{Alarms, Audit, Form, ListQuery, View};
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
    session_id('catalog-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $id, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $pair = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $pair;
}

function labelledControls(string $html, string $source): int
{
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($doc);
    $count = 0;
    foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //select | //textarea') as $control) {
        $names = [];
        $id = $control->getAttribute('id');
        if ($id !== '') {
            foreach ($xpath->query('//label[@for="' . $id . '"]') as $label) { $names[] = $label->textContent; }
        }
        foreach ($xpath->query('ancestor::label', $control) as $label) { $names[] = $label->textContent; }
        $names[] = $control->getAttribute('aria-label');
        foreach (preg_split('/\s+/', $control->getAttribute('aria-labelledby')) as $ref) {
            if ($ref !== '') { foreach ($xpath->query('//*[@id="' . $ref . '"]') as $label) { $names[] = $label->textContent; } }
        }
        $meaningful = array_filter($names, fn ($name) => preg_match('/[\p{L}\p{N}]/u', $name));
        if (!$meaningful) { throw new RuntimeException("Unlabelled control in $source: " . ($control->getAttribute('name') ?: $id)); }
        $count++;
    }
    return $count;
}
Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = $vendors = $lookups = $materials = $assets = $products = $uploads = $paths = [];
$rule = 'test_asset_' . $stamp;
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin); $sessions[] = $adminSid;
    foreach (['viewer' => ['products.view' => 'all', 'materials.view' => 'all', 'assets.view' => 'all'],
        'editor' => ['products.view' => 'all', 'products.edit' => 'all', 'products.export' => 'all', 'products.import' => 'all', 'materials.view' => 'all', 'assets.view' => 'all', 'assets.edit' => 'all', 'assets.export' => 'all', 'assets.import' => 'all', 'system.audit.view' => 'all', 'system.audit.export' => 'all'],
        'assigned' => ['assets.view' => 'assigned', 'assets.edit' => 'assigned', 'assets.export' => 'assigned', 'products.view' => 'own', 'products.edit' => 'own', 'products.export' => 'own', 'materials.view' => 'all'],
        'export_own' => ['assets.view' => 'all', 'assets.export' => 'own', 'products.view' => 'all', 'products.export' => 'own'],
        'no_materials' => ['products.view' => 'all', 'products.edit' => 'all', 'products.export' => 'all'], 'denied' => []] as $kind => $grants) {
        $role = DB::insert('roles', ['name' => 'Catalog test ' . $kind, 'slug' => 'cat-test-' . $kind . '-' . $stamp]); $roles[] = $role;
        foreach ($grants as $key => $scope) { DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key`=?', [$role, $scope, $key]); }
        $user = DB::insert('users', ['name' => 'Catalog test ' . $kind, 'username' => 'cat-test-' . $kind . '-' . $stamp, 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $role, 'is_active' => 1, 'ip_exempt' => 1]); $users[] = $user;
        [$sid, $csrf] = sessionFor($user); $sessions[] = $sid; $actors[$kind] = [$sid, $csrf, $user];
    }
    $_SESSION = ['user_id' => $admin];
    $vendor = VendorRepository::save(['code' => 'CAT-V-' . $stamp, 'name' => 'Catalog vendor ' . $stamp, 'category' => 'Other', 'commercial_register_no' => '00123', 'tax_card_no' => '00456', 'payment_terms_days' => 0]); $vendors[] = $vendor;
    $system = LookupRepository::save('systems', ['name' => 'Catalog system ' . $stamp]); $lookups[] = ['systems', $system];
    $finish = LookupRepository::save('finishes', ['code' => 'CAT-F-' . $stamp, 'name' => 'Catalog finish ' . $stamp, 'type' => 'powder']); $lookups[] = ['finishes', $finish];
    $cat = (int) DB::value('SELECT id FROM material_categories WHERE deleted_at IS NULL LIMIT 1');
    $unit = (int) DB::value('SELECT id FROM units WHERE deleted_at IS NULL LIMIT 1');
    $assetCat = (int) DB::value('SELECT id FROM asset_categories WHERE deleted_at IS NULL LIMIT 1');
    $materialBase = ['code' => 'CAT-M-' . $stamp, 'name' => 'Catalog material ' . $stamp, 'category_id' => $cat, 'unit_id' => $unit, 'default_vendor_id' => $vendor, 'min_stock' => 0, 'reorder_qty' => 0, 'is_active' => 1, 'last_price' => '87654.32', 'price_unit' => 'per_unit'];
    $material = MaterialRepository::save($materialBase); $materials[] = $material;
    $productBase = ['code' => 'CAT-P-' . $stamp, 'name' => 'Catalog product ' . $stamp, 'category' => 'window', 'system_id' => $system, 'default_finish_id' => $finish, 'default_glass' => '6 mm clear'];
    [$status] = http('/products', $adminSid, $productBase + ['_token' => $token]);
    $product = ProductRepository::resolve($productBase['code']); $products[] = $product; check($status === 302 && $product, 'HTTP product created');
    [$status] = http('/products', $adminSid, $productBase + ['_token' => $token]); check($status === 422, 'Duplicate product rejected');
    [$status] = http('/products', $adminSid, array_replace($productBase, ['code' => 'INVALID-' . $stamp, 'system_id' => 2147483647, '_token' => $token])); check($status === 422, 'Missing system rejected');
    [$status] = http('/products', $adminSid, $productBase); check($status === 403, 'Product creation requires CSRF');
    $bomBase = ['material_id' => $material, 'qty_per_unit' => '2.125', 'cut_angle' => '45–45', 'notes' => 'Fixed quantity'];
    [$status] = http('/products/' . $product . '/bom', $adminSid, $bomBase + ['_token' => $token]);
    $bom = (int) DB::value('SELECT id FROM product_bom WHERE product_id=? AND deleted_at IS NULL', [$product]); check($status === 302 && $bom, 'HTTP BOM material created');
    [$status] = http('/products/' . $product . '/bom', $adminSid, $bomBase + ['_token' => $token]); check($status === 422, 'Duplicate BOM material rejected');
    foreach (['0', '-1', '1.0001'] as $bad) {
        [$status] = http('/products/' . $product . '/bom/' . $bom, $adminSid, array_replace($bomBase, ['qty_per_unit' => $bad, '_token' => $token])); check($status === 422, 'Invalid BOM quantity rejected: ' . $bad);
    }
    [$status, $body] = http('/products/' . $product, $actors['viewer'][0]); check($status === 200 && str_contains($body, '2.125') && !str_contains($body, '87654'), 'BOM visible without material prices');
    [$status, $body] = http('/products/' . $product, $actors['no_materials'][0]); check($status === 200 && !str_contains($body, $materialBase['name']), 'BOM respects material visibility');
    [$status] = http('/products/' . $product . '/bom', $actors['no_materials'][0], $bomBase + ['_token' => $actors['no_materials'][1]]); check($status === 422, 'BOM cannot use invisible material');
    [$status] = http('/products/' . $product . '/edit', $actors['viewer'][0]); check($status === 403, 'Viewer cannot edit product');
    [$status] = http('/products/' . $product, $actors['assigned'][0]); check($status === 404, 'Own product scope blocks foreign detail');
    [$status] = http('/products/' . $product . '/bom/' . $bom . '/edit', $actors['assigned'][0]); check($status === 404, 'Own product edit scope blocks foreign BOM');
    rejects(fn () => MaterialRepository::delete($material, 'Delete material used in product BOM'), 409, 'Material deletion guarded by live BOM');
    rejects(fn () => LookupRepository::delete('systems', $system, 'Delete system used in product'), 409, 'System deletion guarded by product');
    rejects(fn () => LookupRepository::delete('finishes', $finish, 'Delete finish used in product'), 409, 'Finish deletion guarded by product');
    MaterialRepository::save(array_replace($materialBase, ['is_active' => 0]), $material);
    [$status] = http('/products/' . $product . '/bom/' . $bom, $adminSid, $bomBase + ['_token' => $token]); check($status === 422, 'Inactive material cannot be added or updated in BOM');
    MaterialRepository::save($materialBase, $material);

    $assetBase = ['asset_code' => 'CAT-A-' . $stamp, 'name' => 'Catalog asset ' . $stamp, 'category_id' => $assetCat, 'serial_no' => '000123', 'location' => 'Workshop ' . $stamp,
        'custodian_user_id' => $actors['assigned'][2], 'vendor_id' => $vendor, 'purchase_date' => date('Y-m-d', strtotime('-1 year')), 'purchase_value' => '76543.21',
        'warranty_until' => date('Y-m-d', strtotime('+7 days')), 'next_maintenance_at' => date('Y-m-d', strtotime('+1 day')), 'status' => 'active'];
    [$status] = http('/asset-register', $adminSid, $assetBase + ['_token' => $token]);
    $asset = AssetRepository::resolve($assetBase['asset_code']); $assets[] = $asset; check($status === 302 && $asset, 'HTTP asset created');
    [$status] = http('/asset-register', $adminSid, $assetBase + ['_token' => $token]); check($status === 422, 'Duplicate asset code rejected');
    foreach (['purchase_value' => '12.345', 'warranty_until' => '2000-01-01', 'custodian_user_id' => 2147483647, 'status' => 'broken', 'location' => ''] as $key => $bad) {
        [$status] = http('/asset-register', $adminSid, array_replace($assetBase, ['asset_code' => 'BAD-' . $stamp, $key => $bad, '_token' => $token])); check($status === 422, 'Invalid asset field rejected: ' . $key);
    }
    foreach (['/products', '/asset-register', '/lists/products/data', '/lists/assets/data', '/lists/product_bom/data', '/lists/asset_maintenance/data'] as $path) {
        [$status] = http($path, $actors['denied'][0]); check($status === 403, 'Denied access: ' . $path);
    }
    [$status] = http('/asset-register/' . $asset, $actors['assigned'][0]); check($status === 200, 'Assigned custodian can view asset created by admin');
    $otherAsset = AssetRepository::save(array_replace($assetBase, ['asset_code' => 'CAT-OTHER-' . $stamp, 'custodian_user_id' => null])); $assets[] = $otherAsset;
    [$status] = http('/asset-register/' . $otherAsset, $actors['assigned'][0]); check($status === 404, 'Custodian cannot view unassigned foreign asset');
    [$status, $body] = http('/lists/assets/data?q=' . $stamp, $actors['assigned'][0]); check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'Assigned scope enforced in list');
    [$status, $body] = http('/lists/assets/export?format=csv&q=' . $stamp, $actors['assigned'][0]); check($status === 200 && str_contains($body, $assetBase['asset_code']) && !str_contains($body, 'CAT-OTHER-'), 'Assigned scope enforced in export');
    [$status, $body] = http('/lists/assets/export?format=csv&q=' . $stamp, $actors['export_own'][0]); check($status === 200 && !str_contains($body, $assetBase['asset_code']), 'Asset export scope intersects broader view scope');
    [$status, $body] = http('/lists/products/export?format=csv&q=' . $stamp, $actors['export_own'][0]); check($status === 200 && !str_contains($body, $productBase['code']), 'Product export scope intersects broader view scope');
    [$status, $body] = http('/search/suggest?q=' . $stamp, $actors['assigned'][0]); check($status === 200 && str_contains($body, $assetBase['name']) && !str_contains($body, $productBase['name']) && !str_contains($body, 'CAT-OTHER-'), 'Search applies product own and asset assigned scopes');
    foreach (['/asset-register/' . $asset, '/asset-register/' . $asset . '/edit', '/lists/assets/data?q=' . $stamp, '/lists/assets/export?format=csv&q=' . $stamp] as $path) {
        [$status, $body] = http($path, $actors['editor'][0]); check($status === 200 && !str_contains($body, '76543') && !str_contains($body, '76,543') && !str_contains($body, 'name="purchase_value"'), 'Asset value protected: ' . $path);
    }
    $nonFinancial = array_diff_key($assetBase, ['purchase_value' => true]);
    [$status] = http('/asset-register/' . $asset, $actors['editor'][0], $nonFinancial + ['_token' => $actors['editor'][1]]);
    check($status === 302 && AssetRepository::find($asset)['purchase_value'] === '76543.21', 'Non-financial edit preserves purchase value');
    [$status] = http('/asset-register/' . $asset, $actors['editor'][0], $assetBase + ['_token' => $actors['editor'][1]]); check($status === 422, 'Forged asset value rejected');
    $maintBase = ['date' => date('Y-m-d'), 'type' => 'Preventive', 'cost' => '12345.67', 'vendor_id' => $vendor, 'next_due_at' => date('Y-m-d', strtotime('+30 days')), 'notes' => 'Scheduled service'];
    [$status] = http('/asset-register/' . $asset . '/maintenance', $adminSid, $maintBase + ['_token' => $token]);
    $maint = (int) DB::value('SELECT id FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL', [$asset]);
    check($status === 302 && $maint && AssetRepository::find($asset)['next_maintenance_at'] === $maintBase['next_due_at'], 'Maintenance creates history and updates next due date');
    [$status] = http('/asset-register/' . $asset . '/maintenance', $adminSid, array_replace($maintBase, ['date' => date('Y-m-d', strtotime('+1 day')), '_token' => $token])); check($status === 422, 'Future completed maintenance rejected');
    [$status] = http('/asset-register/' . $asset . '/maintenance', $adminSid, array_replace($maintBase, ['cost' => '1.001', '_token' => $token])); check($status === 422, 'Maintenance cost precision enforced');
    [$status] = http('/asset-register/' . $asset . '/maintenance/' . $maint, $actors['editor'][0], $maintBase + ['_token' => $actors['editor'][1]]); check($status === 422, 'Forged maintenance cost rejected');
    [$status] = http('/asset-register/' . $asset . '/maintenance/' . $maint, $actors['editor'][0], array_diff_key($maintBase, ['cost' => true]) + ['_token' => $actors['editor'][1]]);
    check($status === 302 && DB::value('SELECT cost FROM asset_maintenance WHERE id=?', [$maint]) === '12345.67', 'Non-financial maintenance edit preserves cost');
    foreach (['/asset-register/' . $asset, '/asset-register/' . $asset . '/maintenance/' . $maint . '/edit', '/lists/asset_maintenance/export?format=csv&f[asset_id]=' . $asset] as $path) {
        [$status, $body] = http($path, $actors['editor'][0]); check($status === 200 && !str_contains($body, '12345') && !str_contains($body, '12,345') && !str_contains($body, 'name="cost"'), 'Maintenance value/history protected: ' . $path);
    }
    [$status] = http('/asset-register/' . $otherAsset . '/maintenance/' . $maint . '/edit', $adminSid); check($status === 404, 'Maintenance line cannot cross parent');
    $otherProduct = ProductRepository::save(array_replace($productBase, ['code' => 'CAT-OTHER-P-' . $stamp])); $products[] = $otherProduct;
    [$status] = http('/products/' . $otherProduct . '/bom/' . $bom . '/edit', $adminSid); check($status === 404, 'BOM line cannot cross parent');
    $historical = AssetRepository::saveMaintenance($asset, array_replace($maintBase, ['date' => date('Y-m-d', strtotime('-2 days')), 'next_due_at' => date('Y-m-d', strtotime('+15 days'))]));
    check(AssetRepository::find($asset)['next_maintenance_at'] === $maintBase['next_due_at'], 'Historical maintenance does not overwrite latest schedule');
    AssetRepository::deleteMaintenance($asset, $maint, 'Remove latest temporary service record');
    check(AssetRepository::find($asset)['next_maintenance_at'] === date('Y-m-d', strtotime('+15 days')), 'Removing latest maintenance restores previous schedule');
    $manualDate = date('Y-m-d', strtotime('+40 days'));
    AssetRepository::save(array_replace($assetBase, ['next_maintenance_at' => $manualDate]), $asset);
    AssetRepository::deleteMaintenance($asset, $historical, 'Remove historical service after manual schedule');
    check(AssetRepository::find($asset)['next_maintenance_at'] === $manualDate, 'Maintenance removal preserves manual schedule override');
    $reorderOld = AssetRepository::saveMaintenance($asset, array_replace($maintBase, ['date' => date('Y-m-d', strtotime('-2 days')), 'next_due_at' => date('Y-m-d', strtotime('+15 days'))]));
    $reorderLatest = AssetRepository::saveMaintenance($asset, $maintBase);
    AssetRepository::saveMaintenance($asset, array_replace($maintBase, ['date' => date('Y-m-d', strtotime('-3 days'))]), $reorderLatest);
    check(AssetRepository::find($asset)['next_maintenance_at'] === date('Y-m-d', strtotime('+15 days')), 'Moving latest maintenance into history restores chronological schedule');
    AssetRepository::saveMaintenance($asset, array_replace($maintBase, ['date' => date('Y-m-d', strtotime('-2 days')), 'next_due_at' => null]), $reorderOld);
    check(AssetRepository::find($asset)['next_maintenance_at'] === null, 'Clearing latest next due date clears its managed schedule');

    // Use a private test rule and only a fixture custodian; never scan real application alarm rules.
    AssetRepository::save($assetBase, $asset);
    $items = array_values(array_filter(AssetRepository::alarmItems('maintenance'), fn ($item) => $item['entity_id'] === $asset));
    check(count($items) === 1 && $items[0]['recipients'] === [$actors['assigned'][2]], 'Maintenance alarm targets authorized custodian');
    check(Alarms::sync($rule, $items) === [1, 0] && Alarms::sync($rule, $items) === [0, 0], 'Repeated alarm scan deduplicates notifications');
    check((int) DB::value('SELECT COUNT(*) FROM notifications WHERE type=?', ['alarm.' . $rule]) === 1, 'One notification for repeated condition');
    $warranty = array_values(array_filter(AssetRepository::alarmItems('warranty'), fn ($item) => $item['entity_id'] === $asset)); check(count($warranty) === 1, 'Warranty reminder at configured interval');
    AssetRepository::save(array_replace($assetBase, ['next_maintenance_at' => date('Y-m-d', strtotime('-2 days'))]), $asset);
    $overdue = array_values(array_filter(AssetRepository::alarmItems('maintenance'), fn ($item) => $item['entity_id'] === $asset)); check(count($overdue) === 1 && $overdue[0]['severity'] === 'warning', 'Overdue maintenance raises warning');
    AssetRepository::save(array_replace($assetBase, ['custodian_user_id' => $actors['denied'][2]]), $asset);
    check(!array_filter(AssetRepository::alarmItems('maintenance'), fn ($item) => $item['entity_id'] === $asset), 'Alarm does not disclose asset to unauthorized custodian');
    AssetRepository::save(array_replace($assetBase, ['status' => 'retired']), $asset);
    check(!array_filter(AssetRepository::alarmItems('maintenance'), fn ($item) => $item['entity_id'] === $asset) && Alarms::sync($rule, []) === [0, 1], 'Retired asset reminder disappears and alarm resolves');
    AssetRepository::save($assetBase, $asset);

    rejects(fn () => VendorRepository::delete($vendor, 'Delete vendor linked to temporary assets'), 409, 'Vendor deletion guarded by linked business records');
    rejects(fn () => LookupRepository::delete('asset_categories', $assetCat, 'Delete category linked to temporary assets'), 409, 'Asset category deletion guarded');
    [$status] = http('/asset-register/' . $asset . '/maintenance/' . $reorderOld . '/delete', $adminSid, ['_token' => $token, '_reason' => 'short']); check($status === 422, 'Maintenance removal needs justification');
    [$status, $body] = http('/lists/asset_maintenance/export?format=csv&f[asset_id]=' . $asset, $actors['assigned'][0]); check($status === 200 && str_contains($body, $assetBase['asset_code']), 'Custodian can export assigned maintenance');
    foreach (['asset' => $asset, 'asset_maintenance' => $reorderOld] as $entity => $entityId) {
        $audit = (int) DB::value('SELECT id FROM audit_log WHERE entity_type=? AND entity_id=? AND action=? ORDER BY id LIMIT 1', [$entity, $entityId, 'create']);
        [$status, $body] = http('/audit/' . $audit, $actors['editor'][0]); check($status === 200 && str_contains($body, 'Restricted') && !str_contains($body, '76543.21') && !str_contains($body, '12345.67'), 'Audit redacts financial fields: ' . $entity);
        [$status, $body] = http('/lists/audit/export?format=csv&f[entity_type]=' . $entity . '&f[entity_id]=' . $entityId, $actors['editor'][0]); check($status === 200 && str_contains($body, 'Restricted') && !str_contains($body, '76543.21') && !str_contains($body, '12345.67'), 'Audit export redacts financial fields: ' . $entity);
    }
    $pdf = tempnam('/tmp', 'catalog-doc-'); $uploads[] = $pdf;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Catalog drawing and asset document</p>'); file_put_contents($pdf, $mpdf->Output('', 'S'));
    foreach (['product' => $product, 'asset' => $asset] as $entity => $entityId) {
        [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => $entity, 'entity_id' => $entityId, 'files[0]' => new CURLFile($pdf, 'application/pdf', 'drawing.pdf')], true);
        $attachment = DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=? ORDER BY id DESC LIMIT 1', [$entity, $entityId]);
        if ($attachment) { $paths[] = [$attachment['disk'], $attachment['path']]; }
        check($status === 302 && $attachment, 'Document uploaded: ' . $entity);
        $attachments[$entity] = $attachment;
        [$status, $body] = http('/files/' . $attachment['id'], $actors['viewer'][0]); check($status === 200 && str_starts_with($body, '%PDF'), 'View-only can download document: ' . $entity);
        [$status] = http('/files/upload', $actors['viewer'][0], ['_token' => $actors['viewer'][1], 'entity_type' => $entity, 'entity_id' => $entityId]); check($status === 403, 'View-only cannot upload document: ' . $entity);
        [$status] = http('/files/' . $attachment['id'], $actors['denied'][0]); check($status === 403, 'Denied cannot download document: ' . $entity);
    }
    [$status] = http('/files/' . $attachments['product']['id'], $actors['assigned'][0]); check($status === 404, 'Product document enforces own record scope');
    [$status] = http('/files/' . $attachments['asset']['id'], $actors['assigned'][0]); check($status === 200, 'Custodian document enforces assigned record scope');
    $defs = []; foreach (['products', 'product_bom', 'assets'] as $type) { $defs[$type] = Importer::definition($type); }
    $importProduct = ['code' => 'CAT-IMP-P-' . $stamp, 'name' => 'Imported product ' . $stamp, 'category' => 'Curtain wall', 'system_id' => 'Catalog system ' . $stamp, 'default_finish_id' => 'CAT-F-' . $stamp];
    check(Importer::validate($defs['products'], [2 => $importProduct]) === [], 'Product import resolves names/codes and category labels');
    check(Importer::commit($defs['products'], [2 => $importProduct])['created'] === 1, 'Product import commits');
    $products[] = ProductRepository::resolve($importProduct['code']);
    $importBom = ['product_code' => $importProduct['code'], 'material_id' => $materialBase['code'], 'qty_per_unit' => '3.125', 'cut_angle' => '90–90'];
    check(Importer::validate($defs['product_bom'], [2 => $importBom]) === [] && Importer::commit($defs['product_bom'], [2 => $importBom])['created'] === 1, 'BOM import resolves active material code');
    $atomicBom = array_replace($importBom, ['product_code' => $productBase['code']]);
    ProductRepository::deleteBom($product, $bom, 'Remove BOM to test atomic import rollback');
    rejects(fn () => Importer::commit($defs['product_bom'], [2 => $atomicBom, 3 => array_replace($atomicBom, ['material_id' => 'Missing material'])]), 422, 'BOM import fully rolls back on missing material');
    check(!DB::value('SELECT id FROM product_bom WHERE product_id=? AND deleted_at IS NULL', [$product]), 'No partial BOM import');
    $bom = ProductRepository::saveBom($product, $bomBase);
    $importAsset = ['asset_code' => 'CAT-IMP-A-' . $stamp, 'name' => 'Imported asset ' . $stamp, 'category_id' => AssetRepository::referenceOptions('asset_categories')[$assetCat], 'location' => 'Imported workshop',
        'custodian_user_id' => 'cat-test-assigned-' . $stamp, 'vendor_id' => 'CAT-V-' . $stamp, 'purchase_date' => 45000, 'warranty_until' => 47000, 'status' => 'Under maintenance'];
    check(Importer::validate($defs['assets'], [2 => $importAsset]) === [] && Importer::commit($defs['assets'], [2 => $importAsset])['created'] === 1, 'Asset import resolves custodian and Excel dates');
    $importedAsset = AssetRepository::resolve($importAsset['asset_code']); $assets[] = $importedAsset;
    check(AssetRepository::find($importedAsset)['status'] === 'maintenance', 'Asset import normalizes status label');
    foreach (['products' => $importProduct, 'assets' => $importAsset] as $type => $row) {
        $codeKey = $type === 'products' ? 'code' : 'asset_code';
        $atomic = array_replace($row, [$codeKey => 'CAT-ATOMIC-' . $type . '-' . $stamp]);
        $badKey = $type === 'products' ? 'system_id' : 'category_id';
        rejects(fn () => Importer::commit($defs[$type], [2 => $atomic, 3 => array_replace($atomic, [$codeKey => 'CAT-BAD-' . $type . '-' . $stamp, $badKey => 'Missing reference'])]), 422, $type . ' atomic import rejects missing reference');
        $repo = $type === 'products' ? ProductRepository::class : AssetRepository::class; check(!$repo::resolve($atomic[$codeKey]), $type . ' import fully rolled back');
        check(Importer::validate($defs[$type], [2 => $atomic, 3 => $atomic]) !== [], $type . ' import rejects duplicate file codes');
    }
    foreach (['products', 'product_bom', 'assets'] as $type) {
        [$status, $body] = http('/import/' . $type . '/template', $adminSid); check($status === 200 && str_starts_with($body, 'PK'), $type . ' Excel template');
    }
    $csv = tempnam('/tmp', 'catalog-import-'); $uploads[] = $csv;
    file_put_contents($csv, "Product code,Product name,Category,System\nCAT-HTTP-$stamp,HTTP product $stamp,door,Catalog system $stamp\n");
    [$status, $body] = http('/import/products/preview', $adminSid, ['_token' => $token, 'file' => new CURLFile($csv, 'text/csv', 'products.csv')], true);
    preg_match('/name="token" value="([a-f0-9]+)"/', $body, $match); check($status === 200 && isset($match[1]) && str_contains($body, 'Ready'), 'HTTP product import preview');
    [$status] = http('/import/products/commit', $adminSid, ['_token' => $token, 'token' => $match[1]]);
    $httpProduct = ProductRepository::resolve('CAT-HTTP-' . $stamp); $products[] = $httpProduct; check($status === 302 && $httpProduct, 'HTTP product import commits');
    file_put_contents($csv, "Asset code,Asset name,Category,Location,Custodian,Purchase value\nCAT-HTTP-A-$stamp,HTTP asset $stamp," . AssetRepository::referenceOptions('asset_categories')[$assetCat] . ",Workshop,cat-test-assigned-$stamp,23456.78\n");
    [$status, $body] = http('/import/assets/preview', $actors['editor'][0], ['_token' => $actors['editor'][1], 'file' => new CURLFile($csv, 'text/csv', 'assets.csv')], true);
    check($status === 200 && str_contains($body, 'You do not have permission to enter this field.'), 'Asset import preview rejects unauthorized purchase value');
    [$status, $body] = http('/import/assets/preview', $adminSid, ['_token' => $token, 'file' => new CURLFile($csv, 'text/csv', 'assets.csv')], true);
    preg_match('/name="token" value="([a-f0-9]+)"/', $body, $match); check($status === 200 && isset($match[1]) && str_contains($body, 'Ready'), 'HTTP asset import preview');
    [$status] = http('/import/assets/commit', $adminSid, ['_token' => $token, 'token' => $match[1]]);
    $httpAsset = AssetRepository::resolve('CAT-HTTP-A-' . $stamp); $assets[] = $httpAsset; check($status === 302 && $httpAsset, 'HTTP asset import commits');
    foreach (['products', 'product_bom', 'assets', 'asset_maintenance'] as $list) {
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            [$status, $body] = http('/lists/' . $list . '/export?format=' . $format . '&q=' . $stamp, $adminSid);
            check($status === 200 && ($format === 'csv' || str_starts_with($body, $format === 'pdf' ? '%PDF' : 'PK')), $list . ' export ' . $format);
        }
    }
    // Every child/detail form has visible labels, including names ending in literal punctuation.
    foreach (['/products/' . $product, '/products/' . $product . '/edit', '/products/' . $product . '/bom/create', '/products/' . $product . '/bom/' . $bom . '/edit',
        '/asset-register/' . $asset, '/asset-register/' . $asset . '/edit', '/asset-register/' . $asset . '/maintenance/create', '/asset-register/' . $asset . '/maintenance/' . $reorderOld . '/edit'] as $path) {
        [$status, $body] = http($path, $adminSid); check($status === 200 && !str_contains($body, 'Warning:'), 'Rendered detail/form: ' . $path);
        labelledControls($body, $path);
    }
    $items = array_merge(...array_column(Menu::build(), 'items'));
    foreach (['products.index', 'assets.index'] as $routeName) { check(count(array_filter($items, fn ($i) => $i['route'] === $routeName)) === 1, 'One main sidebar entry: ' . $routeName); }
    check(!array_filter($items, fn ($i) => str_contains($i['route'], '.bom.') || str_contains($i['route'], '.maintenance.') || $i['route'] === 'imports.index'), 'No secondary sidebar duplicates');
    [$status] = http('/products/' . $product . '/bom/' . $bom . '/delete', $adminSid, ['_token' => $token, '_reason' => 'short']); check($status === 422, 'BOM removal needs justification');
    ProductRepository::delete($product, 'Delete temporary catalog product');
    check(!ProductRepository::find($product) && !DB::value('SELECT id FROM product_bom WHERE product_id=? AND deleted_at IS NULL', [$product]), 'Product deletion soft deletes BOM atomically');
    $products[] = ProductRepository::save($productBase); check(end($products) !== $product, 'Deleted product code reusable');
    AssetRepository::delete($asset, 'Delete temporary catalog asset');
    check(!AssetRepository::find($asset) && !DB::value('SELECT id FROM asset_maintenance WHERE asset_id=? AND deleted_at IS NULL', [$asset]), 'Asset deletion soft deletes maintenance atomically');
    $assets[] = AssetRepository::save($assetBase); check(end($assets) !== $asset, 'Deleted asset code reusable');
    foreach ($attachments as $attachment) { [$status] = http('/files/' . $attachment['id'], $adminSid); check($status === 404, 'Deleted parent document is inaccessible'); }
    $generatedBase = array_replace($assetBase, ['asset_code' => '', 'name' => 'Generated asset ' . $stamp]);
    $generated = AssetRepository::save($generatedBase); $assets[] = $generated;
    check(str_starts_with(AssetRepository::find($generated)['asset_code'], 'AST-'), 'Blank asset code generates configured sequence');
    echo "All product and asset checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach (DB::all('SELECT id FROM products WHERE code LIKE ? OR name LIKE ?', ['%' . $stamp . '%', '%' . $stamp . '%']) as $r) {
        DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?', ['product', $r['id']]); DB::run('DELETE FROM product_bom WHERE product_id=?', [$r['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['product', $r['id']]); DB::run('DELETE FROM products WHERE id=?', [$r['id']]);
    }
    foreach (DB::all('SELECT id FROM assets WHERE asset_code LIKE ? OR name LIKE ?', ['%' . $stamp . '%', '%' . $stamp . '%']) as $r) {
        DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?', ['asset', $r['id']]); DB::run('DELETE FROM asset_maintenance WHERE asset_id=?', [$r['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['asset', $r['id']]); DB::run('DELETE FROM notifications WHERE entity_type=? AND entity_id=?', ['asset', $r['id']]); DB::run('DELETE FROM alarms WHERE entity_type=? AND entity_id=?', ['asset', $r['id']]); DB::run('DELETE FROM assets WHERE id=?', [$r['id']]);
    }
    foreach ($materials as $id) { DB::run('DELETE FROM material_vendors WHERE material_id=?', [$id]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['material', $id]); DB::run('DELETE FROM materials WHERE id=?', [$id]); }
    foreach (array_reverse($lookups) as [$table, $id]) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['lookup_' . $table, $id]); DB::run("DELETE FROM `$table` WHERE id=?", [$id]); }
    foreach ($vendors as $id) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['vendor', $id]); DB::run('DELETE FROM vendors WHERE id=?', [$id]); }
    foreach ($users as $id) { DB::run('DELETE FROM user_permissions WHERE user_id=?', [$id]); DB::run('DELETE FROM users WHERE id=?', [$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id=?', [$id]); DB::run('DELETE FROM roles WHERE id=?', [$id]); }
    foreach ($sessions as $sid) { session_id($sid); App::startSession(); session_destroy(); }
    foreach ($paths as [$disk, $path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $path) { if (is_file($path)) { unlink($path); } }
    ob_end_flush();
}
