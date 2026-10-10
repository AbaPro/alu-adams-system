<?php
declare(strict_types=1);

namespace App\Modules\Approvals;

use App\Core\Approval;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;

final class ApprovalController extends Controller
{
    public function index(): void
    {
        [$sql, $params] = Approval::waitingForMeSql();
        $waiting = (int) DB::value("SELECT COUNT(*) FROM approvals a WHERE $sql", $params);
        $this->view('approvals::index', ['title' => 'Approvals', 'waiting' => $waiting]);
    }

    public function show(int $id): void
    {
        $approval = DB::one('SELECT a.*, u.name AS requested_by_name FROM approvals a JOIN users u ON u.id = a.requested_by WHERE a.id = ?', [$id])
            ?? throw new HttpException(404, 'Approval not found.');
        $steps = DB::all(
            'SELECT s.*, u.name AS decided_by_name, r.name AS role_name, au.name AS user_name
               FROM approval_steps s
               LEFT JOIN users u ON u.id = s.decided_by
               LEFT JOIN roles r ON r.id = s.approver_role_id
               LEFT JOIN users au ON au.id = s.approver_user_id
              WHERE s.approval_id = ? ORDER BY s.step_no',
            [$id]
        );
        $current = Approval::currentStep($id);
        $canAct = $approval['status'] === 'pending' && $current && Approval::canActOn($approval, $current);
        $involved = $canAct || (int) $approval['requested_by'] === Auth::id() || can('approvals.view_all')
            || in_array(Auth::id(), array_map('intval', array_column($steps, 'decided_by')), true);
        if (!$involved) {
            throw new HttpException(403, 'You are not involved in this request.');
        }
        $def = Approval::types()[$approval['type']] ?? [];
        if (isset($def['amount_permission']) && !can($def['amount_permission'])) { $approval['amount'] = null; }
        if (isset($def['amount_visible']) && !($def['amount_visible'])($approval)) { $approval['amount'] = null; }
        $payload = $approval['payload_json'] ? json_decode($approval['payload_json'], true) : [];
        $payload = \App\Core\Audit::visibleData($approval['entity_type'], $payload);
        if (isset($def['amount_visible']) && !($def['amount_visible'])($approval)) { $payload = []; }
        if (isset($def['can_view_record']) && !($def['can_view_record'])($approval)) { $approval['url'] = null; }
        $this->view('approvals::show', [
            'title' => $approval['title'],
            'approval' => $approval,
            'steps' => $steps,
            'current' => $current,
            'canAct' => $canAct,
            'typeLabel' => Approval::types()[$approval['type']]['label'] ?? $approval['type'],
            'payload' => $payload,
        ]);
    }

    public function decide(int $id): void
    {
        $decision = (string) ($_POST['decision'] ?? '');
        $note = trim((string) ($_POST['note'] ?? '')) ?: null;
        try {
            $result = Approval::decide($id, $decision, $note);
        } catch (HttpException $e) {
            if ($e->status === 400) {
                Flash::withInput($_POST, ['note' => $e->getMessage()]);
                Flash::set('danger', $e->getMessage());
                $this->redirect(route('approvals.show', ['id' => $id]));
            }
            throw $e;
        }
        Flash::set('success', match ($result['status']) {
            'approved' => 'Approved. The requester has been notified.',
            'rejected' => 'Rejected. The requester has been notified.',
            default => 'Step approved. Sent to the next approver.',
        });
        $this->redirect(route('approvals.show', ['id' => $id]));
    }

    public function cancel(int $id): void
    {
        $reason = trim((string) ($_POST['reason'] ?? ''));
        Approval::cancel($id, $reason ?: 'Cancelled by requester');
        Flash::set('success', 'Request cancelled.');
        $this->redirect(route('approvals.show', ['id' => $id]));
    }
}
