<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Generic multi-step approvals (docs/05-PERMISSIONS.md §4).
 *
 * Modules declare types in their manifest:
 *   'approval_types' => [
 *     'purchase_order' => [
 *       'label' => 'Purchase order',
 *       // Fixed chain, or picked by amount from a JSON setting ([{"max": 50000, "steps": [...]}, {"max": null, "steps": [...]}])
 *       'steps' => [['permission' => 'purchases.po.approve', 'label' => 'Supply chain manager']],
 *       'thresholds_setting' => 'approvals.po.thresholds',
 *       'on_approve' => fn (array $approval) => …,   // apply the change
 *       'on_reject'  => fn (array $approval) => …,
 *     ],
 *   ]
 * A step targets ['permission' => key] (anyone holding it), ['role' => slug] or ['user' => id].
 */
final class Approval
{
    public static function types(): array
    {
        return Modules::collect('approval_types');
    }

    /**
     * Start an approval. Returns the approval id.
     * @param array $opts amount, payload (array), url, reason
     */
    public static function request(string $type, string $entityType, int $entityId, string $title, array $opts = []): int
    {
        $def = self::types()[$type] ?? throw new \InvalidArgumentException("Unknown approval type [$type]");
        $pending = DB::value(
            "SELECT id FROM approvals WHERE type = ? AND entity_type = ? AND entity_id = ? AND status = 'pending'",
            [$type, $entityType, $entityId]
        );
        if ($pending) {
            throw new HttpException(400, 'There is already a pending approval for this. Wait for it or cancel it first.');
        }
        $steps = self::stepsFor($def, isset($opts['amount']) ? (string) $opts['amount'] : null);
        if (!$steps) {
            throw new \RuntimeException("Approval type [$type] has no steps.");
        }

        return DB::transaction(function () use ($type, $entityType, $entityId, $title, $opts, $steps, $def) {
            $id = DB::insert('approvals', [
                'type' => $type,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'title' => mb_substr($title, 0, 255),
                'url' => $opts['url'] ?? null,
                'payload_json' => isset($opts['payload']) ? json_encode($opts['payload'], JSON_UNESCAPED_UNICODE) : null,
                'amount' => $opts['amount'] ?? null,
                'requested_by' => (int) Auth::id(),
                'reason' => $opts['reason'] ?? null,
            ]);
            foreach (array_values($steps) as $i => $step) {
                DB::insert('approval_steps', [
                    'approval_id' => $id,
                    'step_no' => $i + 1,
                    'label' => $step['label'] ?? null,
                    'approver_role_id' => isset($step['role']) ? DB::value('SELECT id FROM roles WHERE slug = ?', [$step['role']]) : null,
                    'approver_user_id' => $step['user'] ?? null,
                    'approver_permission' => $step['permission'] ?? null,
                    'status' => $i === 0 ? 'pending' : 'waiting',
                    'due_at' => $i === 0 ? self::dueAt() : null,
                ]);
            }
            Audit::log($entityType, $entityId, 'approval_requested', null, ['approval_id' => $id, 'type' => $type, 'title' => $title, 'amount' => $opts['amount'] ?? null], $opts['reason'] ?? null);
            self::notifyCurrentApprovers($id, ($def['label'] ?? $type) . ' needs your approval');
            return $id;
        });
    }

