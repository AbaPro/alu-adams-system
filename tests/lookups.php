<?php
declare(strict_types=1);

// Run locally: docker compose exec -T --user www-data app php tests/lookups.php.
// Business fixtures are rolled back. Temporary permission users/roles/sessions are removed in finally.
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start(); // Sessions are created between assertions; defer output until their headers are complete.

use App\Core\{App, DB, HttpException, Importer, Modules, Router};
use App\Modules\Lookups\{LookupDefinition, LookupRepository};

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "ok   $message\n";
}

function rejects(callable $fn, int $status, string $message): void
{
    try { $fn(); } catch (HttpException $e) {
        check($e->status === $status, $message);
        return;
    }
    throw new RuntimeException("Expected rejection: $message");
}

function http(string $path, string $session, ?array $post = null): array
{
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => 'aluadams_sid=' . $session,
        CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest']]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = curl_exec($curl);
    if ($body === false) { throw new RuntimeException(curl_error($curl)); }
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    return [$status, $body];
}

function sessionFor(int $userId): array
{
    session_id('lookup-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $userId, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $result = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $result;
}

Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = [];
try {
    // Test route, list, export and import permissions through the real HTTP middleware.
    foreach (['viewer', 'denied'] as $access) {
        $roleId = DB::insert('roles', ['name' => 'Lookup test ' . $access, 'slug' => 'lookup-test-' . $access . '-' . $stamp]);
        $roles[] = $roleId;
        if ($access === 'viewer') {
            DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key` = ?', [$roleId, 'all', 'lookups.view']);
        }
        $userId = DB::insert('users', ['name' => 'Lookup test', 'username' => 'lookup-test-' . $access . '-' . $stamp,
            'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $roleId,
            'is_active' => 1, 'must_change_password' => 0, 'ip_exempt' => 1]);
        $users[] = $userId;
        [$sid, $token] = sessionFor($userId);
        $sessions[] = $sid;
        foreach (LookupDefinition::all() as $type => $def) {
            [$status, $body] = http('/settings/lookups/' . $type, $sid);
            check($status === ($access === 'viewer' ? 200 : 403), "$access: $type list permission (HTTP $status: " . ($status >= 400 ? substr($body, 0, 200) : '') . ')');
            [$status, $body] = http('/lists/lookups_' . $type . '/data?draw=1&start=0&length=5', $sid);
            check($status === ($access === 'viewer' ? 200 : 403), "$access: $type data permission");
            if ($access === 'viewer') { check(isset(json_decode($body, true)['data']), "$type valid list JSON"); }
            [$status] = http('/lists/lookups_' . $type . '/export?format=csv', $sid);
            check($status === 403, "$access: $type export denied");
            [$status] = http('/import/lookups_' . $type, $sid);
            check($status === 403, "$access: $type import denied");
            [$status] = http('/settings/lookups/' . $type, $sid, ['_token' => $token, 'name' => 'Forbidden']);
            check($status === 403, "$access: $type writes denied");
        }
    }
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.is_active = 1 AND u.deleted_at IS NULL LIMIT 1');
    check($admin > 0, 'Local super admin exists');
    [$sid, $token] = sessionFor($admin);
    $sessions[] = $sid;
    foreach (LookupDefinition::all() as $type => $def) {
        $existing = (int) DB::value("SELECT id FROM `$type` WHERE deleted_at IS NULL ORDER BY id LIMIT 1");
        if ($existing) {
            foreach (['', '/edit'] as $suffix) {
                [$status, $body] = http('/settings/lookups/' . $type . '/' . $existing . $suffix, $sid);
                check($status === 200 && !str_contains($body, 'Fatal error'), "$type detail/form loads");
            }
            [$status] = http('/settings/lookups/' . $type . '/' . $existing . '/delete', $sid, ['_token' => $token, 'reason' => 'short']);
            check($status === 422, "$type deletion needs a reason");
        }
        [$status] = http('/settings/lookups/' . $type . '/2147483647', $sid);
        check($status === 404, "$type missing record rejected");
        foreach (['csv', 'xlsx', 'pdf'] as $format) {
            [$status, $body] = http('/lists/lookups_' . $type . '/export?format=' . $format, $sid);
            check($status === 200 && $body !== '' && ($format !== 'pdf' || str_starts_with($body, '%PDF'))
                && ($format !== 'xlsx' || str_starts_with($body, 'PK')), "$type $format export");
        }
        [$status, $body] = http('/import/lookups_' . $type . '/template', $sid);
        check($status === 200 && str_starts_with($body, 'PK'), "$type XLSX template");
    }
    [$status] = http('/settings/lookups/unknown', $sid);
    check($status === 404, 'Unknown lookup rejected');
    [$status] = http('/settings/lookups/units', $sid, ['name' => 'Missing CSRF']);
    check($status === 403, 'Missing CSRF rejected');
    [$status, $body] = http('/settings/lookups/units', $sid, ['_token' => $token, 'code' => 'TEST', 'name' => 'Invalid', 'decimals' => 4]);
    check($status === 422 && isset(json_decode($body, true)['errors']['decimals']), 'HTTP invalid decimals rejected');

    // Repository assertions exercise relationships, search, audit and atomic import behavior.
    $_SESSION = ['user_id' => $admin];
    DB::pdo()->beginTransaction();
    $records = [];
    foreach (LookupDefinition::all() as $type => $def) {
        $input = ['name' => 'Lookup test ' . $stamp];
        if (isset($def['fields']['code'])) { $input['code'] = 'TEST-' . $stamp; }
        if ($type === 'units') { $input['decimals'] = 3; }
        if ($type === 'finishes') { $input['type'] = 'powder'; }
        if ($type === 'warehouses') { $input += ['location' => 'Factory', 'manager_user_id' => $admin, 'is_factory_store' => 1]; }
        if ($type === 'departments') { $input['manager_user_id'] = $admin; }
        $id = LookupRepository::save($type, $input);
        $records[$type] = [$id, $input];
        check(LookupRepository::find($type, $id)['name'] === $input['name'], "$type created");
        rejects(fn () => LookupRepository::save($type, $input), 422, "$type duplicate blocked");
        $input['name'] .= ' edited';
        LookupRepository::save($type, $input, $id, 'Corrected lookup details');
        $entity = LookupDefinition::entity($type);
        check(DB::value('SELECT title FROM search_index WHERE entity_type = ? AND entity_id = ?', [$entity, $id]) === $input['name'], "$type search updated");
        check((int) DB::value('SELECT COUNT(*) FROM audit_log WHERE entity_type = ? AND entity_id = ?', [$entity, $id]) === 2, "$type create/update audit");
    }
    [$parent, $input] = $records['material_categories'];
    $child = LookupRepository::save('material_categories', ['name' => 'Child ' . $stamp, 'parent_id' => $parent]);
    rejects(fn () => LookupRepository::save('material_categories', $input + ['parent_id' => $child], $parent), 422, 'Category ancestor cycle blocked');
    rejects(fn () => LookupRepository::delete('material_categories', $parent, 'Remove obsolete category'), 409, 'Parent with child cannot be deleted');
    [$department] = $records['departments'];
    DB::update('users', ['department_id' => $department], 'id = ?', [$users[0]]);
    rejects(fn () => LookupRepository::delete('departments', $department, 'Remove obsolete department'), 409, 'Assigned department cannot be deleted');
    DB::update('users', ['department_id' => null], 'id = ?', [$users[0]]);
    LookupRepository::delete('material_categories', $child, 'Remove temporary test child');
    foreach ($records as $type => [$id, $input]) {
        LookupRepository::delete($type, $id, 'Remove temporary test lookup');
        check(LookupRepository::find($type, $id) === null, "$type soft deleted");
        check(!DB::value('SELECT 1 FROM search_index WHERE entity_type = ? AND entity_id = ?', [LookupDefinition::entity($type), $id]), "$type search removed");
        check(DB::value('SELECT reason FROM audit_log WHERE entity_type = ? AND entity_id = ? AND action = ?', [LookupDefinition::entity($type), $id, 'delete']) === 'Remove temporary test lookup', "$type delete reason audited");
        LookupRepository::save($type, $input);
        echo "ok   $type deleted identity reused\n";
    }
    rejects(fn () => LookupRepository::save('warehouses', ['name' => 'Invalid manager', 'manager_user_id' => 2147483647]), 422, 'Invalid manager rejected');
    $deletedParent = LookupRepository::save('material_categories', ['name' => 'Deleted parent ' . $stamp]);
    LookupRepository::delete('material_categories', $deletedParent, 'Remove temporary parent');
    rejects(fn () => LookupRepository::save('material_categories', ['name' => 'Invalid child', 'parent_id' => $deletedParent]), 422, 'Deleted parent rejected');
    $def = Modules::collect('imports')['lookups_units'] + ['key' => 'lookups_units'];
    $rows = [2 => ['code' => 'IMPORT-' . $stamp, 'name' => 'Imported unit', 'decimals' => 0]];
    check(Importer::validate($def, $rows) === [], 'Valid import preview');
    check(count(Importer::validate($def, $rows + [3 => $rows[2]])) === 1, 'Repeated import code blocked');
    check(Importer::commit($def, $rows)['created'] === 1, 'Valid import commits');
    $vendorId = DB::insert('vendors', ['code' => 'LK-V-' . $stamp, 'name' => 'Lookup reference vendor ' . $stamp, 'category' => 'Other']);
    $systems = Modules::collect('imports')['lookups_systems'] + ['key' => 'lookups_systems'];
    $byCode = [2 => ['name' => 'Coded system ' . $stamp, 'vendor_id' => 'LK-V-' . $stamp]];
    check(Importer::validate($systems, $byCode) === [] && Importer::commit($systems, $byCode)['created'] === 1
        && (int) DB::value('SELECT vendor_id FROM systems WHERE name = ?', ['Coded system ' . $stamp]) === $vendorId, 'Import resolves vendor by code');
    check(isset(Importer::validate($systems, [2 => ['name' => 'Unknown vendor ' . $stamp, 'vendor_id' => 'NO-SUCH-' . $stamp]])[2]['vendor_id']), 'Unknown reference reported');
    $before = (int) DB::value('SELECT COUNT(*) FROM units');
    DB::pdo()->exec('SAVEPOINT test_import');
    rejects(fn () => Importer::commit($def, [
        ['code' => 'ROLLBACK-' . $stamp, 'name' => 'Rollback unit', 'decimals' => 0],
        ['code' => 'BAR', 'name' => 'Existing unit', 'decimals' => 0],
    ]), 422, 'Import revalidates existing codes at commit');
    // The outer test transaction owns rollback; ordinary Importer::commit owns its transaction.
    DB::pdo()->exec('ROLLBACK TO SAVEPOINT test_import');
    check((int) DB::value('SELECT COUNT(*) FROM units') === $before, 'Failed import fixtures rolled back');
    DB::pdo()->rollBack();
    // Verify real all-or-nothing commit without an outer transaction.
    rejects(fn () => Importer::commit($def, [
        ['code' => 'ATOMIC-' . $stamp, 'name' => 'Atomic unit', 'decimals' => 0],
        ['code' => 'BAR', 'name' => 'Duplicate', 'decimals' => 0],
    ]), 422, 'Invalid import rolls back whole transaction');
    check(!DB::value('SELECT id FROM units WHERE code = ?', ['ATOMIC-' . $stamp]), 'No partial import rows remain');
    echo "All lookup checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach ($users as $id) { DB::run('DELETE FROM users WHERE id = ?', [$id]); }
    foreach ($roles as $id) {
        DB::run('DELETE FROM role_permissions WHERE role_id = ?', [$id]);
        DB::run('DELETE FROM roles WHERE id = ?', [$id]);
    }
    foreach ($sessions as $sid) {
        session_id($sid);
        App::startSession();
        session_destroy();
    }
    ob_end_flush();
}
