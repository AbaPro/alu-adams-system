<?php
declare(strict_types=1);

namespace App\Modules\Vendors;

use App\Core\{Audit, Auth, DB, HttpException, Numbering, Search, Validator};

final class VendorRepository
{
    public static function fields(bool $withOptions = true): array
    {
        return [
            'code' => ['label' => 'Vendor code', 'rules' => 'nullable|string|max:60', 'help' => 'Leave empty to generate a code.'],
            'name' => ['label' => 'Vendor name', 'rules' => 'required|string|max:190'],
            'category' => ['label' => 'Category', 'rules' => 'required|string|max:60', 'options' => $withOptions ? self::categories() : []],
            'commercial_register_no' => ['label' => 'Commercial register no.', 'rules' => 'nullable|string|max:100', 'help' => 'Required before the supplier can be approved.'],
            'tax_card_no' => ['label' => 'Tax card no.', 'rules' => 'nullable|string|max:100', 'help' => 'Required before the supplier can be approved.'],
            'vat_no' => ['label' => 'VAT registration no.', 'rules' => 'nullable|string|max:100'],
            'address' => ['label' => 'Address', 'rules' => 'nullable|string|max:2000', 'textarea' => true],
            'city' => ['label' => 'City', 'rules' => 'nullable|string|max:120'],
            'phone' => ['label' => 'Phone', 'rules' => 'nullable|string|phone'],
            'email' => ['label' => 'Email', 'rules' => 'nullable|string|email|max:190', 'type' => 'email'],
            'website' => ['label' => 'Website', 'rules' => 'nullable|string|max:255', 'type' => 'url'],
            'payment_terms_days' => ['label' => 'Payment terms (days)', 'rules' => 'required|int|min_value:0|max_value:3650', 'default' => 0, 'type' => 'number', 'min' => 0, 'max' => 3650],
            'credit_limit' => ['label' => 'Credit limit', 'rules' => 'nullable|decimal|min_value:0|max_value:9999999999999.99', 'type' => 'number', 'min' => 0, 'step' => '0.01'],
            'rating' => ['label' => 'Rating (1–5)', 'rules' => 'nullable|int|min_value:1|max_value:5', 'type' => 'number', 'min' => 1, 'max' => 5],
            'notes' => ['label' => 'Notes', 'rules' => 'nullable|string|max:5000', 'textarea' => true],
        ];
    }

    public static function categories(): array
    {
        $values = array_values(array_filter((array) setting('vendors.categories', ['Aluminium', 'Glass', 'Accessories', 'Steel', 'Services', 'Other']), fn ($v) => is_string($v) && trim($v) !== ''));
        return array_combine($values, $values) ?: [];
    }

