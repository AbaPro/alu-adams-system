<?php
declare(strict_types=1);
namespace App\Modules\Commercial;
use App\Core\{Approval, Audit, Auth, DB, HttpException, Numbering, Permission, Search, Validator};
use App\Modules\Products\ProductRepository;
final class QuotationRepository
{
    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Pending approval', 'approved' => 'Approved for sending', 'sent' => 'Sent', 'accepted' => 'Accepted by client', 'rejected' => 'Rejected', 'expired' => 'Expired', 'superseded' => 'Superseded'];
    public static function fields(): array
    {
        return ['date' => ['label' => 'Quotation date', 'rules' => 'required|date', 'type' => 'date', 'default' => date('Y-m-d')],
            'valid_until' => ['label' => 'Valid until', 'rules' => 'required|date', 'type' => 'date', 'default' => date('Y-m-d', strtotime('+30 days'))],
            'discount' => ['label' => 'Discount amount', 'rules' => 'required|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'default' => '0.00'],
            'vat_rate' => ['label' => 'VAT rate (%)', 'rules' => 'required|decimal|min_value:0|max_value:100', 'type' => 'number', 'step' => '0.01', 'min' => 0, 'max' => 100, 'default' => '14.00'],
            'notes' => ['label' => 'Notes / terms', 'rules' => 'nullable|string|max:5000', 'textarea' => true]];
    }
    public static function itemFields(bool $options = false): array
    {
        $f = ['product_id' => ['label' => 'Product (optional)', 'rules' => 'nullable|int|min_value:1'],
            'description' => ['label' => 'Description', 'rules' => 'required|string|max:2000', 'textarea' => true],
            'unit' => ['label' => 'Unit', 'rules' => 'required|string|max:30'],
            'qty' => ['label' => 'Billable quantity', 'rules' => 'required|decimal|min_value:0.001|max_value:99999999999.999', 'type' => 'number', 'step' => '0.001', 'min' => '0.001', 'help' => 'Line total is this quantity multiplied by unit price. Dimensions are informational.'],
            'width_mm' => ['label' => 'Width (mm)', 'rules' => 'nullable|decimal|min_value:0.001|max_value:99999999999.999', 'type' => 'number', 'step' => '0.001', 'min' => '0.001'],
            'height_mm' => ['label' => 'Height (mm)', 'rules' => 'nullable|decimal|min_value:0.001|max_value:99999999999.999', 'type' => 'number', 'step' => '0.001', 'min' => '0.001'],
            'unit_price' => ['label' => 'Unit price', 'rules' => 'required|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'step' => '0.01', 'min' => 0]];
        if ($options) { $f['product_id']['options'] = ProductRepository::options(); }
        return $f;
    }
    public static function scope(string $permission = 'quotations.view', string $alias = 'q'): array
    {
        $scope = Permission::scope($permission);
        if ($scope === 'all') { return ['1=1', []]; }
        if (!$scope) { return ['1=0', []]; }
        $assigned = $scope === 'assigned' ? ' OR sl.estimator_user_id=?' : '';
        return ["($alias.created_by=? OR EXISTS (SELECT 1 FROM leads sl WHERE sl.id=$alias.lead_id AND sl.deleted_at IS NULL AND (sl.sales_user_id=?$assigned)))", array_fill(0, $scope === 'assigned' ? 3 : 2, Auth::id())];
    }
    public static function find(int $id, string $permission = 'quotations.view', bool $lock = false): ?array
    {
        [$sql, $params] = self::scope($permission);
        return DB::one("SELECT q.*, l.name AS lead_name, l.code AS lead_code, l.client_snapshot, l.status AS lead_status FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE q.id=? AND q.deleted_at IS NULL AND l.deleted_at IS NULL AND ($sql)" . ($lock ? ' FOR UPDATE' : ''), [$id, ...$params]);
    }
    public static function forLead(int $id): array
    {
        [$sql, $params] = self::scope();
        return DB::all("SELECT q.* FROM quotations q WHERE q.lead_id=? AND q.deleted_at IS NULL AND ($sql) ORDER BY q.revision DESC", [$id, ...$params]);
    }
    public static function editable(int $id): ?array
    {
        $q = self::find($id, 'quotations.edit'); return $q && $q['status'] === 'draft' && !in_array($q['lead_status'], ['won', 'lost'], true) ? $q : null;
    }
    private static function draft(int $id): array
    {
        $q = self::find($id, 'quotations.edit', true) ?? throw new HttpException(404, 'Quotation not found.');
        if ($q['status'] !== 'draft' || in_array($q['lead_status'], ['won', 'lost'], true) || DB::value("SELECT id FROM quotations WHERE lead_id=? AND id<>? AND status='accepted' AND deleted_at IS NULL", [$q['lead_id'], $id])) { throw new HttpException(409, 'Only draft quotations on open leads can be edited.'); }
        return $q;
    }
    public static function validate(array $input): array
    {
        $f = self::fields(); [$data, $errors] = Validator::make($input, array_map(fn ($v) => $v['rules'], $f), array_map(fn ($v) => $v['label'], $f));
        self::precision($data, ['discount' => 2, 'vat_rate' => 2], $errors);
        if (!empty($data['date']) && !empty($data['valid_until']) && $data['valid_until'] < $data['date']) { $errors['valid_until'] = 'Validity cannot precede quotation date.'; }
        foreach (['status', 'subtotal', 'total', 'vat_amount', 'approval_id', 'revision', 'number', 'client_id', 'lead_id'] as $key) { if (array_key_exists($key, $input)) { $errors[$key] = 'This field is controlled by the quotation workflow.'; } }
        return [$data, $errors];
    }
    private static function precision(array $data, array $fields, array &$errors): void
    {
        foreach ($fields as $key => $places) { if (isset($data[$key]) && !preg_match('/^\d+(?:\.\d{1,' . $places . '})?$/', (string) $data[$key])) { $errors[$key] = 'Use at most ' . $places . ' decimal places.'; } }
    }
    public static function create(int $lead, array $input): int
    {
        if (!can('quotations.create')) { throw new HttpException(403, 'You cannot create quotations.'); }
        return DB::transaction(function () use ($lead, $input) {
            $row = LeadRepository::find($lead, 'leads.view', true) ?? throw new HttpException(404, 'Lead not found.');
            if (in_array($row['status'], ['won', 'lost'], true) || DB::value('SELECT id FROM quotations WHERE lead_id=?', [$lead])) { throw new HttpException(409, 'Use a revision for an existing quotation; closed leads cannot be quoted.'); }
            [$data, $errors] = self::validate($input); if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            $number = Numbering::next('quotation'); if (mb_strlen($number) > 60) { throw new HttpException(422, 'Quotation number exceeds 60 characters.'); }
            $id = DB::insert('quotations', $data + ['number' => $number, 'lead_id' => $lead, 'client_id' => $row['client_id'], 'created_by' => Auth::id()]);
            Audit::created('quotation', $id, $data + ['number' => $number, 'lead_id' => $lead, 'revision' => 1]); self::reindex($id); return $id;
        });
    }
    public static function update(int $id, array $input, ?string $reason = null): void
    {
        DB::transaction(function () use ($id, $input, $reason) {
            $before = self::draft($id); [$data, $errors] = self::validate($input);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if (bccomp($data['discount'], $before['subtotal'], 2) > 0) { throw new HttpException(422, 'Discount cannot exceed subtotal.'); }
            DB::update('quotations', $data + ['updated_by' => Auth::id()], 'id=?', [$id]); Audit::updated('quotation', $id, $before, $data, $reason); self::recalculate($id); self::reindex($id);
        });
    }
    public static function items(int $id): array
    {
        if (!self::find($id)) { throw new HttpException(404, 'Quotation not found.'); }
        return DB::all('SELECT * FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL ORDER BY id', [$id]);
    }
    public static function item(int $id, int $line): ?array
    {
        if (!self::editable($id)) { return null; }
        return DB::one('SELECT * FROM quotation_items WHERE id=? AND quotation_id=? AND deleted_at IS NULL', [$line, $id]);
    }
    public static function validateItem(array $input, ?array $before = null): array
    {
        $f = self::itemFields(); [$data, $errors] = Validator::make($input, array_map(fn ($v) => $v['rules'], $f), array_map(fn ($v) => $v['label'], $f));
        self::precision($data, ['qty' => 3, 'width_mm' => 3, 'height_mm' => 3, 'unit_price' => 2], $errors);
        if (!empty($data['product_id']) && (int) $data['product_id'] !== (int) ($before['product_id'] ?? 0) && !ProductRepository::find($data['product_id'])) { $errors['product_id'] = 'Choose an accessible product.'; }
        if ((empty($data['width_mm']) && !empty($data['height_mm'])) || (!empty($data['width_mm']) && empty($data['height_mm']))) { $errors['width_mm'] = 'Enter both dimensions or leave both empty.'; }
        if (isset($input['total']) || isset($input['area_m2'])) { $errors['total'] = 'Line totals and area are calculated by the system.'; }
        if (!$errors) {
            $data['total'] = self::round(bcmul($data['qty'], $data['unit_price'], 5), 2);
            if (bccomp($data['total'], '9999999999999.99', 2) > 0) { $errors['unit_price'] = 'Line total exceeds the supported amount.'; }
            $data['area_m2'] = $data['width_mm'] && $data['height_mm'] ? self::round(bcdiv(bcmul($data['width_mm'], $data['height_mm'], 6), '1000000', 9), 3) : null;
            if ($data['area_m2'] !== null && bccomp($data['area_m2'], '99999999999.999', 3) > 0) { $errors['width_mm'] = 'Area exceeds the supported quantity.'; }
        }
        return [$data, $errors];
    }
    private static function round(string $n, int $places): string { return bcadd($n, '0.' . str_repeat('0', $places) . '5', $places); }
    private static function recalculate(int $id): void
    {
        $before = DB::one('SELECT * FROM quotations WHERE id=?', [$id]);
        $subtotal = (string) (DB::value('SELECT SUM(total) FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL', [$id]) ?? '0.00');
        if (bccomp($subtotal, '9999999999999.99', 2) > 0) { throw new HttpException(422, 'Quotation subtotal exceeds the supported amount.'); }
        if (bccomp($before['discount'], $subtotal, 2) > 0) { throw new HttpException(422, 'Discount cannot exceed subtotal; reduce the discount first.'); }
        $net = bcsub($subtotal, $before['discount'], 2); $vat = self::round(bcdiv(bcmul($net, $before['vat_rate'], 4), '100', 6), 2); $total = bcadd($net, $vat, 2);
        if (bccomp($total, '9999999999999.99', 2) > 0) { throw new HttpException(422, 'Quotation total exceeds the supported amount.'); }
        $data = ['subtotal' => $subtotal, 'vat_amount' => $vat, 'total' => $total]; DB::update('quotations', $data + ['updated_by' => Auth::id()], 'id=?', [$id]); Audit::updated('quotation', $id, $before, $data);
    }
    public static function saveItem(int $id, array $input, ?int $line = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($id, $input, $line, $reason) {
            self::draft($id); $before = $line ? self::item($id, $line) : null;
            if ($line && !$before) { throw new HttpException(404, 'Quotation item not found.'); }
            [$data, $errors] = self::validateItem($input, $before); if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($data['product_id'] && !DB::one('SELECT id FROM products WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$data['product_id']])) { throw new HttpException(422, 'Product no longer available.'); }
            if ($line) { DB::update('quotation_items', $data + ['updated_by' => Auth::id()], 'id=?', [$line]); Audit::updated('quotation_item', $line, $before, $data, $reason); }
            else { $line = DB::insert('quotation_items', $data + ['quotation_id' => $id, 'created_by' => Auth::id()]); Audit::created('quotation_item', $line, $data + ['quotation_id' => $id]); }
            self::recalculate($id); return $line;
        });
    }
    public static function deleteItem(int $id, int $line, string $reason): void
    {
        DB::transaction(function () use ($id, $line, $reason) {
            self::draft($id); $before = self::item($id, $line) ?? throw new HttpException(404, 'Quotation item not found.');
            DB::update('quotation_items', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id=?', [$line]); Audit::deleted('quotation_item', $line, $before, $reason); self::recalculate($id);
        });
    }
    public static function submit(int $id): int
    {
        if (!can('quotations.submit')) { throw new HttpException(403, 'You cannot submit quotations.'); }
        return DB::transaction(function () use ($id) {
            $q = self::draft($id); self::assertValid($q);
            $approval = Approval::request('quotation', 'quotation', $id, $q['number'] . ' · R' . $q['revision'], ['amount' => $q['total'], 'url' => route('quotations.show', ['id' => $id]), 'payload' => ['revision' => $q['revision'], 'total' => $q['total']]]);
            self::state($q, 'pending', ['approval_id' => $approval]); return $approval;
        });
    }
    private static function assertValid(array $q): void
    {
        if ($q['valid_until'] < date('Y-m-d') || $q['date'] > date('Y-m-d') || !DB::value('SELECT id FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL', [$q['id']])) { throw new HttpException(422, 'Add items and use a current quotation date and validity period.'); }
    }
    private static function state(array $before, string $status, array $extra = [], ?string $reason = null): void
    {
        $data = ['status' => $status] + $extra; DB::update('quotations', $data + ['updated_by' => Auth::id()], 'id=?', [$before['id']]); Audit::updated('quotation', $before['id'], $before, $data, $reason); self::reindex((int) $before['id']);
    }
    public static function decide(array $approval, string $status): void
    {
        $q = DB::one('SELECT * FROM quotations WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$approval['entity_id']]) ?? throw new HttpException(404, 'Quotation not found.');
        if ($q['status'] !== 'pending' || (int) $q['approval_id'] !== (int) $approval['id']) { throw new HttpException(409, 'Quotation approval is no longer current.'); }
        if ($status === 'approved') { self::assertValid($q); }
        self::state($q, $status, [], $approval['decision_note'] ?? null);
    }
    public static function send(int $id): void
    {
        DB::transaction(function () use ($id) {
            $q = self::find($id, 'quotations.send', true) ?? throw new HttpException(404, 'Quotation not found.');
            if ($q['status'] !== 'approved') { throw new HttpException(409, 'Commercial approval is required before marking a quotation sent.'); }
            self::assertValid($q);
            if (DB::value("SELECT id FROM quotations WHERE lead_id=? AND id<>? AND status='accepted' AND deleted_at IS NULL", [$q['lead_id'], $id])) { throw new HttpException(409, 'A client has already accepted another revision.'); }
            if ((int) DB::value('SELECT MAX(revision) FROM quotations WHERE lead_id=? AND deleted_at IS NULL', [$q['lead_id']]) !== (int) $q['revision']) { throw new HttpException(409, 'Only the latest revision can be marked sent.'); }
            foreach (DB::all("SELECT * FROM quotations WHERE lead_id=? AND id<>? AND status IN ('approved','sent') AND deleted_at IS NULL FOR UPDATE", [$q['lead_id'], $id]) as $old) { self::state($old, 'superseded'); }
            self::state($q, 'sent', ['sent_at' => date('Y-m-d H:i:s')]); LeadRepository::setStatus($q['lead_id'], 'quoted');
        });
    }
    public static function customerDecision(int $id, string $decision, string $reason): void
    {
        if (!in_array($decision, ['accepted', 'rejected'], true)) { throw new HttpException(422, 'Unknown client decision.'); }
        DB::transaction(function () use ($id, $decision, $reason) {
            $q = self::find($id, 'quotations.send', true) ?? throw new HttpException(404, 'Quotation not found.');
            if ($q['status'] !== 'sent') { throw new HttpException(409, 'Only sent quotations can receive a client decision.'); }
            if ($decision === 'accepted' && $q['valid_until'] < date('Y-m-d')) { throw new HttpException(409, 'Expired quotations must be revised before acceptance.'); }
            self::state($q, $decision, [], $reason);
        });
    }
    public static function revise(int $id, string $reason): int
    {
        if (!can('quotations.create')) { throw new HttpException(403, 'You cannot create revisions.'); }
        return DB::transaction(function () use ($id, $reason) {
            $old = self::find($id, 'quotations.edit', true) ?? throw new HttpException(404, 'Quotation not found.');
            if (DB::value("SELECT id FROM quotations WHERE lead_id=? AND status='accepted' AND deleted_at IS NULL", [$old['lead_id']]) || !in_array($old['status'], ['approved', 'sent', 'rejected', 'expired'], true) || in_array($old['lead_status'], ['won', 'lost'], true) || (int) DB::value('SELECT MAX(revision) FROM quotations WHERE lead_id=?', [$old['lead_id']]) !== (int) $old['revision']) { throw new HttpException(409, 'Only the latest completed revision on an open lead can be revised.'); }
            $data = array_intersect_key($old, self::fields());
            $data['date'] = date('Y-m-d'); $data['valid_until'] = date('Y-m-d', strtotime('+30 days'));
            $data += ['number' => $old['number'], 'lead_id' => $old['lead_id'], 'client_id' => $old['client_id'], 'revision' => $old['revision'] + 1, 'supersedes_id' => $id, 'created_by' => Auth::id()];
            $new = DB::insert('quotations', $data);
            foreach (DB::all('SELECT * FROM quotation_items WHERE quotation_id=? AND deleted_at IS NULL', [$id]) as $item) {
                $copy = array_intersect_key($item, self::itemFields() + ['total' => true, 'area_m2' => true]);
                $line = DB::insert('quotation_items', $copy + ['quotation_id' => $new, 'created_by' => Auth::id()]); Audit::created('quotation_item', $line, $copy + ['quotation_id' => $new]);
            }
            self::recalculate($new); Audit::log('quotation', $new, 'create', null, $data, $reason); self::reindex($new); return $new;
        });
    }
    public static function productCodeSql(): string
    {
        [$sql, $params] = ProductRepository::scope('products.view', 'p');
        foreach ($params as $value) { $sql = preg_replace('/\?/', (string) (int) $value, $sql, 1); }
        return "(SELECT p.code FROM products p WHERE p.id=i.product_id AND p.deleted_at IS NULL AND ($sql))";
    }
    public static function resolve(string $number, string $revision): ?int
    {
        if (!ctype_digit($revision) || (int) $revision < 1) { return null; }
        [$sql, $params] = self::scope();
        $id = DB::value("SELECT q.id FROM quotations q WHERE q.number=? AND q.revision=? AND q.deleted_at IS NULL AND ($sql)", [trim($number), (int) $revision, ...$params]);
        return $id ? (int) $id : null;
    }
    public static function expireDue(?int $id = null): int
    {
        $count = 0;
        foreach (DB::all("SELECT id FROM quotations WHERE status='sent' AND deleted_at IS NULL AND valid_until<CURRENT_DATE()" . ($id !== null ? ' AND id=?' : ''), $id !== null ? [$id] : []) as $row) {
            $count += DB::transaction(function () use ($row) {
                $q = DB::one('SELECT * FROM quotations WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$row['id']]);
                if (!$q || $q['status'] !== 'sent' || $q['valid_until'] >= date('Y-m-d')) { return 0; }
                self::state($q, 'expired'); return 1;
            });
        }
        return $count;
    }
    public static function alarmItems(): array
    {
        $offsets = array_values(array_unique(array_map('intval', array_filter((array) setting('quotations.reminder_days', [7,3,1,0]), fn ($n) => is_scalar($n) && preg_match('/^\d+$/', (string) $n) && (int) $n <= 365))));
        if (!$offsets) { return []; } sort($offsets);
        $items = [];
        foreach (DB::all("SELECT q.*, l.sales_user_id, l.estimator_user_id FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE q.status='sent' AND q.deleted_at IS NULL AND l.deleted_at IS NULL AND q.valid_until BETWEEN CURRENT_DATE() AND ?", [date('Y-m-d', strtotime('+' . max($offsets) . ' days'))]) as $q) {
            $ids = array_values(array_unique(array_filter([$q['sales_user_id'], $q['estimator_user_id'], $q['created_by']])));
            $recipients = [];
            foreach ($ids as $uid) {
                $u = DB::one("SELECT u.id, r.is_super, rp.scope AS role_scope, up.effect, up.scope AS override_scope FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN permissions p ON p.`key`='quotations.view' LEFT JOIN role_permissions rp ON rp.role_id=r.id AND rp.permission_id=p.id LEFT JOIN user_permissions up ON up.user_id=u.id AND up.permission_id=p.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL", [$uid]);
                if (!$u) { continue; }
                if ($u['is_super']) { $recipients[] = (int) $uid; continue; }
                if ($u['effect'] === 'deny') { continue; }
                $scope = $u['effect'] === 'grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
                if ($scope === 'all' || ($scope && ((int) $q['created_by'] === (int) $uid || (int) $q['sales_user_id'] === (int) $uid)) || ($scope === 'assigned' && (int) $q['estimator_user_id'] === (int) $uid)) { $recipients[] = (int) $uid; }
            }
            if (!$recipients) { continue; }
            $days = (int) (new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($q['valid_until']))->format('%a');
            $bucket = null; foreach ($offsets as $offset) { if ($days <= $offset) { $bucket = $offset; break; } }
            if ($bucket === null) { continue; }
            sort($recipients);
            $items[] = ['key' => $q['id'] . ':' . $q['valid_until'] . ':' . $bucket . ':' . implode('-', $recipients), 'title' => t('Quotation expiring') . ': ' . $q['number'] . ' R' . $q['revision'],
                'body' => t('Valid until') . ': ' . $q['valid_until'], 'severity' => 'info', 'recipients' => $recipients, 'entity_type' => 'quotation', 'entity_id' => $q['id'], 'url' => route('quotations.show', ['id' => $q['id']])];
        }
        return $items;
    }
    public static function searchRows(): array { return array_map([self::class, 'searchRow'], DB::all('SELECT * FROM quotations WHERE deleted_at IS NULL')); }
    public static function searchRow(array $q): array { return [(int) $q['id'], $q['number'] . ' · R' . $q['revision'], t(self::STATUSES[$q['status']]), '', route('quotations.show', ['id' => $q['id']]), 'quotations.view']; }
    public static function reindex(int $id): void { $q = DB::one('SELECT * FROM quotations WHERE id=? AND deleted_at IS NULL', [$id]); if ($q) { Search::index('quotation', ...self::searchRow($q)); } }
    public static function searchVisibility(): array { [$sql, $p] = self::scope(); return ["entity_id IN (SELECT q.id FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE q.deleted_at IS NULL AND l.deleted_at IS NULL AND ($sql))", $p]; }
    public static function deadlineRows(): array
    {
        [$s,$p]=self::scope();
        return array_map(fn($r)=>['key'=>'quote:' . $r['id'],'title'=>t('Quotation validity') . ': ' . $r['number'] . ' R' . $r['revision'],'date'=>$r['valid_until'],'status'=>t(self::STATUSES[$r['status']]),'url'=>route('quotations.show',['id'=>$r['id']])], DB::all("SELECT q.* FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE q.deleted_at IS NULL AND l.deleted_at IS NULL AND q.status IN ('approved','sent') AND q.valid_until<=? AND ($s)",[date('Y-m-d',strtotime('+14 days')),...$p]));
    }
}
