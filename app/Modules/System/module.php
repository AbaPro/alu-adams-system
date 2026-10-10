<?php
// Core platform module: settings, security, audit log, system tools.
// Settings declared here appear on the Settings page (docs/07-SETTINGS.md); other modules add their own.
return [
    'key' => 'system',
    'name' => 'System',
    'order' => 900,
    'menu' => [
        ['group' => 'admin', 'label' => 'Settings', 'icon' => 'adjustments', 'route' => 'settings.index', 'permission' => 'system.settings.manage', 'order' => 10],
        ['group' => 'admin', 'label' => 'Audit log', 'icon' => 'history', 'route' => 'audit.index', 'permission' => 'system.audit.view', 'order' => 5],
        ['group' => 'admin', 'label' => 'IP whitelist', 'icon' => 'world-check', 'route' => 'ip.index', 'permission' => 'system.ip_whitelist.manage', 'parent_routes' => ['settings.index'], 'order' => 11],
    ],
    'setting_groups' => [
        'company' => ['label' => 'Company', 'icon' => 'building'],
        'localization' => ['label' => 'Currency & formats', 'icon' => 'currency-dollar'],
        'security' => ['label' => 'Security', 'icon' => 'lock'],
        'approvals' => ['label' => 'Approvals', 'icon' => 'checks'],
        'lists' => ['label' => 'Lists & export', 'icon' => 'table'],
        'numbering' => ['label' => 'Document numbering', 'icon' => 'number'],
    ],
    'permissions' => [
        'system.settings.manage' => ['Manage settings', 'roles' => ['system_admin'], 'sensitive' => true],
        'system.ip_whitelist.manage' => ['Manage IP whitelist', 'roles' => ['system_admin'], 'sensitive' => true],
        'system.audit.view' => ['View audit log (everyone\'s activity)', 'roles' => ['system_admin', 'hr']],
        'system.audit.export' => ['Export audit log', 'roles' => ['system_admin', 'hr']],
        'system.tools' => ['System tools (migrations, permission sync)', 'roles' => ['system_admin'], 'sensitive' => true],
        'system.export_all' => ['Export all data', 'sensitive' => true],
    ],
    'routes' => [
        ['GET',  '/settings',                     'SettingsController@index',  'system.settings.manage',     'settings.index'],
        ['POST', '/settings/{group}',             'SettingsController@update', 'system.settings.manage',     'settings.update'],
        ['GET',  '/audit',                'AuditController@index', 'system.audit.view', 'audit.index'],
        ['GET',  '/audit/{id}',           'AuditController@show',  'system.audit.view', 'audit.show'],
        ['GET',  '/ip-whitelist',        'IpWhitelistController@index',  'system.ip_whitelist.manage', 'ip.index'],
        ['POST', '/ip-whitelist',        'IpWhitelistController@store',  'system.ip_whitelist.manage', 'ip.store'],
        ['POST', '/ip-whitelist/{id}/toggle', 'IpWhitelistController@toggle', 'system.ip_whitelist.manage', 'ip.toggle'],
        ['POST', '/ip-whitelist/{id}/delete', 'IpWhitelistController@destroy', 'system.ip_whitelist.manage', 'ip.delete'],
    ],
    'lists' => [
        'audit' => [
            'title' => 'Audit log',
            'permission' => 'system.audit.view',
            'export_permission' => 'system.audit.export',
            'id' => 'a.id',
            'extra_select' => ['audit_entity_type' => 'a.entity_type'],
            'from' => 'audit_log a LEFT JOIN users u ON u.id = a.user_id',
            'default_sort' => ['created_at', 'desc'],
            'row_url' => fn ($row) => route('audit.show', ['id' => $row['__id']]),
            'columns' => [
                'created_at' => ['label' => 'When', 'sql' => 'a.created_at', 'type' => 'datetime'],
                'user' => ['label' => 'User', 'sql' => "COALESCE(u.name, 'System')", 'searchable' => true],
                'action' => ['label' => 'Action', 'sql' => 'a.action', 'searchable' => true,
                    'render' => fn ($r) => '<span class="chip chip-' . match ($r['action']) { 'create' => 'success', 'delete' => 'danger', 'update' => 'info', 'login', 'logout' => 'neutral', 'ip_blocked' => 'danger', default => 'brand' } . '">' . e(str_replace('_', ' ', $r['action'])) . '</span>',
                    'export_value' => fn ($r) => $r['action']],
                'entity' => ['label' => 'Record', 'sql' => "CONCAT(a.entity_type, IF(a.entity_id IS NULL, '', CONCAT(' #', a.entity_id)))", 'searchable' => true, 'type' => 'code'],
                'changes' => ['label' => 'Changed fields', 'sql' => 'a.after_json', 'sortable' => false,
                    'render' => fn ($r) => e(mb_strimwidth(implode(', ', array_keys((array) json_decode((string) $r['changes'], true))), 0, 70, '…')),
                    'export_value' => fn ($r) => $r['changes'] === null ? null : json_encode(\App\Core\Audit::visibleData($r['audit_entity_type'], (array) json_decode($r['changes'], true)), JSON_UNESCAPED_UNICODE)],
                'reason' => ['label' => 'Reason', 'sql' => 'a.reason', 'searchable' => true],
                'ip' => ['label' => 'IP', 'sql' => 'a.ip', 'type' => 'code', 'visible' => false],
            ],
            'filters' => [
                'user_id' => ['label' => 'User', 'type' => 'multiselect', 'sql' => 'a.user_id',
                    'options' => fn () => array_column(\App\Core\DB::all('SELECT id, name FROM users ORDER BY name'), 'name', 'id')],
                'action' => ['label' => 'Action', 'type' => 'multiselect', 'sql' => 'a.action',
                    'options' => fn () => array_combine($a = array_column(\App\Core\DB::all('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action'), array_map(fn ($x) => str_replace('_', ' ', $x), $a) ?: [])],
                'entity_type' => ['label' => 'Record type', 'type' => 'select', 'sql' => 'a.entity_type',
                    'options' => fn () => array_combine($t = array_column(\App\Core\DB::all('SELECT DISTINCT entity_type FROM audit_log ORDER BY entity_type'), 'entity_type'), $t ?: [])],
                'created_at' => ['label' => 'Date', 'type' => 'date_range', 'sql' => 'a.created_at'],
                'entity_id' => ['label' => 'Record ID', 'type' => 'text', 'where' => fn ($v) => ['a.entity_id = ?', [(int) $v]]],
            ],
        ],
    ],
    'settings' => [
        // Company
        'company.name' => ['group' => 'company', 'type' => 'string', 'default' => 'ALU ADAMS', 'label' => 'Company name'],
        'company.address' => ['group' => 'company', 'type' => 'text', 'default' => '', 'label' => 'Address'],
        'company.phone' => ['group' => 'company', 'type' => 'string', 'default' => '', 'label' => 'Phone'],
        'company.email' => ['group' => 'company', 'type' => 'string', 'default' => '', 'label' => 'Email'],
        'company.tax_card_no' => ['group' => 'company', 'type' => 'string', 'default' => '', 'label' => 'Tax card no.'],
        'company.commercial_register_no' => ['group' => 'company', 'type' => 'string', 'default' => '', 'label' => 'Commercial register no.'],

        // Localization
        'app.date_format' => ['group' => 'localization', 'type' => 'select', 'default' => 'd-M-Y', 'label' => 'Date format',
            'options' => ['d-M-Y' => '21-Sep-2026', 'd/m/Y' => '21/09/2026', 'Y-m-d' => '2026-09-21']],
        'finance.currency' => ['group' => 'localization', 'type' => 'string', 'default' => 'EGP', 'label' => 'Currency code'],
        'finance.vat_rate' => ['group' => 'localization', 'type' => 'decimal', 'default' => 14, 'label' => 'VAT rate (%)'],
        'finance.decimal_places' => ['group' => 'localization', 'type' => 'int', 'default' => 2, 'label' => 'Decimal places for money', 'min' => 0],

        // Security
        'security.ip_whitelist_enabled' => ['group' => 'security', 'type' => 'bool', 'default' => false, 'label' => 'Enforce IP whitelist',
            'help' => 'Users without "IP exempt" can only log in from whitelisted addresses.'],
        'security.trusted_proxies' => ['group' => 'security', 'type' => 'list', 'default' => [], 'label' => 'Trusted proxy IPs',
            'help' => 'Only set if the server is behind a proxy/CDN. One IP per line.'],
        'security.session_idle_minutes' => ['group' => 'security', 'type' => 'int', 'default' => 60, 'label' => 'Log out after idle (minutes)', 'min' => 5],
        'security.max_failed_logins' => ['group' => 'security', 'type' => 'int', 'default' => 5, 'label' => 'Failed logins before lock', 'min' => 3],
        'security.lockout_minutes' => ['group' => 'security', 'type' => 'int', 'default' => 15, 'label' => 'Lock duration (minutes)', 'min' => 1],
        'security.password_min_length' => ['group' => 'security', 'type' => 'int', 'default' => 10, 'label' => 'Minimum password length', 'min' => 8],

        // Justifications
        'justification.min_length' => ['group' => 'approvals', 'type' => 'int', 'default' => 15, 'label' => 'Minimum justification length (characters)', 'min' => 5],

        // Document numbering (docs/04-DATA-MODEL.md). Tokens: {yyyy} {yy} {mm} {project} {zone} {zone_compact} {item} {seq} {seq:N}
        'numbering.mto' => ['group' => 'numbering', 'type' => 'string', 'default' => '{project}/{yy}/{seq}', 'label' => 'Material take-off (MTO)'],
        'numbering.wo_al' => ['group' => 'numbering', 'type' => 'string', 'default' => '{zone}-AL-{seq:2}', 'label' => 'Work order (aluminium)'],
        'numbering.pr' => ['group' => 'numbering', 'type' => 'string', 'default' => 'PR-{yyyy}-{seq:4}', 'label' => 'Purchase request'],
        'numbering.po' => ['group' => 'numbering', 'type' => 'string', 'default' => 'PO-{yyyy}-{seq:4}', 'label' => 'Purchase order'],
        'numbering.grn' => ['group' => 'numbering', 'type' => 'string', 'default' => 'GRN-{yyyy}-{seq:4}', 'label' => 'Goods receipt'],
        'numbering.dn' => ['group' => 'numbering', 'type' => 'string', 'default' => 'DN-{project}-{seq:3}', 'label' => 'Delivery note'],
        'numbering.ipc' => ['group' => 'numbering', 'type' => 'string', 'default' => 'IPC-{project}-{seq:2}', 'label' => 'Progress billing (مستخلص)'],
        'numbering.pv' => ['group' => 'numbering', 'type' => 'string', 'default' => 'PV-{yyyy}-{seq:5}', 'label' => 'Payment voucher'],
        'numbering.unit_code' => ['group' => 'numbering', 'type' => 'string', 'default' => '{project}-{zone_compact}-{item}-{seq:3}', 'label' => 'Manufactured unit code (labels)'],

        // Lists & export
        'lists.default_page_size' => ['group' => 'lists', 'type' => 'select', 'default' => '25', 'label' => 'Default rows per page',
            'options' => ['25' => '25', '50' => '50', '100' => '100']],
        'exports.max_rows' => ['group' => 'lists', 'type' => 'int', 'default' => 50000, 'label' => 'Maximum rows per export', 'min' => 100],
    ],
];
