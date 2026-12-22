<?php
use App\Core\Approval;
use App\Core\Auth;
use App\Core\DB;

$statusMap = [
    'pending' => ['Pending', 'warning'],
    'approved' => ['Approved', 'success'],
    'rejected' => ['Rejected', 'danger'],
    'cancelled' => ['Cancelled', 'neutral'],
];

return [
    'key' => 'approvals',
    'name' => 'Approvals',
    'order' => 2,
    'menu' => [
        ['group' => 'main', 'label' => 'Approvals', 'icon' => 'checklist', 'route' => 'approvals.index', 'order' => 2],
    ],
    'permissions' => [
        'approvals.view_all' => ['View all approval requests', 'roles' => ['system_admin', 'finance_manager']],
        // Lifts requester separation only for the types in approvals.self_approve_types; no default roles.
        'approvals.self_approve' => ['Approve own requests (listed approval types only)', 'sensitive' => true],
    ],
    'routes' => [
        ['GET',  '/approvals',              'ApprovalController@index',  'auth', 'approvals.index'],
        ['GET',  '/approvals/{id}',         'ApprovalController@show',   'auth', 'approvals.show'],
        ['POST', '/approvals/{id}/decide',  'ApprovalController@decide', 'auth', 'approvals.decide'],
        ['POST', '/approvals/{id}/cancel',  'ApprovalController@cancel', 'auth', 'approvals.cancel'],
    ],
    'notification_types' => [
        'approval.pending' => ['label' => 'Something is waiting for my approval', 'email' => true],
        'approval.decided' => ['label' => 'My request was approved or rejected', 'email' => true],
        'alarm.approval_overdue' => ['label' => 'Approval waiting longer than allowed', 'email' => true],
    ],
    'setting_groups' => [
        'approvals' => ['label' => 'Approvals', 'icon' => 'checks'],
    ],
    'settings' => [
        'approvals.step_sla_hours' => ['group' => 'approvals', 'type' => 'int', 'default' => 24, 'min' => 1,
            'label' => 'Hours an approver has before the request is overdue'],
        'approvals.self_approve_types' => ['group' => 'approvals', 'type' => 'list',
            'default' => ['quotation', 'contract_extension', 'project_budget', 'budget_extension', 'late_action',
                'submittal', 'late_submittal_response', 'mto', 'stock_opening', 'purchase_request', 'late_supplier_quote',
                'purchase_order', 'store_document', 'stock_adjustment', 'processing_dispatch', 'processing_return'],
            'label' => 'Approval types that allow self-approval',
            'help' => 'Holders of "Approve own requests" may approve their own requests of these types (Phases 1–3 by default). All other types always need a second person.'],
    ],
    'lists' => [
        'approvals' => [
            'title' => 'Approvals',
            'permission' => 'auth',
            'id' => 'a.id',
            'from' => 'approvals a JOIN users r ON r.id = a.requested_by',
            // Without "view all", people see requests they made, decided, or can act on now.
            'where' => function () {
                if (can('approvals.view_all')) {
                    return ['1=1', []];
                }
                [$mine, $params] = Approval::waitingForMeSql();
                $uid = Auth::id();
                return ["(a.requested_by = ? OR EXISTS (SELECT 1 FROM approval_steps d WHERE d.approval_id = a.id AND d.decided_by = ?) OR ($mine))", [$uid, $uid, ...$params]];
            },
            'default_sort' => ['created_at', 'desc'],
            'row_url' => fn ($row) => route('approvals.show', ['id' => $row['__id']]),
            'columns' => [
                'created_at' => ['label' => 'Requested', 'sql' => 'a.created_at', 'type' => 'datetime'],
                'title' => ['label' => 'Request', 'sql' => 'a.title', 'searchable' => true],
                'type' => ['label' => 'Type', 'sql' => 'a.type', 'render' => fn ($r) => e(Approval::types()[$r['type']]['label'] ?? $r['type']),
                    'export_value' => fn ($r) => Approval::types()[$r['type']]['label'] ?? $r['type']],
                'amount' => ['label' => 'Amount', 'sql' => [Approval::class, 'amountSql'], 'type' => 'money'],
                'requested_by' => ['label' => 'Requested by', 'sql' => 'r.name', 'searchable' => true],
                'status' => ['label' => 'Status', 'sql' => 'a.status', 'map' => $statusMap],
                'step' => ['label' => 'Waiting on', 'sql' => "(SELECT COALESCE(s.label, CONCAT('Step ', s.step_no)) FROM approval_steps s WHERE s.approval_id = a.id AND s.status = 'pending' LIMIT 1)", 'sortable' => false],
                'due' => ['label' => 'Due', 'sql' => "(SELECT s.due_at FROM approval_steps s WHERE s.approval_id = a.id AND s.status = 'pending' LIMIT 1)",
                    'render' => fn ($r) => $r['due'] ? (strtotime($r['due']) < time() ? '<span class="chip chip-danger">Overdue</span>' : e(fmt_date($r['due'], true))) : '',
                    'export_value' => fn ($r) => $r['due']],
            ],
            'filters' => [
                'box' => ['label' => 'Show', 'type' => 'select', 'options' => ['mine' => 'Waiting for me', 'requested' => 'My requests'],
                    'where' => function ($v) {
                        if ($v === 'requested') {
                            return ['a.requested_by = ?', [Auth::id()]];
                        }
                        return Approval::waitingForMeSql();
                    }],
                'status' => ['label' => 'Status', 'type' => 'multiselect', 'sql' => 'a.status', 'options' => array_map(fn ($s) => $s[0], $statusMap)],
                'type' => ['label' => 'Type', 'type' => 'select', 'sql' => 'a.type',
                    'options' => fn () => array_map(fn ($t) => $t['label'] ?? '', Approval::types())],
                'created_at' => ['label' => 'Requested', 'type' => 'date_range', 'sql' => 'a.created_at'],
            ],
        ],
    ],
    'alarms' => [
        // A24: an approval step has waited past its due time. Re-raised per step so each overdue step notifies once.
        'approval_overdue' => [
            'label' => 'Approval waiting too long',
            'check' => function () {
                $rows = DB::all("SELECT s.*, a.title, a.requested_by FROM approval_steps s JOIN approvals a ON a.id = s.approval_id
                                  WHERE s.status = 'pending' AND a.status = 'pending' AND s.due_at < NOW()");
                return array_map(fn ($s) => [
                    'key' => $s['id'],
                    'title' => 'Overdue approval: ' . $s['title'],
                    'body' => 'Waiting since ' . fmt_date($s['due_at'], true) . '.',
                    'severity' => 'warning',
                    'recipients' => array_merge(Approval::stepApprovers($s), [(int) $s['requested_by']]),
                    'url' => route('approvals.show', ['id' => $s['approval_id']]),
                    'entity_type' => 'approval',
                    'entity_id' => (int) $s['approval_id'],
                ], $rows);
            },
        ],
    ],
];
