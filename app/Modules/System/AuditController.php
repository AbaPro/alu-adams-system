<?php
declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Controller;
use App\Core\DB;
use App\Core\HttpException;

final class AuditController extends Controller
{
    public function index(): void
    {
        $this->view('system::audit', ['title' => 'Audit log']);
    }

    public function show(int $id): void
    {
        $entry = DB::one('SELECT a.*, u.name AS user_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$id])
            ?? throw new HttpException(404, 'Entry not found.');
        $this->view('system::audit_show', ['title' => 'Audit entry #' . $id, 'entry' => $entry]);
    }
}
