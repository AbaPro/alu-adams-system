<?php
declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Modules;
use App\Core\Notify;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $filter = ($_GET['show'] ?? 'all') === 'unread' ? 'unread' : 'all';
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $per = 30;
        $where = 'user_id = ?' . ($filter === 'unread' ? ' AND read_at IS NULL' : '');
        $total = (int) DB::value("SELECT COUNT(*) FROM notifications WHERE $where", [Auth::id()]);
        $items = DB::all(
            "SELECT * FROM notifications WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            [Auth::id()]
        );
        $this->view('notifications::index', [
            'title' => 'Notifications',
            'items' => $items,
            'filter' => $filter,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $per)),
            'unread' => Notify::unreadCount((int) Auth::id()),
        ]);
    }

    public function unreadCount(): void
    {
        $this->json(['count' => Notify::unreadCount((int) Auth::id())]);
    }

    public function open(int $id): void
    {
        $n = DB::one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$id, Auth::id()]) ?? throw new HttpException(404, 'Notification not found.');
        if (!$n['read_at']) {
            DB::update('notifications', ['read_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
        }
        $url = $n['url'] ?: route('notifications.index');
        // Only follow local links.
        $this->redirect(str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : route('notifications.index'));
    }

    public function readAll(): void
    {
        DB::run('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [Auth::id()]);
        Flash::set('success', 'All notifications marked as read.');
        $this->redirect(route('notifications.index'));
    }

    public function preferences(): void
    {
        $prefs = [];
        foreach (DB::all('SELECT * FROM notification_preferences WHERE user_id = ?', [Auth::id()]) as $p) {
            $prefs[$p['type']] = $p;
        }
        $this->view('notifications::preferences', [
            'title' => 'Notification preferences',
            'types' => self::types(),
            'prefs' => $prefs,
        ]);
    }

    public function savePreferences(): void
    {
        $types = self::types();
        DB::transaction(function () use ($types) {
            foreach ($types as $type => $def) {
                DB::run(
                    'INSERT INTO notification_preferences (user_id, type, in_app, email) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE in_app = VALUES(in_app), email = VALUES(email)',
                    [Auth::id(), $type, empty($_POST['in_app'][$type]) ? 0 : 1, empty($_POST['email'][$type]) ? 0 : 1]
                );
            }
        });
        Flash::set('success', 'Preferences saved.');
        $this->redirect(route('notifications.preferences'));
    }

    /** All notification types from manifests, grouped by module name. */
    public static function types(): array
    {
        $out = [];
        foreach (Modules::all() as $module) {
            foreach ($module['notification_types'] ?? [] as $type => $def) {
                $out[$type] = $def + ['module' => $module['name'] ?? ucfirst($module['key'])];
            }
        }
        return $out;
    }
}
