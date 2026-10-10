<?php
declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\IpRange;
use App\Core\Request;

final class IpWhitelistController extends Controller
{
    public function index(): void
    {
        $this->view('system::ip_whitelist', [
            'title' => 'IP whitelist',
            'ranges' => DB::all('SELECT w.*, u.name AS created_by_name FROM ip_whitelist w LEFT JOIN users u ON u.id = w.created_by ORDER BY w.is_active DESC, w.label, w.cidr'),
            'myIp' => Request::ip(),
            'enabled' => (bool) setting('security.ip_whitelist_enabled', false),
            'exemptUsers' => DB::all('SELECT id, name FROM users WHERE ip_exempt = 1 AND deleted_at IS NULL AND is_active = 1 ORDER BY name'),
            'blocked' => DB::all("SELECT ip, COUNT(*) AS attempts, MAX(created_at) AS last_at FROM login_attempts WHERE reason = 'ip_blocked' AND created_at > NOW() - INTERVAL 30 DAY GROUP BY ip ORDER BY last_at DESC LIMIT 20"),
        ]);
    }

    public function store(): void
    {
        $data = $this->validate([
            'cidr' => 'required|max:64|ip_or_cidr|unique:ip_whitelist,cidr',
            'label' => 'required|max:120',
        ], null, ['cidr' => 'IP or range']);
        $id = DB::insert('ip_whitelist', $data + ['created_by' => Auth::id()]);
        Audit::created('ip_whitelist', $id, $data);
        Flash::set('success', $data['cidr'] . ' added to the whitelist.');
        $this->redirect(route('ip.index'));
    }

    public function toggle(int $id): void
    {
        $row = $this->findOrFail($id);
        $active = $row['is_active'] ? 0 : 1;
        if (!$active) {
            $this->guardSelfLockout($id);
        }
        DB::update('ip_whitelist', ['is_active' => $active], 'id = ?', [$id]);
        Audit::updated('ip_whitelist', $id, $row, ['is_active' => $active]);
        Flash::set('success', $row['cidr'] . ($active ? ' enabled.' : ' disabled.'));
        $this->redirect(route('ip.index'));
    }

    public function destroy(int $id): void
    {
        $row = $this->findOrFail($id);
        $this->guardSelfLockout($id);
        DB::run('DELETE FROM ip_whitelist WHERE id = ?', [$id]);
        Audit::deleted('ip_whitelist', $id, $row);
        Flash::set('success', $row['cidr'] . ' removed.');
        $this->redirect(route('ip.index'));
    }

    /** Refuse a change that would block the admin making it. */
    private function guardSelfLockout(int $removingId): void
    {
        if (!setting('security.ip_whitelist_enabled', false) || Auth::user()['ip_exempt']) {
            return;
        }
        $remaining = array_column(DB::all('SELECT cidr FROM ip_whitelist WHERE is_active = 1 AND id <> ?', [$removingId]), 'cidr');
        if (!IpRange::inAny($remaining, Request::ip())) {
            throw new HttpException(400, 'This would block your own IP (' . Request::ip() . '). Add another range that covers it first.');
        }
    }

    private function findOrFail(int $id): array
    {
        return DB::one('SELECT * FROM ip_whitelist WHERE id = ?', [$id]) ?? throw new HttpException(404, 'Entry not found.');
    }
}
