<?php
declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Core\DB;
use App\Core\Mailer;
use App\Core\Notify;
use App\Core\View;

/** Daily summary email and housekeeping. Modules can add sections to the digest later (deadlines, approvals). */
final class Digest
{
    public static function send(): string
    {
        if (!setting('mail.enabled', false)) {
            return 'mail disabled';
        }
        $sent = 0;
        $muted = array_map('intval', array_column(DB::all("SELECT user_id FROM notification_preferences WHERE type = 'digest.daily' AND email = 0"), 'user_id'));
        foreach (DB::all("SELECT id, name, email FROM users WHERE is_active = 1 AND deleted_at IS NULL AND email IS NOT NULL AND email <> ''") as $u) {
            if (in_array((int) $u['id'], $muted, true)) {
                continue;
            }
            $unread = DB::all('SELECT title, url, severity, created_at FROM notifications WHERE user_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT 15', [$u['id']]);
            $total = Notify::unreadCount((int) $u['id']);
            if ($total === 0) {
                continue;
            }
            Mailer::queue($u['email'], $u['name'], "Your summary — $total unread", View::render('emails/digest', [
                'name' => $u['name'], 'unread' => $unread, 'total' => $total,
            ], 'emails/layout'));
            $sent++;
        }
        return "$sent digests queued";
    }

    public static function cleanup(): string
    {
        $days = max(30, (int) setting('notifications.retention_days', 180));
        $n = DB::run('DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < NOW() - INTERVAL ? DAY', [$days])->rowCount();
        $m = DB::run('DELETE FROM mail_queue WHERE sent_at IS NOT NULL AND sent_at < NOW() - INTERVAL 30 DAY')->rowCount();
        $files = 0;
        foreach (glob(BASE_PATH . '/storage/tmp/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400) {
                @unlink($f);
                $files++;
            }
        }
        return "$n notifications, $m emails, $files temp files removed";
    }
}
