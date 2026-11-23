<?php
declare(strict_types=1);
// Local Docker: docker compose exec -T --user www-data app php tests/form_labels.php
require dirname(__DIR__) . '/app/bootstrap.php';
ob_start();

use App\Core\{App, DB, Form, Lang, Modules, Router, View};
use App\Modules\Lookups\LookupDefinition;
use App\Modules\Materials\MaterialRepository;
use App\Modules\Vendors\VendorRepository;
use App\Modules\Clients\ClientRepository;
use App\Modules\Contacts\ContactRepository;

function check(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
    echo "ok   $message\n";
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
function page(string $path, string $sid): string
{
    $curl = curl_init('http://127.0.0.1' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 15, CURLOPT_COOKIE => 'aluadams_sid=' . $sid]);
    $body = curl_exec($curl); $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($body === false) { throw new RuntimeException(curl_error($curl)); }
    curl_close($curl);
    if ($status !== 200) { throw new RuntimeException("HTTP $status for $path"); }
    return $body;
}
Router::load();
foreach (['Code / Art No.', 'Die no.', 'Commercial register no.', 'Tax card no.', 'VAT registration no.',
    'Leave empty to generate a code.', 'Dimensions accept 0.001 m.', 'A. B. Trading'] as $literal) {
    check(Lang::get($literal) === $literal, 'Literal preserved: ' . $literal);
}
check(Lang::get('vendors.tax_card_no') === 'Tax card no', 'Missing dotted identifier remains readable');
check(Lang::get('tax_card_no') === 'Tax card no', 'Missing underscore identifier remains readable');
check(Lang::get('Saved :count rows.', ['count' => 5]) === 'Saved 5 rows.', 'Sentence interpolation preserves punctuation');

