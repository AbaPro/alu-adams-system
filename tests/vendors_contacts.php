<?php
declare(strict_types=1);

// Local Docker only: docker compose exec -T --user www-data app php tests/vendors_contacts.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();

use App\Core\{App, DB, HttpException, Importer, Modules, Router, Storage};
use App\Modules\Contacts\{ContactImport, ContactRepository};
use App\Modules\Vendors\{VendorImport, VendorRepository};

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
    session_id('vendor-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $id, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $pair = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $pair;
}

Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = $vendors = $contacts = $paths = $uploads = [];
$base = ['code' => 'TEST-' . $stamp, 'name' => 'Supplier ' . $stamp, 'category' => 'glass',
    'commercial_register_no' => '001234', 'tax_card_no' => '005678', 'payment_terms_days' => 30];
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.is_active = 1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin);
    $sessions[] = $adminSid;
    $_SESSION = ['user_id' => $admin];
    foreach (['viewer' => ['vendors.view', 'contacts.view'], 'editor' => ['vendors.view', 'vendors.create', 'vendors.edit', 'vendors.import', 'contacts.view', 'contacts.create', 'contacts.edit', 'contacts.import'],
        'creator' => ['vendors.view', 'contacts.view', 'contacts.create'], 'contacts_only' => ['contacts.view'], 'denied' => []] as $kind => $permissions) {
        $role = DB::insert('roles', ['name' => 'Vendor test ' . $kind, 'slug' => 'vendor-test-' . $kind . '-' . $stamp]);
        $roles[] = $role;
        foreach ($permissions as $permission) {
            DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key` = ?', [$role, 'all', $permission]);
        }
        $user = DB::insert('users', ['name' => 'Vendor test', 'username' => 'vendor-test-' . $kind . '-' . $stamp,
            'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $role, 'is_active' => 1, 'ip_exempt' => 1]);
        $users[] = $user;
        [$sid, $csrf] = sessionFor($user);
        $sessions[] = $sid;
        $actors[$kind] = [$sid, $csrf];
    }
    [$status] = http('/vendors', $adminSid, $base + ['_token' => $token]);
    $vendor = (int) DB::value('SELECT id FROM vendors WHERE code = ?', [$base['code']]);
    if ($vendor) { $vendors[] = $vendor; }
    check($status === 302 && $vendor > 0, 'HTTP vendor created');
    check(VendorRepository::find($vendor)['category'] === 'Glass', 'Category normalized');
    check(VendorRepository::find($vendor)['tax_card_no'] === '005678', 'Registration leading zeros preserved');
    [$status] = http('/vendors', $adminSid, $base + ['_token' => $token]);
    check($status === 422, 'Duplicate vendor code rejected');
    [$status] = http('/vendors', $adminSid, array_replace($base, ['_token' => $token, 'code' => '', 'name' => 'Generated ' . $stamp]));
    $generated = (int) DB::value('SELECT id FROM vendors WHERE name = ?', ['Generated ' . $stamp]);
    if ($generated) { $vendors[] = $generated; }
    check($status === 302 && VendorRepository::find($generated)['code'] !== '', 'Omitted vendor code generated');
    [$status] = http('/vendors', $adminSid, array_replace($base, ['_token' => $token, 'code' => 'UNREG-' . $stamp, 'commercial_register_no' => '', 'tax_card_no' => '']));
    $unregistered = (int) DB::value('SELECT id FROM vendors WHERE code = ? AND deleted_at IS NULL', ['UNREG-' . $stamp]);
    if ($unregistered) { $vendors[] = $unregistered; }
    check($status === 302 && $unregistered > 0, 'Supplier without registration numbers can be created');
    [$status] = http('/vendors/' . $unregistered . '/approval', $adminSid, ['_token' => $token, 'approved' => 1, 'reason' => 'Approve supplier lacking registration']);
    check($status === 422 && !VendorRepository::find($unregistered)['is_approved_supplier'], 'Approval requires registration numbers');
    [$status] = http('/vendors', $adminSid, array_replace($base, ['_token' => $token, 'code' => 'BAD-' . $stamp, 'website' => 'javascript:alert(1)']));
    check($status === 422, 'Unsafe website URL rejected');
    [$status] = http('/vendors', $adminSid, array_replace($base, ['_token' => $token, 'code' => 'BAD-' . $stamp, 'credit_limit' => '1.001']));
    check($status === 422, 'Excess money precision rejected');
    foreach (['First', 'Second'] as $name) {
        $input = ['_token' => $token, 'owner_type' => 'vendor', 'vendor_owner_id' => $vendor, 'name' => $name . ' ' . $stamp, 'mobile' => '01001234567', 'is_primary' => 1];
        [$status] = http('/contacts', $adminSid, $input);
        $id = (int) DB::value('SELECT id FROM contacts WHERE name = ?', [$input['name']]);
        if ($id) { $contacts[] = $id; }
        check($status === 302 && $id > 0, 'HTTP ' . $name . ' contact created');
    }
    [$first, $second] = $contacts;
    check(!ContactRepository::find($first)['is_primary'] && ContactRepository::find($second)['is_primary'], 'Primary contact replaced atomically');
    check((int) DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type = 'contact' AND entity_id = ? AND action = 'update'", [$first]) === 1, 'Previous primary change audited');
    [$status] = http('/contacts', $actors['creator'][0], ['_token' => $actors['creator'][1], 'owner_type' => 'vendor', 'owner_id' => $vendor, 'name' => 'Forbidden replacement', 'mobile' => '01001234567', 'is_primary' => 1]);
    check($status === 403 && ContactRepository::find($second)['is_primary'], 'Create-only user cannot replace existing primary');
    [$status] = http('/contacts/' . $second, $adminSid, ['_token' => $token, 'owner_type' => 'other', 'organization' => 'Standalone organization', 'name' => 'Second ' . $stamp, 'mobile' => '01001234567', 'is_primary' => 1]);
    check($status === 302 && ContactRepository::find($second)['owner_id'] === null && ContactRepository::find($second)['organization'] === 'Standalone organization', 'Contact reassigned to standalone organization');
    [$status] = http('/contacts/' . $second, $adminSid, ['_token' => $token, 'owner_type' => 'vendor', 'vendor_owner_id' => $vendor, 'name' => 'Second ' . $stamp, 'mobile' => '01001234567', 'is_primary' => 1]);
    check($status === 302 && ContactRepository::find($second)['owner_id'] === $vendor, 'Contact reassigned to vendor');
    [$status] = http('/contacts/' . $first, $actors['contacts_only'][0]);
    check($status === 200, 'Shared contact permission works independently of vendor details');
    [$status] = http('/vendors/' . $vendor, $actors['contacts_only'][0]);
    check($status === 403, 'Contact-only role cannot read vendor registration details');
    [$status, $body] = http('/search/suggest?q=' . $stamp, $actors['contacts_only'][0]);
    $types = array_column(json_decode($body, true)['results'] ?? [], 'type');
    check($status === 200 && !in_array('Vendors', $types, true) && in_array('Contacts', $types, true), 'Global search respects separate vendor/contact permissions');
    [$status] = http('/vendors/' . $vendor . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary test vendor']);
    check($status === 409, 'Vendor with contacts cannot be deleted');
    [$status] = http('/contacts', $adminSid, ['_token' => $token, 'owner_type' => 'vendor', 'owner_id' => 2147483647, 'name' => 'Invalid', 'mobile' => '01001234567']);
    check($status === 422, 'Invalid contact owner rejected');
    [$status] = http('/contacts', $adminSid, ['_token' => $token, 'owner_type' => 'unknown', 'owner_id' => $vendor, 'name' => 'Invalid', 'mobile' => '01001234567']);
    check($status === 422, 'Uninstalled owner type rejected');
    [$status] = http('/vendors/' . $vendor, $adminSid, array_replace($base, ['_token' => $token, 'name' => 'Renamed supplier ' . $stamp]));
    check($status === 302, 'HTTP vendor updated');
    check(str_contains((string) DB::value("SELECT subtitle FROM search_index WHERE entity_type = 'contact' AND entity_id = ?", [$first]), 'Renamed supplier'), 'Vendor rename refreshes contact search');
    [$status] = http('/vendors/' . $vendor . '/approval', $actors['editor'][0], ['_token' => $actors['editor'][1], 'approved' => 1, 'reason' => 'Approve temporary test vendor']);
    check($status === 403, 'Editor cannot approve suppliers');
    [$status] = http('/vendors/' . $vendor, $actors['editor'][0], $base + ['_token' => $actors['editor'][1], 'is_approved_supplier' => 1]);
    check($status === 302 && !VendorRepository::find($vendor)['is_approved_supplier'], 'Forged approval flag ignored on ordinary edit');
    [$status] = http('/vendors/' . $vendor . '/approval', $adminSid, ['_token' => $token, 'approved' => 1, 'reason' => 'Approve temporary test vendor']);
    check($status === 302 && VendorRepository::find($vendor)['is_approved_supplier'], 'Supplier approved with reason');
    [$status] = http('/vendors/' . $vendor, $adminSid, array_replace($base, ['_token' => $token, 'name' => 'Renamed supplier ' . $stamp, 'tax_card_no' => '']));
    check($status === 422 && VendorRepository::find($vendor)['tax_card_no'] === '005678', 'Approved supplier keeps registration numbers');
    [$status] = http('/vendors/' . $vendor . '/approval', $adminSid, ['_token' => $token, 'approved' => 0, 'reason' => 'Revoke temporary supplier approval']);
    check($status === 302 && !VendorRepository::find($vendor)['is_approved_supplier'], 'Supplier approval revoked');
    [$status] = http('/vendors/' . $vendor . '/approval', $adminSid, ['_token' => $token, 'approved' => 1, 'reason' => 'short']);
    check($status === 422, 'Supplier approval requires justification');
    foreach (['vendors' => $vendor, 'contacts' => $first] as $key => $id) {
        foreach (['', '/' . $id, '/' . $id . '/edit'] as $suffix) {
            [$status] = http('/' . $key . $suffix, $adminSid);
            check($status === 200, "$key list/detail/form loads");
        }
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            [$status, $body] = http('/lists/' . $key . '/export?format=' . $format, $adminSid);
            check($status === 200 && $body !== '' && ($format !== 'pdf' || str_starts_with($body, '%PDF')) && ($format !== 'xlsx' || str_starts_with($body, 'PK')), "$key $format export");
        }
        [$status, $body] = http('/import/' . $key . '/template', $adminSid);
        check($status === 200 && str_starts_with($body, 'PK'), "$key import template");
        foreach (['viewer', 'denied'] as $actor) {
            [$sid, $csrf] = $actors[$actor];
            [$status] = http('/' . $key . '/' . $id, $sid);
            check($status === ($actor === 'viewer' ? 200 : 403), "$actor $key detail access");
            [$status] = http('/lists/' . $key . '/data', $sid);
            check($status === ($actor === 'viewer' ? 200 : 403), "$actor $key data access");
            foreach (['/lists/' . $key . '/export?format=csv', '/import/' . $key, '/' . $key . '/create', '/' . $key . '/' . $id . '/edit'] as $path) {
                [$status] = http($path, $sid); check($status === 403, "$actor protected $path");
            }
            [$status] = http('/' . $key . '/' . $id . '/delete', $sid, ['_token' => $csrf, 'reason' => 'Remove test record']);
            check($status === 403, "$actor cannot delete $key");
            [$status] = http('/' . $key, $sid, ['_token' => $csrf, 'name' => 'Forbidden']);
            check($status === 403, "$actor cannot create $key");
            [$status] = http('/' . $key . '/' . $id, $sid, ['_token' => $csrf, 'name' => 'Forbidden']);
            check($status === 403, "$actor cannot update $key");
        }
    }
    [$status, $body] = http('/lists/vendors/data?f[approved]=0&q=' . rawurlencode($base['code']), $adminSid);
    check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'Vendor filters and search');
    [$status, $body] = http('/lists/contacts/data?f[owner_type]=vendor&f[owner_id]=' . $vendor . '&f[is_primary]=1', $adminSid);
    check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'Contact owner/primary filters');
    [$status] = http('/vendors', $adminSid, $base);
    check($status === 403, 'CSRF enforced for writes');
    $pdf = tempnam('/tmp', 'vendor-scan-');
    $uploads[] = $pdf;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => BASE_PATH . '/storage/tmp']);
    $mpdf->WriteHTML('<p>Temporary vendor registration scan</p>');
    file_put_contents($pdf, $mpdf->Output('', 'S'));
    [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => 'vendor', 'entity_id' => $vendor,
        'category' => 'commercial_register', 'files[0]' => new CURLFile($pdf, 'application/pdf', 'cr.pdf')], true);
    $attachment = DB::one("SELECT * FROM attachments WHERE entity_type = 'vendor' AND entity_id = ? ORDER BY id DESC LIMIT 1", [$vendor]);
    if ($attachment) { $paths[] = [$attachment['disk'], $attachment['path']]; }
    check($status === 302 && $attachment && $attachment['category'] === 'commercial_register', 'Vendor CR scan uploaded');
    [$status, $body] = http('/files/' . $attachment['id'], $actors['viewer'][0]);
    check($status === 200 && str_starts_with($body, '%PDF'), 'View-only user downloads scan');
    [$status] = http('/files/upload', $actors['viewer'][0], ['_token' => $actors['viewer'][1], 'entity_type' => 'vendor', 'entity_id' => $vendor]);
    check($status === 403, 'View-only user cannot upload scans');
    [$status] = http('/files/' . $attachment['id'] . '/delete', $actors['viewer'][0], ['_token' => $actors['viewer'][1], 'reason' => 'Remove temporary scan']);
    check($status === 403, 'View-only user cannot remove scans');
    [$status] = http('/files/' . $attachment['id'], $actors['denied'][0]);
    check($status === 403, 'Denied user cannot download scans');
    [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => 'vendor', 'entity_id' => 2147483647]);
    check($status === 404, 'Files reject nonexistent vendors');

    // Import preview permissions are checked through the HTTP session, independently of CLI caches.
    $csv = tempnam('/tmp', 'vendor-import-');
    $uploads[] = $csv;
    file_put_contents($csv, "Vendor code,Vendor name,Category,Commercial register no.,Tax card no.,Approved supplier?\nIMP-$stamp,Import supplier,Glass,00123,00456,Yes\n");
    [$status, $body] = http('/import/vendors/preview', $actors['editor'][0], ['_token' => $actors['editor'][1], 'file' => new CURLFile($csv, 'text/csv', 'vendors.csv')], true);
    check($status === 200 && str_contains($body, 'You do not have supplier approval permission.'), 'Import cannot bypass supplier approval permission');
    // The preview file is tied to a session; clean it before destroying the test session.
    foreach ($sessions as $sid) {
        session_id($sid); App::startSession();
        foreach ($_SESSION['imports'] ?? [] as $job) { if (is_file($job['path'])) { unlink($job['path']); } }
        session_write_close();
    }
    $_SESSION = ['user_id' => $admin];
    $vendorDef = Modules::collect('imports')['vendors'] + ['key' => 'vendors'];
    $contactDef = Modules::collect('imports')['contacts'] + ['key' => 'contacts'];
    DB::pdo()->beginTransaction();
    $row = array_replace($base, ['code' => 'IMPORTED-' . $stamp, 'is_approved_supplier' => 'Yes']);
    check(Importer::validate($vendorDef, [2 => $row]) === [], 'Valid vendor import preview');
    check(count(Importer::validate($vendorDef, [2 => $row, 3 => $row])) === 1, 'Repeated vendor import code rejected');
    check(Importer::commit($vendorDef, [2 => $row])['created'] === 1, 'Vendor import commits');
    $imported = (int) DB::value('SELECT id FROM vendors WHERE code = ?', [$row['code']]);
    check(VendorRepository::find($imported)['is_approved_supplier'] === 1, 'Authorized import supplier approval recorded');
    $contactRow = ['owner' => $row['code'], 'name' => 'Imported person', 'mobile' => '01001234567', 'is_primary' => 'Yes'];
    check(Importer::validate($contactDef, [2 => $contactRow]) === [], 'Contact import resolves owner code');
    check(Importer::commit($contactDef, [2 => $contactRow])['created'] === 1, 'Contact import commits');
    $ambiguous = VendorRepository::save(array_replace($base, ['code' => 'AMBIG-' . $stamp]));
    $ctx = [];
    check(isset(ContactImport::validate(array_replace($contactRow, ['owner' => $base['name']]), $ctx)['owner']), 'Ambiguous vendor name rejected in contact import');
    check(count(Importer::validate($contactDef, [2 => $contactRow, 3 => array_replace($contactRow, ['name' => 'Another person'])])) === 1, 'Multiple imported primaries rejected');
    $system = \App\Modules\Lookups\LookupRepository::save('systems', ['name' => 'Test system ' . $stamp, 'vendor_id' => $ambiguous]);
    rejects(fn () => VendorRepository::delete($ambiguous, 'Remove temporary supplier'), 409, 'System reference blocks vendor deletion');
    DB::pdo()->rollBack();
    $firstImport = array_replace($base, ['code' => 'ATOMIC-' . $stamp]);
    rejects(fn () => Importer::commit($vendorDef, [$firstImport, $base]), 422, 'Failed vendor import rolls back all rows');
    check(!DB::value('SELECT id FROM vendors WHERE code = ?', [$firstImport['code']]), 'No partial vendor import remains');
    rejects(fn () => Importer::commit($contactDef, [
        ['owner' => $base['code'], 'name' => 'Atomic ' . $stamp, 'mobile' => '01001234567'],
        ['owner' => 'Missing vendor ' . $stamp, 'name' => 'Invalid', 'mobile' => '01001234567'],
    ]), 422, 'Failed contact import rolls back all rows');
    check(!DB::value('SELECT id FROM contacts WHERE name = ?', ['Atomic ' . $stamp]), 'No partial contact import remains');
    foreach ($contacts as $id) {
        [$status] = http('/contacts/' . $id . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary test contact']);
        check($status === 302 && ContactRepository::find($id) === null, 'Contact soft deleted');
    }
    [$status] = http('/vendors/' . $vendor . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary test vendor']);
    check($status === 302 && VendorRepository::find($vendor) === null, 'Unused vendor soft deleted');
    [$status] = http('/files/' . $attachment['id'], $adminSid);
    check($status === 404, 'Deleted vendor scan unavailable');
    $reused = VendorRepository::save($base);
    $vendors[] = $reused;
    check($reused !== $vendor, 'Deleted vendor code reused');
    echo "All vendor/contact checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($contacts as $id) { DB::run("DELETE FROM search_index WHERE entity_type = 'contact' AND entity_id = ?", [$id]); DB::run('DELETE FROM contacts WHERE id = ?', [$id]); }
    foreach ($vendors as $id) {
        DB::run("DELETE FROM search_index WHERE entity_type = 'vendor' AND entity_id = ?", [$id]);
        DB::run("DELETE FROM attachments WHERE entity_type = 'vendor' AND entity_id = ?", [$id]);
        DB::run('DELETE FROM vendors WHERE id = ?', [$id]);
    }
    foreach ($paths as [$disk, $path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $file) { if (is_file($file)) { unlink($file); } }
    foreach ($users as $id) { DB::run('DELETE FROM users WHERE id = ?', [$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id = ?', [$id]); DB::run('DELETE FROM roles WHERE id = ?', [$id]); }
    foreach ($sessions as $sid) {
        session_id($sid); App::startSession();
        foreach ($_SESSION['imports'] ?? [] as $job) { if (is_file($job['path'])) { unlink($job['path']); } }
        session_destroy();
    }
    ob_end_flush();
}
