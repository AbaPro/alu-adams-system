<?php
declare(strict_types=1);
// Local Docker only: docker compose exec -T --user www-data app php tests/projects.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();
use App\Core\{App, DB, HttpException, Importer, Menu, Modules, Router, Storage};
use App\Modules\Materials\MaterialRepository;
use App\Modules\Projects\{ProjectImport, ProjectRepository};
use App\Modules\Clients\ClientRepository;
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
    session_id('project-test-' . bin2hex(random_bytes(12)));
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
$users = $roles = $sessions = $clients = $uploads = $paths = [];
try {
    $admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
    [$adminSid, $token] = sessionFor($admin); $sessions[] = $adminSid;
    foreach (['assigned' => ['projects.view' => 'assigned', 'projects.edit' => 'assigned', 'projects.export' => 'assigned', 'clients.view' => 'all'],
        'viewer' => ['projects.view' => 'all'], 'editor' => ['projects.view' => 'all', 'projects.edit' => 'all'],
        'own' => ['projects.view' => 'own', 'projects.edit' => 'own', 'projects.export' => 'own'],
        'export_own' => ['projects.view' => 'all', 'projects.export' => 'own'], 'denied' => []] as $kind => $grants) {
        $role = DB::insert('roles', ['name' => 'Project test ' . $kind, 'slug' => 'proj-test-' . $kind . '-' . $stamp]); $roles[] = $role;
        foreach ($grants as $key => $scope) { DB::run('INSERT INTO role_permissions (role_id, permission_id, scope) SELECT ?, id, ? FROM permissions WHERE `key`=?', [$role, $scope, $key]); }
        $user = DB::insert('users', ['name' => 'Project test ' . $kind, 'username' => 'proj-test-' . $kind . '-' . $stamp, 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'role_id' => $role, 'is_active' => 1, 'ip_exempt' => 1]); $users[] = $user;
        [$sid, $csrf] = sessionFor($user); $sessions[] = $sid; $actors[$kind] = [$sid, $csrf, $user];
    }
    $_SESSION = ['user_id' => $admin];
    $clientBase = ['code' => 'PROJ-C-' . $stamp, 'name' => 'Project client ' . $stamp, 'type' => 'contractor'];
    $client = ClientRepository::save($clientBase); $clients[] = $client;
    $sub = ClientRepository::save(array_replace($clientBase, ['code' => 'PROJ-SUB-' . $stamp, 'name' => 'Project sub-client ' . $stamp, 'parent_client_id' => $client])); $clients[] = $sub;
    $unrelated = ClientRepository::save(array_replace($clientBase, ['code' => 'PROJ-UNRELATED-' . $stamp])); $clients[] = $unrelated;
    $base = ['code' => 'PROJ-' . $stamp, 'name' => 'Test project ' . $stamp, 'client_id' => $client, 'sub_client_id' => $sub, 'project_manager_id' => $actors['assigned'][2],
        'operation_manager_id' => $actors['editor'][2], 'start_date' => '2026-10-01', 'planned_end_date' => '2027-10-01', 'stage' => 'shop_drawings', 'status' => 'active', 'location_map_url' => 'https://maps.google.com/?q=Cairo'];
    [$status] = http('/projects', $adminSid, $base + ['_token' => $token]); $project = ProjectRepository::resolve($base['code']); check($status === 302 && $project, 'HTTP project created');
    check((int) DB::value('SELECT COUNT(*) FROM user_project_access WHERE project_id=?', [$project]) === 2, 'Managers mirrored into project access');
    [$status] = http('/projects', $adminSid, $base + ['_token' => $token]); check($status === 422, 'Duplicate project code rejected');
    [$status] = http('/projects', $adminSid, $base); check($status === 403, 'CSRF enforced');
    foreach (['sub_client_id' => $unrelated, 'planned_end_date' => '2026-01-01', 'project_manager_id' => 2147483647, 'location_map_url' => 'javascript:alert(1)', 'stage' => 'unknown'] as $key => $bad) {
        [$status] = http('/projects', $adminSid, array_replace($base, ['code' => 'BAD-' . $stamp, $key => $bad, '_token' => $token])); check($status === 422, 'Invalid project field rejected: ' . $key);
    }
    foreach (['/projects', '/lists/projects/data', '/lists/project_zones/data', '/lists/project_members/data', '/import/projects'] as $path) { [$status] = http($path, $actors['denied'][0]); check($status === 403, 'Denied: ' . $path); }
    [$status] = http('/projects/' . $project, $actors['assigned'][0]); check($status === 200, 'Assigned manager can view project');
    [$status] = http('/projects/' . $project . '/edit', $actors['viewer'][0]); check($status === 403, 'View-only cannot edit project');
    [$status] = http('/projects/' . $project, $actors['own'][0]); check($status === 404, 'Own scope cannot view foreign project');
    $other = ProjectRepository::save(array_replace($base, ['code' => 'PROJ-OTHER-' . $stamp, 'project_manager_id' => $admin, 'operation_manager_id' => null]));
    [$status] = http('/projects/' . $other, $actors['assigned'][0]); check($status === 404, 'Assigned scope cannot view unrelated project');
    [$status, $body] = http('/lists/projects/data?q=' . $stamp, $actors['assigned'][0]); check($status === 200 && json_decode($body, true)['recordsFiltered'] === 1, 'Assigned list scope');
    [$status, $body] = http('/lists/projects/export?format=csv&q=' . $stamp, $actors['export_own'][0]); check($status === 200 && !str_contains($body, $base['code']), 'Independent export scope intersects view');
    [$status, $body] = http('/search/suggest?q=' . $stamp, $actors['assigned'][0]); check($status === 200 && str_contains($body, $base['name']) && !str_contains($body, 'PROJ-OTHER-'), 'Global search honors project assignment');
    [$status, $body] = http('/projects/' . $project, $actors['viewer'][0]); check($status === 200 && str_contains($body, 'Restricted') && !str_contains($body, $clientBase['name']), 'Project details do not leak inaccessible client names');
    [$status, $body] = http('/lists/projects/data?q=' . $stamp, $actors['viewer'][0]); check($status === 200 && !str_contains($body, $clientBase['name']), 'Project list does not leak inaccessible clients');
    [$status] = http('/projects/' . $project, $actors['editor'][0], $base + ['_token' => $actors['editor'][1]]); check($status === 302, 'Editor can preserve existing restricted client links');
    [$status] = http('/projects/' . $project, $actors['editor'][0], array_replace($base, ['client_id' => $unrelated, 'sub_client_id' => null, '_token' => $actors['editor'][1]])); check($status === 422, 'Editor cannot assign inaccessible client');
    rejects(fn () => ClientRepository::delete($sub, 'Delete sub-client referenced by project'), 409, 'Project protects linked sub-client deletion');
    rejects(fn () => ClientRepository::save(array_replace($clientBase, ['code' => 'PROJ-SUB-' . $stamp, 'name' => 'Project sub-client ' . $stamp, 'parent_client_id' => $unrelated]), $sub), 422, 'Client reparenting cannot invalidate live project links');
    $zoneBase = ['code' => 'CL10-B02', 'name' => 'Cluster 10 building 02'];
    [$status] = http('/projects/' . $project . '/zones', $adminSid, $zoneBase + ['_token' => $token]);
    $zone = (int) DB::value('SELECT id FROM project_zones WHERE project_id=? AND deleted_at IS NULL', [$project]); check($status === 302 && $zone, 'HTTP zone created');
    [$status] = http('/projects/' . $project . '/zones', $adminSid, $zoneBase + ['_token' => $token]); check($status === 422, 'Duplicate zone code within project rejected');
    $childZone = ProjectRepository::saveChild($project, 'zones', ['code' => 'F01', 'name' => 'Floor 1', 'parent_id' => $zone]);
    [$status] = http('/projects/' . $project . '/zones/' . $zone, $adminSid, $zoneBase + ['parent_id' => $childZone, '_token' => $token]); check($status === 422, 'Zone ancestor cycle rejected');
    rejects(fn () => ProjectRepository::deleteChild($project, 'zones', $zone, 'Delete parent zone containing child'), 409, 'Parent zone deletion guarded');
    $foreignZone = ProjectRepository::saveChild($other, 'zones', $zoneBase);
    [$status] = http('/projects/' . $project . '/zones/' . $zone, $adminSid, $zoneBase + ['parent_id' => $foreignZone, '_token' => $token]); check($status === 422, 'Cross-project parent zone rejected');
    [$status] = http('/projects/' . $other . '/zones/' . $zone . '/edit', $adminSid); check($status === 404, 'Zone ID cannot cross parent project');
    [$status] = http('/projects/' . $project . '/unknown/create', $adminSid); check($status === 404, 'Unknown section rejected');
    $memberBase = ['user_id' => $actors['assigned'][2], 'role_in_project' => 'Site coordination'];
    [$status] = http('/projects/' . $other . '/members', $adminSid, $memberBase + ['_token' => $token]);
    $member = (int) DB::value('SELECT id FROM project_members WHERE project_id=? AND deleted_at IS NULL', [$other]); check($status === 302 && $member, 'HTTP team member created');
    [$status] = http('/projects/' . $other, $actors['assigned'][0]); check($status === 200, 'Team assignment grants scoped project visibility');
    [$status] = http('/projects/' . $other . '/members', $adminSid, $memberBase + ['_token' => $token]); check($status === 422, 'Duplicate active team member rejected');
    [$status] = http('/projects/' . $project . '/members/' . $member . '/edit', $adminSid); check($status === 404, 'Member ID cannot cross parent project');
    [$status] = http('/projects/' . $other . '/members/' . $member . '/delete', $adminSid, ['_token' => $token, '_reason' => 'short']); check($status === 422, 'Member removal needs justification');
    ProjectRepository::deleteChild($other, 'members', $member, 'Remove temporary project membership');
    [$status] = http('/projects/' . $other, $actors['assigned'][0]); check($status === 404 && !DB::value('SELECT 1 FROM user_project_access WHERE project_id=? AND user_id=?', [$other, $actors['assigned'][2]]), 'Removal revokes assignment and mirrored access');
    $member = ProjectRepository::saveChild($other, 'members', $memberBase);
    ProjectRepository::saveChild($other, 'members', array_replace($memberBase, ['user_id' => $actors['denied'][2]]), $member);
    [$status] = http('/projects/' . $other, $actors['assigned'][0]); check($status === 404, 'Changing member revokes previous access');
    [$status] = http('/projects/' . $other, $actors['denied'][0]); check($status === 403, 'Membership never grants system permissions');
    ProjectRepository::saveChild($project, 'members', $memberBase);
    ProjectRepository::save(array_replace($base, ['project_manager_id' => $admin]), $project);
    [$status] = http('/projects/' . $project, $actors['assigned'][0]); check($status === 200, 'Removing manager retains their independent team assignment');
    foreach (ProjectRepository::children($project, 'members') as $m) { ProjectRepository::deleteChild($project, 'members', $m['id'], 'Remove old manager team assignment'); }
    [$status] = http('/projects/' . $project, $actors['assigned'][0]); check($status === 404, 'Removing manager and membership revokes access');
    ProjectRepository::save($base, $project);
    DB::update('users', ['is_active' => 0], 'id=?', [$actors['viewer'][2]]);
    rejects(fn () => ProjectRepository::saveChild($project, 'members', ['user_id' => $actors['viewer'][2], 'role_in_project' => 'Inactive']), 422, 'Inactive member rejected');
    DB::update('users', ['is_active' => 1], 'id=?', [$actors['viewer'][2]]);
    $defs = []; foreach (['projects', 'project_zones', 'project_members'] as $type) { $defs[$type] = Importer::definition($type); }
    $import = ['code' => 'PROJ-IMP-' . $stamp, 'name' => 'Imported project ' . $stamp, 'client_id' => $clientBase['code'], 'sub_client_id' => 'PROJ-SUB-' . $stamp,
        'project_manager_id' => 'proj-test-assigned-' . $stamp, 'stage' => 'Shop drawings', 'start_date' => 46000, 'planned_end_date' => 47000];
    check(Importer::validate($defs['projects'], [2 => $import]) === [] && Importer::commit($defs['projects'], [2 => $import])['created'] === 1, 'Project import resolves client/user codes, dates and stage labels');
    $imported = ProjectRepository::resolve($import['code']); check(ProjectRepository::find($imported)['status'] === 'active', 'Imported project defaults active');
    $zoneImport = ['project_code' => $import['code'], 'code' => 'IMP-ZONE', 'name' => 'Imported zone'];
    check(Importer::validate($defs['project_zones'], [2 => $zoneImport]) === [] && Importer::commit($defs['project_zones'], [2 => $zoneImport])['created'] === 1, 'Zone import commits');
    $nestedImport = array_replace($zoneImport, ['code' => 'IMP-FLOOR', 'parent_id' => 'IMP-ZONE']);
    check(Importer::validate($defs['project_zones'], [2 => $nestedImport]) === [] && Importer::commit($defs['project_zones'], [2 => $nestedImport])['created'] === 1, 'Zone import resolves existing parent in project');
    $memberImport = ['project_code' => $import['code'], 'user_id' => 'proj-test-editor-' . $stamp, 'role_in_project' => 'Operations'];
    check(Importer::validate($defs['project_members'], [2 => $memberImport]) === [] && Importer::commit($defs['project_members'], [2 => $memberImport])['created'] === 1, 'Team import resolves active username');
    foreach (['projects' => $import, 'project_zones' => $zoneImport, 'project_members' => $memberImport] as $type => $row) {
        $fresh = $type === 'projects' ? array_replace($row, ['code' => 'PROJ-ATOMIC-' . $stamp]) : ($type === 'project_zones' ? array_replace($row, ['code' => 'ATOMIC-ZONE']) : array_replace($row, ['user_id' => 'proj-test-own-' . $stamp]));
        $badKey = $type === 'projects' ? 'client_id' : 'project_code';
        rejects(fn () => Importer::commit($defs[$type], [2 => $fresh, 3 => array_replace($fresh, [$badKey => 'Missing record'])]), 422, $type . ' atomic import failure');
        check(Importer::validate($defs[$type], [2 => $fresh, 3 => $fresh]) !== [], $type . ' duplicate file records rejected');
    }
    check(!ProjectRepository::resolve('PROJ-ATOMIC-' . $stamp) && !DB::value('SELECT id FROM project_zones WHERE project_id=? AND code=? AND deleted_at IS NULL', [$imported, 'ATOMIC-ZONE']) && !DB::value('SELECT id FROM project_members WHERE project_id=? AND user_id=? AND deleted_at IS NULL', [$imported, $actors['own'][2]]), 'No partial project/zone/member imports');
    $csv = tempnam('/tmp', 'project-import-'); $uploads[] = $csv;
    file_put_contents($csv, "Project code,Project name,Client,Project manager\nPROJ-HTTP-$stamp,HTTP project $stamp," . $clientBase['code'] . ",proj-test-assigned-$stamp\n");
    [$status, $body] = http('/import/projects/preview', $adminSid, ['_token' => $token, 'file' => new CURLFile($csv, 'text/csv', 'projects.csv')], true);
    preg_match('/name="token" value="([a-f0-9]+)"/', $body, $match); check($status === 200 && isset($match[1]) && str_contains($body, 'Ready'), 'HTTP project import preview');
    [$status] = http('/import/projects/commit', $adminSid, ['_token' => $token, 'token' => $match[1]]); check($status === 302 && ProjectRepository::resolve('PROJ-HTTP-' . $stamp), 'HTTP project import commit');
    foreach (array_keys($defs) as $list) {
        [$status, $body] = http('/import/' . $list . '/template', $adminSid); check($status === 200 && str_starts_with($body, 'PK'), $list . ' Excel template');
        foreach (['csv', 'xlsx', 'pdf'] as $format) { [$status, $body] = http('/lists/' . $list . '/export?format=' . $format . '&q=' . $stamp, $adminSid); check($status === 200 && ($format === 'csv' || str_starts_with($body, $format === 'pdf' ? '%PDF' : 'PK')), $list . ' export ' . $format); }
    }
    $pdf = tempnam('/tmp', 'project-doc-'); $uploads[] = $pdf;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => BASE_PATH . '/storage/tmp']); $mpdf->WriteHTML('<p>Project scope drawing</p>'); file_put_contents($pdf, $mpdf->Output('', 'S'));
    [$status] = http('/files/upload', $adminSid, ['_token' => $token, 'entity_type' => 'project', 'entity_id' => $project, 'files[0]' => new CURLFile($pdf, 'application/pdf', 'scope.pdf')], true);
    $attachment = DB::one('SELECT * FROM attachments WHERE entity_type=? AND entity_id=? ORDER BY id DESC LIMIT 1', ['project', $project]); if ($attachment) { $paths[] = [$attachment['disk'], $attachment['path']]; } check($status === 302 && $attachment, 'Project document upload');
    [$status] = http('/files/' . $attachment['id'], $actors['assigned'][0]); check($status === 200, 'Assigned manager can read project document');
    [$status] = http('/files/' . $attachment['id'], $actors['own'][0]); check($status === 404, 'Document obeys record scope');
    [$status] = http('/files/upload', $actors['viewer'][0], ['_token' => $actors['viewer'][1], 'entity_type' => 'project', 'entity_id' => $project]); check($status === 403, 'Viewer cannot upload project document');
    foreach (['/projects', '/projects/create', '/projects/' . $project, '/projects/' . $project . '/edit', '/projects/' . $project . '/zones/create', '/projects/' . $project . '/zones/' . $zone . '/edit', '/projects/' . $project . '/members/create', '/projects/' . $other . '/members/' . $member . '/edit'] as $path) { [$status, $body] = http($path, $adminSid); check($status === 200 && !str_contains($body, 'Warning:'), 'Rendered project form: ' . $path); labelledControls($body, $path); }
    $items = array_merge(...array_column(Menu::build(), 'items')); check(count(array_filter($items, fn ($i) => $i['route'] === 'projects.index')) === 1 && !array_filter($items, fn ($i) => str_contains($i['route'], 'projects.children.')), 'One Projects sidebar entry and no child pages');
    ProjectRepository::delete($project, 'Remove temporary integration project');
    check(!ProjectRepository::find($project) && !DB::value('SELECT id FROM project_zones WHERE project_id=? AND deleted_at IS NULL', [$project]) && !DB::value('SELECT id FROM project_members WHERE project_id=? AND deleted_at IS NULL', [$project]) && !DB::value('SELECT 1 FROM user_project_access WHERE project_id=?', [$project]), 'Project deletion soft deletes children and clears assignments');
    [$status] = http('/files/' . $attachment['id'], $adminSid); check($status === 404, 'Deleted project document inaccessible');
    check(ProjectRepository::save($base) !== $project, 'Deleted project code reusable');
    echo "All project checks passed.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    foreach (DB::all('SELECT id FROM projects WHERE code LIKE ?', ['%' . $stamp . '%']) as $r) {
        DB::run('DELETE FROM attachments WHERE entity_type=? AND entity_id=?', ['project', $r['id']]); DB::run('DELETE FROM user_project_access WHERE project_id=?', [$r['id']]); DB::run('DELETE FROM project_members WHERE project_id=?', [$r['id']]);
        DB::update('project_zones', ['parent_id' => null], 'project_id=?', [$r['id']]); DB::run('DELETE FROM project_zones WHERE project_id=?', [$r['id']]); DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['project', $r['id']]); DB::run('DELETE FROM projects WHERE id=?', [$r['id']]);
    }
    foreach (array_reverse($clients) as $id) { DB::run('DELETE FROM search_index WHERE entity_type=? AND entity_id=?', ['client', $id]); DB::run('DELETE FROM clients WHERE id=?', [$id]); }
    foreach ($users as $id) { DB::run('DELETE FROM user_permissions WHERE user_id=?', [$id]); DB::run('DELETE FROM users WHERE id=?', [$id]); }
    foreach ($roles as $id) { DB::run('DELETE FROM role_permissions WHERE role_id=?', [$id]); DB::run('DELETE FROM roles WHERE id=?', [$id]); }
    foreach ($sessions as $sid) { session_id($sid); App::startSession(); session_destroy(); }
    foreach ($paths as [$disk, $path]) { Storage::disk($disk)->delete($path); }
    foreach ($uploads as $path) { if (is_file($path)) { unlink($path); } }
    ob_end_flush();
}