    /** Approve or reject the current step. */
    public static function decide(int $approvalId, string $decision, ?string $note = null): array
    {
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new HttpException(400, 'Invalid decision.');
        }
        return DB::transaction(function () use ($approvalId, $decision, $note) {
            $approval = DB::one('SELECT * FROM approvals WHERE id = ? FOR UPDATE', [$approvalId]) ?? throw new HttpException(404, 'Approval not found.');
            if ($approval['status'] !== 'pending') {
                throw new HttpException(400, 'This request was already ' . $approval['status'] . '.');
            }
            $step = self::currentStep($approvalId);
            if (!$step || !self::canActOn($approval, $step)) {
                throw new HttpException(403, 'You are not an approver for this step.');
            }
            if ($decision === 'reject' && mb_strlen(trim((string) $note)) < (int) setting('justification.min_length', 15)) {
                throw new HttpException(400, 'Give a reason of at least ' . (int) setting('justification.min_length', 15) . ' characters when rejecting.');
            }

            DB::update('approval_steps', [
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'decided_by' => Auth::id(),
                'decided_at' => date('Y-m-d H:i:s'),
                'note' => $note ? mb_substr($note, 0, 1000) : null,
            ], 'id = ?', [$step['id']]);
            if ((int) $approval['requested_by'] === (int) Auth::id()) {
                Audit::log('approval', (int) $approvalId, 'self_' . ($decision === 'approve' ? 'approved' : 'rejected'), null, ['step' => (int) $step['step_no'], 'type' => $approval['type']]);
            }

            $def = self::types()[$approval['type']] ?? [];
            $label = $def['label'] ?? $approval['type'];

            if ($decision === 'reject') {
                DB::update('approval_steps', ['status' => 'skipped'], "approval_id = ? AND status = 'waiting'", [$approvalId]);
                DB::update('approvals', ['status' => 'rejected', 'decided_at' => date('Y-m-d H:i:s')], 'id = ?', [$approvalId]);
                $approval['status'] = 'rejected';
                if (isset($def['on_reject'])) {
                    ($def['on_reject'])($approval + ['decision_note' => $note]);
                }
                Audit::log($approval['entity_type'], (int) $approval['entity_id'], 'approval_rejected', null, ['approval_id' => $approvalId, 'step' => (int) $step['step_no']], $note);
                Notify::users([(int) $approval['requested_by']], 'approval.decided', "Rejected: {$approval['title']}", [
                    'severity' => 'warning', 'body' => $note, 'url' => route('approvals.show', ['id' => $approvalId]),
                ]);
                return ['status' => 'rejected'];
            }

            $next = DB::one("SELECT * FROM approval_steps WHERE approval_id = ? AND status = 'waiting' ORDER BY step_no LIMIT 1", [$approvalId]);
            if ($next) {
                DB::update('approval_steps', ['status' => 'pending', 'due_at' => self::dueAt()], 'id = ?', [$next['id']]);
                DB::update('approvals', ['current_step' => $next['step_no']], 'id = ?', [$approvalId]);
                Audit::log($approval['entity_type'], (int) $approval['entity_id'], 'approval_step_approved', null, ['approval_id' => $approvalId, 'step' => (int) $step['step_no']], $note);
                self::notifyCurrentApprovers($approvalId, "$label needs your approval (step {$next['step_no']})");
                return ['status' => 'pending', 'step' => (int) $next['step_no']];
            }

            DB::update('approvals', ['status' => 'approved', 'decided_at' => date('Y-m-d H:i:s')], 'id = ?', [$approvalId]);
            $approval['status'] = 'approved';
            if (isset($def['on_approve'])) {
                ($def['on_approve'])($approval + ['decision_note' => $note]);
            }
            Audit::log($approval['entity_type'], (int) $approval['entity_id'], 'approval_approved', null, ['approval_id' => $approvalId], $note);
            Notify::users([(int) $approval['requested_by']], 'approval.decided', "Approved: {$approval['title']}", [
                'severity' => 'info', 'url' => $approval['url'] ?: route('approvals.show', ['id' => $approvalId]),
            ]);
            return ['status' => 'approved'];
        });
    }

    public static function cancel(int $approvalId, string $reason): void
    {
        DB::transaction(function () use ($approvalId, $reason) {
            $approval = DB::one('SELECT * FROM approvals WHERE id = ? FOR UPDATE', [$approvalId]) ?? throw new HttpException(404, 'Approval not found.');
            if ($approval['status'] !== 'pending') { throw new HttpException(400, 'Only pending requests can be cancelled.'); }
            if ((int) $approval['requested_by'] !== Auth::id() && !Permission::isSuper()) { throw new HttpException(403, 'Only the requester can cancel this.'); }
            DB::update('approvals', ['status' => 'cancelled', 'decided_at' => date('Y-m-d H:i:s')], 'id = ?', [$approvalId]);
            DB::update('approval_steps', ['status' => 'skipped'], "approval_id = ? AND status IN ('pending', 'waiting')", [$approvalId]);
            $def = self::types()[$approval['type']] ?? [];
            if (isset($def['on_cancel'])) { ($def['on_cancel'])($approval + ['decision_note' => $reason]); }
            Audit::log($approval['entity_type'], (int) $approval['entity_id'], 'approval_cancelled', null, ['approval_id' => $approvalId], $reason);
        });
    }

    public static function currentStep(int $approvalId): ?array
    {
        return DB::one("SELECT * FROM approval_steps WHERE approval_id = ? AND status = 'pending' ORDER BY step_no LIMIT 1", [$approvalId]);
    }

    /** Can the current user act on this step? Requesters never approve their own request. */
    public static function canActOn(array $approval, array $step): bool
    {
        $def=self::types()[$approval['type']] ?? [];
        if (isset($def['action_permission']) && !can($def['action_permission'])) { return false; }
        if (isset($def['can_act']) && !($def['can_act'])($approval)) { return false; }
        $uid = (int) Auth::id();
        if ($uid === (int) $approval['requested_by'] && !self::canSelfApprove((string) $approval['type'])) {
            return false;
        }
        if (Permission::isSuper()) {
            return true;
        }
        return in_array($uid, self::stepApprovers($step), true);
    }

    /** Requesters normally never approve their own request; approvals.self_approve lifts this for configured types only. */
    public static function canSelfApprove(string $type): bool
    {
        return can('approvals.self_approve') && in_array($type, self::selfApproveTypes(), true);
    }

    /** @return string[] */
    private static function selfApproveTypes(): array
    {
        return array_values(array_filter(array_map('strval', (array) setting('approvals.self_approve_types', [])), fn ($t) => $t !== ''));
    }

    /** SQL replacing "a.requested_by <> ?" so own requests of self-approvable types stay in the inbox. */
    private static function notOwnSql(): array
    {
        $types = can('approvals.self_approve') ? self::selfApproveTypes() : [];
        if (!$types) {
            return ['a.requested_by <> ?', []];
        }
        return ['(a.requested_by <> ? OR a.type IN (' . implode(',', array_fill(0, count($types), '?')) . '))', $types];
    }

    /** @return int[] users who may act on a step */
    public static function stepApprovers(array $step): array
    {
        if ($step['approver_user_id']) {
            return [(int) $step['approver_user_id']];
        }
        if ($step['approver_permission']) {
            return Notify::usersWithPermission($step['approver_permission']);
        }
        if ($step['approver_role_id']) {
            return array_map('intval', array_column(DB::all(
                'SELECT id FROM users WHERE role_id = ? AND is_active = 1 AND deleted_at IS NULL',
                [$step['approver_role_id']]
            ), 'id'));
        }
        return [];
    }

    /** SQL fragment + params selecting approvals whose current step the current user can act on. */
    public static function waitingForMeSql(): array
    {
        $uid = (int) Auth::id();
        $actionScope=self::actionScopeSql();
        [$notOwn, $ownTypes] = self::notOwnSql();
        if (Permission::isSuper()) {
            return ["a.status = 'pending' AND $notOwn $actionScope", [$uid, ...$ownTypes]];
        }
        $user = Auth::user();
        $permIds = array_column(DB::all(
            "SELECT p.`key` FROM permissions p WHERE p.id IN (SELECT permission_id FROM role_permissions WHERE role_id = ?)
                OR p.id IN (SELECT permission_id FROM user_permissions WHERE user_id = ? AND effect = 'grant' AND (expires_at IS NULL OR expires_at > NOW()))",
            [(int) $user['role_id'], $uid]
        ), 'key');
        // Active user denies must also affect inbox/deadline visibility.
        $permIds = array_values(array_filter($permIds, fn ($key) => Permission::can($key))) ?: ['__none__'];
        $in = implode(',', array_fill(0, count($permIds), '?'));
        return [
            "a.status = 'pending' AND $notOwn AND EXISTS (
                SELECT 1 FROM approval_steps s WHERE s.approval_id = a.id AND s.status = 'pending'
                  AND (s.approver_user_id = ? OR s.approver_role_id = ? OR s.approver_permission IN ($in))) $actionScope",
            [$uid, ...$ownTypes, $uid, (int) $user['role_id'], ...$permIds],
        ];
    }

    private static function actionScopeSql(): string
    {
        $hidden=[];
        foreach(self::types() as $type=>$def) {
            if(isset($def['action_permission']) && !can($def['action_permission'])) { $hidden[]="'" . str_replace("'", "''", $type) . "'"; }
        }
        return $hidden ? ' AND a.type NOT IN(' . implode(',', $hidden) . ')' : '';
    }

    /** Respect module financial fields in the shared approval register/export. */
    public static function amountSql(): string
    {
        $hidden=[];
        foreach (self::types() as $type=>$def) {
            if (isset($def['amount_permission']) && !can($def['amount_permission'])) {
                $hidden[]="'" . str_replace("'", "''", $type) . "'";
            }
        }
        $sql = $hidden ? 'CASE WHEN a.type IN(' . implode(',', $hidden) . ') THEN NULL ELSE a.amount END' : 'a.amount';
        foreach (self::types() as $type=>$def) {
            if (isset($def['amount_visibility_sql'])) {
                $safeType = "'" . str_replace("'", "''", $type) . "'";
                $sql = "CASE WHEN a.type=$safeType AND NOT (" . ($def['amount_visibility_sql'])() . ") THEN NULL ELSE $sql END";
            }
        }
        return $sql;
    }

    private static function stepsFor(array $def, ?string $amount): array
    {
        if (isset($def['thresholds_setting']) && $amount !== null) {
            $tiers = (array) setting($def['thresholds_setting'], []);
            foreach ($tiers as $tier) {
                if (!is_array($tier)) {
                    continue;
                }
                if (!isset($tier['max']) || $tier['max'] === null || bccomp($amount, (string) $tier['max'], 2) <= 0) {
                    return $tier['steps'] ?? [];
                }
            }
        }
        return $def['steps'] ?? [];
    }

    private static function dueAt(): string
    {
        return date('Y-m-d H:i:s', time() + 3600 * max(1, (int) setting('approvals.step_sla_hours', 24)));
    }

    private static function notifyCurrentApprovers(int $approvalId, string $title): void
    {
        $approval = DB::one('SELECT * FROM approvals WHERE id = ?', [$approvalId]);
        $step = self::currentStep($approvalId);
        if (!$step) {
            return;
        }
        $to = array_diff(self::stepApprovers($step), [(int) $approval['requested_by']]);
        Notify::users($to, 'approval.pending', $title . ': ' . $approval['title'], [
            'severity' => 'warning',
            'body' => $approval['reason'],
            'url' => route('approvals.show', ['id' => $approvalId]),
            'entity_type' => $approval['entity_type'],
            'entity_id' => (int) $approval['entity_id'],
        ]);
    }
}
