<?php
declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Cron;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Mailer;
use App\Core\Modules;
use App\Core\View;

final class AlarmController extends Controller
{
    public function index(): void
    {
        $show = ($_GET['show'] ?? 'open') === 'resolved' ? 'resolved' : 'open';
        $alarms = DB::all(
            'SELECT a.*, u.name AS acknowledged_by_name FROM alarms a LEFT JOIN users u ON u.id = a.acknowledged_by
              WHERE a.resolved_at IS ' . ($show === 'open' ? 'NULL' : 'NOT NULL') . "
              ORDER BY FIELD(a.severity, 'critical', 'warning', 'info'), a.last_raised_at DESC LIMIT 200"
        );
        $this->view('notifications::alarms', [
            'title' => 'Alarms',
            'alarms' => $alarms,
            'show' => $show,
            'rules' => Modules::collect('alarms'),
        ]);
    }

    public function acknowledge(int $id): void
    {
        $alarm = DB::one('SELECT * FROM alarms WHERE id = ?', [$id]) ?? throw new HttpException(404, 'Alarm not found.');
        DB::update('alarms', ['acknowledged_by' => Auth::id(), 'acknowledged_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        Audit::log('alarm', $id, 'acknowledge', null, ['title' => $alarm['title']], trim((string) ($_POST['note'] ?? '')) ?: null);
        Flash::set('success', 'Alarm acknowledged.');
        $this->redirect(route('alarms.index'));
    }

    public function jobs(): void
    {
        $state = [];
        foreach (DB::all('SELECT * FROM cron_jobs') as $row) {
            $state[$row['key']] = $row;
        }
        $this->view('notifications::jobs', [
            'title' => 'Scheduled jobs',
            'jobs' => Cron::jobs(),
            'state' => $state,
            'queue' => DB::one('SELECT SUM(sent_at IS NULL AND attempts < 6) AS pending, SUM(sent_at IS NULL AND attempts >= 6) AS failed, SUM(sent_at IS NOT NULL) AS sent FROM mail_queue'),
        ]);
    }

    public function runJob(): void
    {
        $key = (string) ($_POST['job'] ?? '');
        if (!array_key_exists($key, Cron::jobs())) {
            throw new HttpException(404, 'Unknown job.');
        }
        $result = Cron::runDue(true, $key)[$key] ?? 'not run';
        Audit::log('cron', null, 'run_job', null, ['job' => $key, 'result' => mb_substr($result, 0, 300)]);
        Flash::set(str_starts_with($result, 'ok') ? 'success' : 'warning', "$key → " . mb_strimwidth($result, 0, 300, '…'));
        $this->redirect(route('jobs.index'));
    }

    public function testMail(): void
    {
        $to = (string) (user('email') ?? '');
        if (!$to) {
            Flash::set('danger', 'Add an email address to your user account first.');
            $this->redirect(route('settings.index', [], ['group' => 'mail']));
        }
        try {
            Mailer::sendNow($to, (string) user('name'), 'Test email from ' . setting('company.name', 'ALU ADAMS'), View::render('emails/notification', [
                'name' => user('name'), 'title' => 'Email is working', 'body' => 'This is a test message sent from the Settings page.', 'url' => null, 'severity' => 'info',
            ], 'emails/layout'));
            Flash::set('success', "Test email sent to $to.");
        } catch (\Throwable $e) {
            Flash::set('danger', 'Sending failed: ' . $e->getMessage());
        }
        $this->redirect(route('settings.index', [], ['group' => 'mail']));
    }
}