    public static function find(int $id, bool $lock = false): ?array
    {
        return DB::one('SELECT * FROM vendors WHERE id = ? AND deleted_at IS NULL' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    public static function options(): array
    {
        return array_column(DB::all('SELECT id, CONCAT(code, " · ", name) AS label FROM vendors WHERE deleted_at IS NULL ORDER BY name'), 'label', 'id');
    }

    public static function validate(array $input, ?int $id = null): array
    {
        $fields = self::fields();
        [$data, $errors] = Validator::make($input, array_map(fn ($f) => $f['rules'], $fields), array_map(fn ($f) => $f['label'], $fields));
        if (!empty($data['code']) && DB::value('SELECT id FROM vendors WHERE code = ? AND deleted_at IS NULL AND id <> ?', [$data['code'], $id ?? 0])) {
            $errors['code'] = 'Vendor code is already taken.';
        }
        if (!empty($data['category'])) {
            $match = array_values(array_filter(array_keys(self::categories()), fn ($v) => mb_strtolower($v) === mb_strtolower($data['category'])));
            if (!$match) { $errors['category'] = 'Select a configured vendor category.'; }
            else { $data['category'] = $match[0]; }
        }
        if (!empty($data['website']) && (!filter_var($data['website'], FILTER_VALIDATE_URL) || !in_array(strtolower((string) parse_url($data['website'], PHP_URL_SCHEME)), ['http', 'https'], true))) {
            $errors['website'] = 'Website must be an HTTP or HTTPS URL.';
        }
        if (isset($data['credit_limit']) && !preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $data['credit_limit'])) {
            $errors['credit_limit'] = 'Credit limit must have at most two decimal places.';
        }
        return [$data, $errors];
    }

    public static function save(array $input, ?int $id = null, ?string $reason = null): int
    {
        return DB::transaction(function () use ($input, $id, $reason) {
            $before = $id ? self::find($id, true) : null;
            if ($id && !$before) { throw new HttpException(404, 'Vendor not found.'); }
            [$data, $errors] = self::validate($input, $id);
            if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
            if ($before && $before['is_approved_supplier'] && !self::registered($data)) {
                throw new HttpException(422, 'Approved suppliers need a commercial register number and a tax card number.');
            }
            if (!$data['code']) {
                if ($before) { $data['code'] = $before['code']; }
                else {
                    for ($attempt = 0; $attempt < 1000; $attempt++) {
                        $data['code'] = Numbering::next('vendor');
                        if (mb_strlen($data['code']) > 60) { throw new HttpException(422, 'Vendor numbering format produces a code longer than 60 characters.'); }
                        if (!DB::value('SELECT id FROM vendors WHERE code = ? AND deleted_at IS NULL', [$data['code']])) { break; }
                    }
                }
            }
            try {
                if ($id) {
                    DB::update('vendors', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
                    Audit::updated('vendor', $id, $before, $data, $reason);
                } else {
                    $id = DB::insert('vendors', $data + ['created_by' => Auth::id()]);
                    Audit::created('vendor', $id, $data);
                }
            } catch (\PDOException $e) {
                if (($e->errorInfo[1] ?? null) === 1062) { throw new HttpException(422, 'Vendor code is already taken.'); }
                throw $e;
            }
            self::reindex($id);
            // The shared contact search includes the owner's current name/code.
            foreach (DB::all("SELECT id FROM contacts WHERE owner_type = 'vendor' AND owner_id = ? AND deleted_at IS NULL", [$id]) as $contact) {
                \App\Modules\Contacts\ContactRepository::reindex((int) $contact['id']);
            }
            return $id;
        });
    }

    /** Approval needs both registration numbers (the company often adds a supplier before collecting them). */
    public static function registered(array $vendor): bool
    {
        return trim((string) ($vendor['commercial_register_no'] ?? '')) !== '' && trim((string) ($vendor['tax_card_no'] ?? '')) !== '';
    }

    public static function setApproved(int $id, bool $approved, string $reason): void
    {
        if (!can('vendors.approve')) { throw new HttpException(403, 'You cannot change supplier approval.'); }
        if (mb_strlen(trim($reason)) < (int) setting('justification.min_length', 15)) { throw new HttpException(422, 'Give a reason for changing supplier approval.'); }
        DB::transaction(function () use ($id, $approved, $reason) {
            $before = self::find($id, true) ?? throw new HttpException(404, 'Vendor not found.');
            if ($approved && !self::registered($before)) {
                throw new HttpException(422, 'Add the commercial register and tax card numbers before approving this supplier.');
            }
            $data = ['is_approved_supplier' => (int) $approved, 'approved_by' => $approved ? Auth::id() : null,
                'approved_at' => $approved ? date('Y-m-d H:i:s') : null];
            DB::update('vendors', $data + ['updated_by' => Auth::id()], 'id = ?', [$id]);
            Audit::updated('vendor', $id, $before, $data, $reason);
            self::reindex($id);
        });
    }

    public static function delete(int $id, string $reason): void
    {
        DB::transaction(function () use ($id, $reason) {
            $before = self::find($id, true) ?? throw new HttpException(404, 'Vendor not found.');
            if (DB::one("SELECT id FROM contacts WHERE owner_type = 'vendor' AND owner_id = ? AND deleted_at IS NULL LIMIT 1 FOR UPDATE", [$id])) {
                throw new HttpException(409, 'This vendor has contacts. Reassign or delete them first.');
            }
            $refs = DB::all('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = ? AND REFERENCED_COLUMN_NAME = ?', ['vendors', 'id']);
            foreach ($refs as $ref) {
                $table = str_replace('`', '``', $ref['TABLE_NAME']);
                $col = str_replace('`', '``', $ref['COLUMN_NAME']);
                $soft = DB::value('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$ref['TABLE_NAME'], 'deleted_at']);
                if (DB::one("SELECT id FROM `$table` WHERE `$col` = ?" . ($soft ? ' AND deleted_at IS NULL' : '') . ' LIMIT 1 FOR UPDATE', [$id])) {
                    throw new HttpException(409, 'This vendor is used by ' . str_replace('_', ' ', $ref['TABLE_NAME']) . '. Reassign those records first.');
                }
            }
            DB::update('vendors', ['deleted_at' => date('Y-m-d H:i:s'), 'updated_by' => Auth::id()], 'id = ?', [$id]);
            Audit::deleted('vendor', $id, $before, $reason);
            Search::remove('vendor', $id);
        });
    }

    public static function searchRow(array $v): array
    {
        return [(int) $v['id'], $v['name'], $v['code'] . ' · ' . $v['category'],
            implode(' ', array_filter([$v['commercial_register_no'], $v['tax_card_no'], $v['phone'], $v['email'], $v['city']])),
            route('vendors.show', ['id' => $v['id']]), 'vendors.view'];
    }

    public static function reindex(int $id): void
    {
        $row = self::find($id);
        if ($row) { Search::index('vendor', ...self::searchRow($row)); }
        else { Search::remove('vendor', $id); }
    }

    public static function searchRows(): array
    {
        return array_map([self::class, 'searchRow'], DB::all('SELECT * FROM vendors WHERE deleted_at IS NULL'));
    }
}
