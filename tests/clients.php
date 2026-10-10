<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/clients.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Importer, Menu, Modules, Router, Storage};
use App\Modules\Clients\{ClientImport, ClientRepository};
use App\Modules\Contacts\{ContactImport, ContactRepository};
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
    session_id('client-test-' . bin2hex(random_bytes(12)));
    App::startSession();
    $_SESSION = ['user_id' => $id, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
    $pair = [session_id(), $_SESSION['_csrf']];
    session_write_close();
    return $pair;
}

Router::load();
$stamp = bin2hex(random_bytes(6));
$users = $roles = $sessions = $paths = $uploads = [];
$base = ['code' => 'CLIENT-' . $stamp, 'name' => 'Root ' . $stamp, 'type' => 'developer', 'tax_card_no' => '00123'];
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_super = 1 AND u.is_active = 1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin); $sessions[] = $adminSid;
    $_SESSION = ['user_id' => $admin];
    foreach (['viewer' => ['clients.view' => 'all', 'contacts.view' => 'all'],
        'own' => ['clients.view' => 'own', 'clients.create' => 'own', 'clients.edit' => 'own', 'clients.export' => 'own', 'contacts.view' => 'all', 'contacts.create' => 'all'],
        'limited_editor' => ['clients.view' => 'all', 'clients.edit' => 'own', 'clients.export' => 'own'], 'denied' => []] as $kind => $grants) {
        $role = DB::insert('roles', ['name' => 'Client test ' . $kind, 'slug' => 'client-test-' . $kind . '-' . $stamp]); $roles[] = $role;
        foreach ($grants as $key => $scope) { DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key` = ?', [$role, $scope, $key]); }
        $user = DB::insert('users', ['name' => 'Client test', 'username' => 'client-test-' . $kind . '-' . $stamp,
            'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $role, 'is_active' => 1, 'ip_exempt' => 1]); $users[] = $user;
        [$sid, $csrf] = sessionFor($user); $sessions[] = $sid; $actors[$kind] = [$sid, $csrf, $user];
    }
    $_SESSION = ['user_id' => $admin];
    $create = function (array $input, ?string $sid = null, ?string $csrf = null) use ($base, $adminSid, $token) {
        $input = array_replace($base, $input);
        [$status] = http('/clients', $sid ?? $adminSid, $input + ['_token' => $csrf ?? $token]);
        $id = (int) DB::value('SELECT id FROM clients WHERE code = ? AND deleted_at IS NULL', [$input['code']]);
        check($status === 302 && $id > 0, 'HTTP creates ' . $input['name']); return $id;
    };
    $root = $create([]);
    $child = $create(['code' => 'CHILD-' . $stamp, 'name' => 'Child ' . $stamp, 'parent_client_id' => $root]);
    $grand = $create(['code' => 'GRAND-' . $stamp, 'name' => 'Grand ' . $stamp, 'parent_client_id' => $child]);
    $own = $create(['code' => 'OWN-' . $stamp, 'name' => 'Own ' . $stamp], $actors['own'][0], $actors['own'][1]);
    // Restricted intermediate must not hide a descendant the user owns.
    $ownedDesc = $create(['code' => 'DESC-' . $stamp, 'name' => 'Owned descendant ' . $stamp, 'parent_client_id' => $child]);
    DB::update('clients', ['created_by' => $actors['own'][2]], 'id = ?', [$root]);
    DB::update('clients', ['created_by' => $actors['own'][2]], 'id = ?', [$ownedDesc]);
    check(ClientRepository::find($root)['tax_card_no'] === '00123', 'Leading zeros preserved');
    [$status] = http('/clients', $adminSid, $base + ['_token' => $token]); check($status === 422, 'Duplicate active code rejected');
    [$status] = http('/clients', $adminSid, array_replace($base, ['code' => '', 'name' => 'Generated ' . $stamp, '_token' => $token]));
    check($status === 302 && DB::value('SELECT code FROM clients WHERE name = ?', ['Generated ' . $stamp]), 'Empty code generated');
    foreach ([$root, $grand] as $parent) {
        [$status] = http('/clients/' . $root, $adminSid, $base + ['parent_client_id' => $parent, '_token' => $token]);
        check($status === 422, 'Self/descendant parent rejected');
    }
    [$status] = http('/clients', $adminSid, array_replace($base, ['code' => 'INVALID-' . $stamp, 'parent_client_id' => 2147483647, '_token' => $token]));
    check($status === 422, 'Missing parent rejected');
    [$status] = http('/clients/' . $root . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary client root']); check($status === 409, 'Children block deletion');
    [$status] = http('/clients', $adminSid, $base); check($status === 403, 'CSRF enforced');
    foreach (['/clients', '/clients/' . $root, '/clients/' . $root . '/total', '/clients/' . $root . '/edit', '/clients/create', '/import/clients'] as $path) {
        [$status, $body] = http($path, $adminSid); check($status === 200 && !str_contains($body, 'Warning:'), 'Page loads ' . $path);
    }
    [$status, $body] = http('/clients/' . $grand, $adminSid);
    check($status === 200 && !str_contains($body, '/clients/' . $grand . '/total'), 'Leaf client hides the redundant Total view');
    [$status, $body, $headers] = http('/clients/' . $grand . '/total', $adminSid);
    check($status === 302 && str_ends_with($headers['location'] ?? '', '/clients/' . $grand), 'Leaf client Total URL redirects to client details');
    [$status, $body] = http('/clients/' . $root, $adminSid);
    check($status === 200 && str_contains($body, '/clients/' . $root . '/total'), 'Client with descendants retains Total view');
    [$status, $body] = http('/clients/' . $root, $actors['own'][0]);
    check($status === 200 && str_contains($body, '/clients/' . $root . '/total'), 'Visible nested descendants retain Total even below a restricted intermediate');
    [$status] = http('/clients/' . $child, $actors['own'][0]); check($status === 404, 'Own scope blocks foreign detail');
    [$status] = http('/clients/' . $child . '/edit', $actors['own'][0]); check($status === 404, 'Own scope blocks foreign edit');
    [$status] = http('/clients/' . $child, $actors['own'][0], array_replace($base, ['_token' => $actors['own'][1]])); check($status === 404, 'Own scope blocks foreign update');
    [$status] = http('/clients/' . $root . '/edit', $actors['viewer'][0]); check($status === 403, 'View-only cannot edit');
    [$status] = http('/clients', $actors['denied'][0]); check($status === 403, 'Denied cannot list clients');
    [$status, $body] = http('/clients/' . $root . '/total', $actors['own'][0]);
    check($status === 200 && str_contains($body, 'Owned descendant ' . $stamp) && !str_contains($body, 'Child ' . $stamp) && !str_contains($body, 'Grand ' . $stamp), 'Total filters each descendant, including restricted intermediates');
    [$status, $body] = http('/clients/' . $ownedDesc, $actors['own'][0]); check($status === 200 && str_contains($body, 'Restricted parent') && !str_contains($body, 'Child ' . $stamp), 'Separate details hide restricted parent name');
    [$status, $body] = http('/clients/' . $ownedDesc . '/edit', $actors['own'][0]);
    check($status === 200 && str_contains($body, 'Restricted parent (keep existing relationship)') && !str_contains($body, 'Child ' . $stamp), 'Editing preserves restricted parent choice without revealing its name');
    [$status] = http('/clients/' . $ownedDesc, $actors['own'][0], array_replace($base, ['code' => 'DESC-' . $stamp, 'name' => 'Owned descendant ' . $stamp, 'parent_client_id' => $child, '_token' => $actors['own'][1]]));
    check($status === 302 && ClientRepository::find($ownedDesc)['parent_client_id'] === $child, 'Scoped editor may retain an existing restricted parent');
    [$status] = http('/clients/' . $root, $actors['own'][0], array_replace($base, ['parent_client_id' => $child, '_token' => $actors['own'][1]]));
    check($status === 422, 'Scoped editor cannot assign a new restricted parent');
    [$status, $body] = http('/lists/clients/data?draw=1&q=' . $stamp, $actors['own'][0]);
    check($status === 200 && json_decode($body, true)['recordsFiltered'] === 3 && !str_contains($body, 'Child ' . $stamp), 'List honors own scope');
    [$status, $body] = http('/search/suggest?q=CHILD-' . $stamp, $actors['own'][0]); check($status === 200 && !str_contains($body, 'Child ' . $stamp), 'Search excludes foreign clients');
    [$status, $body] = http('/search/suggest?q=OWN-' . $stamp, $actors['own'][0]); check($status === 200 && str_contains($body, 'Own ' . $stamp), 'Search includes owned clients');
    foreach (['csv', 'xlsx', 'pdf'] as $format) {
        [$status, $body] = http('/lists/clients/export?format=' . $format . '&f[family_id]=' . $root, $adminSid);
        check($status === 200 && ($format === 'csv' ? str_contains($body, 'Grand ' . $stamp) : str_starts_with($body, $format === 'pdf' ? '%PDF' : 'PK')), 'Total family export ' . $format);
    }
    [$status] = http('/lists/clients/export?format=csv', $actors['viewer'][0]); check($status === 403, 'View-only cannot export');
    [$status, $body] = http('/lists/clients/export?format=csv&q=' . $stamp, $actors['limited_editor'][0]);
    check($status === 200 && !str_contains($body, $stamp), 'Export scope intersects broad view scope');
    [$status] = http('/clients/' . $root, $actors['limited_editor'][0], $base + ['_token' => $actors['limited_editor'][1]]); check($status === 404, 'Edit scope enforced independently of broad view scope');
    foreach ([$root, $grand] as $owner) {
        $input = ['_token' => $token, 'owner_type' => 'client', 'client_owner_id' => $owner, 'name' => 'Person-' . $owner . '-' . $stamp, 'mobile' => '01001234567', 'is_primary' => 1];
        [$status] = http('/contacts', $adminSid, $input); check($status === 302, 'Contact assigned to client');
    }
    $contact = (int) DB::value('SELECT id FROM contacts WHERE name = ?', ['Person-' . $root . '-' . $stamp]);
    [$status, $body] = http('/clients/' . $root . '/total', $adminSid); check($status === 200 && str_contains($body, 'Person-' . $grand . '-' . $stamp), 'Total includes descendant contacts');
    [$status, $body] = http('/clients/' . $root, $adminSid); check(!str_contains($body, 'Person-' . $grand . '-' . $stamp), 'Separate view includes direct contacts only');
    [$status] = http('/contacts', $actors['own'][0], ['_token' => $actors['own'][1], 'owner_type' => 'client', 'client_owner_id' => $child, 'name' => 'Inaccessible-' . $stamp, 'mobile' => '01001234567']); check($status === 422, 'Client contact assignment honors owner scope');
    [$status] = http('/clients/' . $own . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary unused client']); check($status === 302, 'Unused client soft deleted');
    $reused = $create(['code' => 'OWN-' . $stamp, 'name' => 'Reused ' . $stamp]); check($reused !== $own, 'Deleted code reusable');
    [$status] = http('/clients/' . $grand . '/delete', $adminSid, ['_token' => $token, 'reason' => 'Remove temporary linked client']); check($status === 409, 'Live contacts block deletion');
    [$status] = http('/clients/' . $root, $adminSid, array_replace($base, ['name' => 'Renamed ' . $stamp, '_token' => $token]));
    check($status === 302 && str_contains(DB::value("SELECT subtitle FROM search_index WHERE entity_type = 'contact' AND entity_id = ?", [$contact]), 'Renamed ' . $stamp), 'Rename refreshes contact search');
    check(DB::value("SELECT COUNT(*) FROM audit_log WHERE entity_type = 'client' AND entity_id = ? AND action = 'update'", [$root]) > 0, 'Client writes audited');
    $pdf = tempnam('/tmp', 'client-scan-'); $uploads[] = $pdf;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Client registration</p>'); file_put_contents($pdf, $mpdf->Output('', 'S'));
    [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => 'client', 'entity_id' => $root, 'category' => 'tax_card', 'files[0]' => new CURLFile($pdf, 'application/pdf', 'tax.pdf')], true);
    $attachment = DB::one("SELECT * FROM attachments WHERE entity_type = 'client' AND entity_id = ? ORDER BY id DESC LIMIT 1", [$root]);
    if ($attachment) { $paths[] = [$attachment['disk'], $attachment['path']]; }
    check($status === 302 && $attachment, 'Client document upload');
    [$status, $body] = http('/files/' . $attachment['id'], $actors['viewer'][0]); check($status === 200 && str_starts_with($body, '%PDF'), 'Viewer downloads client document');
    [$status] = http('/files/upload', $actors['limited_editor'][0], ['_token' => $actors['limited_editor'][1], 'entity_type' => 'client', 'entity_id' => $root]); check($status === 403, 'Document upload respects edit scope');
    [$status] = http('/files/' . $attachment['id'] . '/delete', $actors['limited_editor'][0], ['_token' => $actors['limited_editor'][1], 'reason' => 'Remove temporary client scan']); check($status === 403, 'Document deletion respects edit scope');
    // Client documents outside own view scope are hidden, even with clients.view.
    $foreign = DB::insert('attachments', ['entity_type' => 'client', 'entity_id' => $child, 'disk' => $attachment['disk'], 'path' => $attachment['path'], 'original_name' => 'foreign.pdf', 'mime' => 'application/pdf', 'size' => $attachment['size'], 'sha256' => $attachment['sha256'], 'uploaded_by' => $admin]);
    [$status] = http('/files/' . $foreign, $actors['own'][0]); check($status === 404, 'Document download respects view scope');

    [$status, $body] = http('/import/clients/template', $adminSid); check($status === 200 && str_starts_with($body, 'PK'), 'Client XLSX template downloads');
    [$status] = http('/import/clients', $actors['viewer'][0]); check($status === 403, 'View-only cannot import clients');
    $csv = tempnam('/tmp', 'client-import-'); $uploads[] = $csv;
    file_put_contents($csv, "Client code,Client name,Type,Parent client\nHTTP-C-$stamp,HTTP child $stamp,Contractor,HTTP-P-$stamp\nHTTP-P-$stamp,HTTP parent $stamp,Developer,\n");
    [$status, $body] = http('/import/clients/preview', $adminSid, ['_token' => $token, 'file' => new CURLFile($csv, 'text/csv', 'clients.csv')], true);
    preg_match('/name="token" value="([a-f0-9]+)"/', $body, $match);
    check($status === 200 && isset($match[1]) && str_contains($body, 'Ready'), 'HTTP hierarchy import preview is ready');
    [$status] = http('/import/clients/commit', $adminSid, ['_token' => $token, 'token' => $match[1]]);
    check($status === 302 && ClientRepository::find(ClientRepository::resolve('HTTP-C-' . $stamp))['parent_client_id'] === ClientRepository::resolve('HTTP-P-' . $stamp), 'HTTP import commits linked hierarchy');
    [$status] = http('/clients/' . $grand, $adminSid, array_replace($base, ['code' => 'GRAND-' . $stamp, 'name' => 'Grand ' . $stamp, 'parent_client_id' => $root, '_token' => $token]));
    check($status === 302 && ClientRepository::find($grand)['parent_client_id'] === $root, 'Sub-client can be moved to a different parent');
    [$status] = http('/clients', $adminSid, array_replace($base, ['code' => 'DELETED-PARENT-' . $stamp, 'parent_client_id' => $own, '_token' => $token])); check($status === 422, 'Deleted parent rejected');
    $_SESSION = ['user_id' => $admin];
    $def = Modules::collect('imports')['clients'] + ['key' => 'clients'];
    $contactDef = Modules::collect('imports')['contacts'] + ['key' => 'contacts'];
    $rows = [2 => ['code' => 'IMP-C-' . $stamp, 'name' => 'Imported child ' . $stamp, 'type' => 'Contractor', 'parent' => 'IMP-P-' . $stamp],
        3 => ['code' => 'IMP-P-' . $stamp, 'name' => 'Imported parent ' . $stamp, 'type' => 'Developer']];
    check(Importer::validate($def, $rows) === [], 'Out-of-order parent import validates');
    check(Importer::commit($def, $rows)['created'] === 2, 'Import sorts parents before children');
    $impChild = ClientRepository::resolve($rows[2]['code']); $impParent = ClientRepository::resolve($rows[3]['code']);
    check(ClientRepository::find($impChild)['parent_client_id'] === $impParent, 'Imported hierarchy linked');
    $namedRows = [2 => ['name' => 'Named child ' . $stamp, 'type' => 'individual', 'parent' => 'Named parent ' . $stamp], 3 => ['name' => 'Named parent ' . $stamp, 'type' => 'government']];
    check(Importer::validate($def, $namedRows) === [] && Importer::commit($def, $namedRows)['created'] === 2, 'Same-file parent names work with generated codes');
    check(ClientRepository::find(ClientRepository::resolve($namedRows[2]['name']))['parent_client_id'] === ClientRepository::resolve($namedRows[3]['name']), 'Named import hierarchy linked');
    $ctx = [];
    $contactRow = ['owner_type' => 'client', 'owner' => $rows[2]['code'], 'name' => 'Imported person ' . $stamp, 'mobile' => '01001234567'];
    check(ContactImport::validate($contactRow, $ctx) === [], 'Contact import resolves client code');
    check(Importer::commit($contactDef, [2 => $contactRow])['created'] === 1, 'Client contact import commits');
    $cycles = [2 => ['code' => 'A-' . $stamp, 'name' => 'Cycle A', 'type' => 'developer', 'parent' => 'B-' . $stamp], 3 => ['code' => 'B-' . $stamp, 'name' => 'Cycle B', 'type' => 'developer', 'parent' => 'A-' . $stamp]];
    check(Importer::validate($def, $cycles) !== [], 'Import hierarchy cycle rejected');
    rejects(fn () => Importer::commit($def, $cycles), 422, 'Cycle cannot bypass preview');
    check(Importer::validate($def, [2 => ['name' => 'Missing parent', 'type' => 'developer', 'parent' => 'MISSING-' . $stamp]]) !== [], 'Missing import parent rejected');
    $same = ['name' => 'Same ' . $stamp, 'type' => 'individual'];
    check(Importer::validate($def, [2 => $same, 3 => $same, 4 => ['name' => 'Ambiguous', 'type' => 'government', 'parent' => $same['name']]]) !== [], 'Ambiguous same-file parent name rejected');
    $atomic = array_replace($base, ['code' => 'ATOMIC-' . $stamp, 'name' => 'Atomic ' . $stamp]);
    rejects(fn () => Importer::commit($def, [2 => $atomic, 3 => array_replace($atomic, ['code' => 'BAD-' . $stamp, 'type' => 'invalid'])]), 422, 'Bad import rolls back every row');
    check(!ClientRepository::resolve($atomic['code']), 'No partial import remains');
    $items = array_merge(...array_column(Menu::build(), 'items'));
    check(count(array_filter($items, fn ($item) => $item['route'] === 'clients.index')) === 1 && !array_filter($items, fn ($item) => in_array($item['route'], ['clients.total', 'clients.create', 'imports.index'], true)), 'Sidebar has one Clients entry and no secondary duplicates');
    check(DB::value("SELECT rp.scope FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE r.slug='sales' AND p.`key`='clients.view'") === 'own', 'Sales default scope is own');
    echo "All client checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    $clients = DB::all('SELECT id FROM clients WHERE code LIKE ? OR name LIKE ?', ['%' . $stamp . '%', '%' . $stamp . '%']);
    foreach ($clients as $row) {
        $id = $row['id'];
        foreach (DB::all("SELECT id FROM contacts WHERE owner_type='client' AND owner_id=?", [$id]) as $contact) {
            DB::run("DELETE FROM search_index WHERE entity_type='contact' AND entity_id=?", [$contact['id']]); DB::run('DELETE FROM contacts WHERE id=?', [$contact['id']]);
        }
        DB::run("DELETE FROM search_index WHERE entity_type='client' AND entity_id=?", [$id]);
        DB::run("DELETE FROM attachments WHERE entity_type='client' AND entity_id=?", [$id]);
        DB::update('clients', ['parent_client_id' => null], 'id = ?', [$id]);
    }
    foreach ($clients as $row) { DB::run('DELETE FROM clients WHERE id=?', [$row['id']]); }
    foreach ($paths as [$disk, $path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $file) { if (is_file($file)) { unlink($file); } }
    foreach ($users as $id) { DB::run('DELETE FROM users WHERE id=?', [$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id=?', [$id]); DB::run('DELETE FROM roles WHERE id=?', [$id]); }
    foreach ($sessions as $sid) { session_id($sid); App::startSession(); foreach ($_SESSION['imports'] ?? [] as $job) { if (is_file($job['path'])) { unlink($job['path']); } } session_destroy(); }
    ob_end_flush();
}