$admin = (int) DB::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.is_active=1 AND u.deleted_at IS NULL LIMIT 1');
$sid = 'labels-test-' . bin2hex(random_bytes(12));
session_id($sid); App::startSession(); $sid = session_id();
$_SESSION = ['user_id' => $admin, 'last_seen' => time(), 'session_version' => 1, '_csrf' => bin2hex(random_bytes(32))];
session_write_close();
$_SESSION = ['user_id' => $admin];
try {
    $paths = ['/finance/customer-advances','/finance/customer-advances/create','/finance/statements','/finance/statements/create','/accounting/setup/analytics','/accounting/setup/analytics/create','/accounting/setup/parties','/accounting/setup/parties/create','/accounting/setup/journals','/accounting/setup/journals/create','/accounting/reports/analytic-ledger','/accounting/reports/partner-statement','/accounting/reports/journal-summary','/reports/kpis','/people-activity','/resignations','/employees','/employees/create','/site-work','/site-work/create','/import/site_work_units','/delivery-notes','/delivery-notes/create','/import/delivery_units','/production','/production/assign','/production/labels','/users/create', '/users/' . $admin . '/edit', '/users/' . $admin, '/roles/create', '/roles/1',
        '/vendors/create', '/clients/create', '/contacts/create', '/materials/create', '/products/create', '/asset-register/create', '/projects/create', '/contracts/create', '/budgets/create', '/technical-visits/create', '/technical-submittals/create', '/project-outputs/create', '/project-stages/create', '/leads/create', '/account/password', '/account/notifications', '/ip-whitelist', '/search',
        '/users', '/roles', '/audit', '/approvals', '/vendors', '/contacts', '/clients', '/materials', '/products', '/asset-register', '/projects', '/contracts', '/budgets', '/finance/ipcs', '/finance/ipcs/create', '/finance/invoices', '/finance/invoices/create', '/finance/receipts', '/finance/receipts/create', '/finance/custodies', '/finance/custodies/create', '/finance/custodies/settlements', '/finance/bills', '/finance/bills/create', '/finance/vouchers', '/finance/vouchers/create', '/finance/transfers', '/finance/transfers/create', '/finance/beneficiaries', '/finance/beneficiaries/create', '/finance/cheques', '/finance/cheques/create', '/finance/cheque-books', '/finance/cheque-books/create', '/finance/accounts', '/finance/accounts/create', '/finance/banks', '/finance/banks/create', '/finance/adjustments', '/finance/adjustments/create', '/finance/reports', '/finance/reports/cash', '/finance/reports/accounts', '/finance/reports/payables', '/finance/reports/receivables', '/finance/reports/advances', '/finance/ledger', '/fabrication-documents', '/fabrication-documents/create', '/fabrication-documents/create?kind=glass', '/material-indents', '/material-indents/create', '/work-orders', '/work-orders/create', '/external-processing', '/external-processing/create', '/store-documents', '/store-documents/create', '/goods-receipts', '/goods-receipts/create', '/stock-corrections', '/stock-corrections/create', '/warehouse-stock/reconciliation', '/purchase-orders', '/purchase-orders/create', '/rfqs', '/rfqs/create', '/purchase-requests', '/purchase-requests/create', '/warehouse-stock', '/warehouse-stock/openings', '/warehouse-stock/openings/create', '/warehouse-stock/reservations', '/warehouse-stock/reservations/create', '/warehouse-stock/movements', '/material-takeoffs', '/material-takeoffs/create', '/technical-office', '/technical-visits', '/technical-submittals', '/project-outputs', '/output-units', '/output-estimates', '/project-stages', '/leads', '/quotations'];
    $hr=DB::one("SELECT id FROM employees WHERE code='DEMO-EMP-001'");
    if($hr){$paths[]='/employees/'.$hr['id'];$paths[]='/employees/'.$hr['id'].'/edit';$paths[]='/employees/'.$hr['id'].'/contracts/create';foreach(DB::all('SELECT id,status FROM employee_contracts WHERE employee_id=? AND deleted_at IS NULL',[$hr['id']]) as $c){$paths[]='/employment-contracts/'.$c['id'];if($c['status']==='draft')$paths[]='/employment-contracts/'.$c['id'].'/edit';}}
    if($hr)$paths[]='/employees/'.$hr['id'].'/resignation/create';
    foreach(DB::all("SELECT id,status FROM resignations WHERE employee_code LIKE 'DEMO-EXIT-%' AND deleted_at IS NULL") as $c){$paths[]='/resignations/'.$c['id'];if($c['status']==='draft')$paths[]='/resignations/'.$c['id'].'/edit';}
    foreach (array_keys(Modules::collect('setting_groups')) as $group) { $paths[] = '/settings?group=' . $group; }
    foreach (array_keys(Modules::collect('imports')) as $type) { $paths[] = '/import/' . $type; }
    foreach (array_keys(LookupDefinition::all()) as $type) { $paths[] = '/settings/lookups/' . $type; $paths[] = '/settings/lookups/' . $type . '/create'; }
    $count = 0;
    foreach ($paths as $path) {
        $body = page($path, $sid);
        $count += labelledControls($body, $path);
        check(!str_contains($body, 'Warning:') && !str_contains($body, 'Fatal error'), 'Labels verified ' . $path);
        if ($path === '/materials/create') {
            check(str_contains($body, '>Code / Art No.') && str_contains($body, '>Die no.</label>'), 'Screenshot fields have their full visible labels');
        }
    }
    $count += labelledControls(page('/login', ''), '/login');
    foreach ([\App\Modules\Fabrication\CutRuleRepository::fields(), \App\Modules\Fabrication\FabricationRepository::fields('cutting'), \App\Modules\Fabrication\FabricationRepository::fields('glass'), \App\Modules\Fabrication\FabricationRepository::lineFields(['kind'=>'cutting','work_order_id'=>0]), \App\Modules\Fabrication\FabricationRepository::lineFields(['kind'=>'glass','work_order_id'=>0]), \App\Modules\Indents\IndentRepository::fields(), \App\Modules\Indents\IndentRepository::lineFields(), \App\Modules\WorkOrders\WorkOrderRepository::fields(), \App\Modules\Purchasing\PurchaseRequestRepository::fields(), \App\Modules\Purchasing\PurchaseRequestRepository::lineFields(), \App\Modules\Inventory\OpeningRepository::fields(), \App\Modules\Inventory\OpeningRepository::lineFields(), \App\Modules\Inventory\ReservationRepository::fields(), \App\Modules\Mto\MtoRepository::fields(), \App\Modules\Mto\MtoRepository::lineFields(), \App\Modules\Technical\VisitRepository::fields(), \App\Modules\Technical\VisitRepository::measurementFields(), \App\Modules\Technical\SubmittalRepository::fields(), \App\Modules\Technical\SubmittalRepository::responseFields(), \App\Modules\Outputs\OutputRepository::fields(), \App\Modules\Stages\StageRepository::fields(), \App\Modules\Budgets\BudgetRepository::fields(), \App\Modules\Budgets\BudgetRepository::lineFields(), \App\Modules\Budgets\BudgetRepository::extensionFields(), \App\Modules\Contracts\ContractRepository::fields(), \App\Modules\Contracts\ContractRepository::extensionFields(), \App\Modules\Commercial\LeadRepository::fields(), \App\Modules\Commercial\QuotationRepository::fields(), \App\Modules\Commercial\QuotationRepository::itemFields(), \App\Modules\Projects\ProjectRepository::fields(), \App\Modules\Projects\ProjectRepository::childFields('zones'), \App\Modules\Projects\ProjectRepository::childFields('members'), \App\Modules\Products\ProductRepository::fields(), \App\Modules\Products\ProductRepository::bomFields(), \App\Modules\Assets\AssetRepository::fields(), \App\Modules\Assets\AssetRepository::maintenanceFields(), MaterialRepository::fields(), MaterialRepository::supplierFields(), VendorRepository::fields(false), ClientRepository::fields(), ContactRepository::fields(), ...array_column(LookupDefinition::all(), 'fields')] as $fields) {
        foreach ($fields as $name => $field) {
            $label = t($field['label']);
            check(trim($label) !== '' && $label === $field['label'], 'Field label retained: ' . $field['label']);
            $markup = Form::input($name, $label, null, ['required' => str_contains($field['rules'], 'required')]);
            labelledControls($markup, 'field metadata: ' . $name);
        }
    }
    // Exercise conditional file-removal and withdrawal forms without adding persistent business records.
    DB::pdo()->beginTransaction();
    DB::insert('attachments', ['entity_type' => 'user', 'entity_id' => $admin, 'disk' => 'local', 'path' => 'labels-test.pdf', 'original_name' => 'Label test.pdf', 'mime' => 'application/pdf', 'size' => 1, 'sha256' => str_repeat('a', 64), 'uploaded_by' => $admin]);
    $count += labelledControls(View::partial('partials/attachments', ['entity' => 'user', 'id' => $admin]), 'attachment removal/upload');
    $approval = ['id' => 1, 'entity_type' => 'label_test', 'entity_id' => 0, 'status' => 'pending', 'url' => null, 'title' => 'Label test', 'requested_by_name' => 'Administrator', 'requested_by' => $admin, 'created_at' => date('Y-m-d H:i:s'), 'amount' => null, 'reason' => null];
    $count += labelledControls(View::partial('approvals::show', ['approval' => $approval, 'typeLabel' => 'Label test', 'payload' => [], 'canAct' => false, 'steps' => []]), 'approval withdrawal');
    DB::pdo()->rollBack();
    echo "All form label checks passed: " . count($paths) . " authenticated pages, $count controls, plus field metadata.\n";
} finally {
    if (DB::pdo()->inTransaction()) { DB::pdo()->rollBack(); }
    session_id($sid); App::startSession(); session_destroy();
    ob_end_flush();
}
