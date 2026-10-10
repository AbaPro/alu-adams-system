<?php
declare(strict_types=1);

namespace App\Core;

/**
 * In-app notifications + email queue.
 *   Notify::users([3, 7], 'approval.pending', 'PO-2026-0107 needs your approval', [...])
 *   Notify::permission('finance.approve', 'safe.low_balance', 'Factory safe below minimum', [...])
 * Notification types are declared in manifests ('notification_types') with a default email behaviour.
 * Users can mute in-app/email per type; critical notifications always reach both.
 */
final class Notify
{
    /**
     * @param array $opts body, url, severity (info|warning|critical), entity_type, entity_id
     * @return int number of notifications created
     */
    public static function users(array $userIds, string $type, string $title, array $opts = []): int
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (!$userIds) {
            return 0;
        }
        $severity = $opts['severity'] ?? 'info';
        $typeDef = Modules::collect('notification_types')[$type] ?? [];
        $emailDefault = $typeDef['email'] ?? ($severity !== 'info');

        $in = implode(',', array_fill(0, count($userIds), '?'));
        $users = DB::all("SELECT id, name, email FROM users WHERE id IN ($in) AND is_active = 1 AND deleted_at IS NULL", $userIds);
        $prefs = [];
        foreach (DB::all("SELECT user_id, in_app, email FROM notification_preferences WHERE type = ? AND user_id IN ($in)", [$type, ...$userIds]) as $p) {
            $prefs[(int) $p['user_id']] = $p;
        }

        $count = 0;
        foreach ($users as $u) {
            $pref = $prefs[(int) $u['id']] ?? null;
            $inApp = $severity === 'critical' || !$pref || $pref['in_app'];
            $email = $severity === 'critical' || ($pref ? (bool) $pref['email'] : $emailDefault);
            if (!$inApp && !$email) {
                continue;
            }
            $id = DB::insert('notifications', [
                'user_id' => $u['id'],
                'type' => $type,
                'severity' => $severity,
                'title' => mb_substr($title, 0, 255),
                'body' => isset($opts['body']) ? mb_substr((string) $opts['body'], 0, 1000) : null,
                'url' => $opts['url'] ?? null,
                'entity_type' => $opts['entity_type'] ?? null,
                'entity_id' => $opts['entity_id'] ?? null,
                // Email-only preference: store as already read so the bell stays quiet.
                'read_at' => $inApp ? null : date('Y-m-d H:i:s'),
            ]);
            if ($email && $u['email'] && setting('mail.enabled', false)) {
                Mailer::queue($u['email'], $u['name'], $title, View::render('emails/notification', [
                    'name' => $u['name'],
                    'title' => $title,
                    'body' => $opts['body'] ?? null,
                    'url' => isset($opts['url']) ? self::absoluteUrl($opts['url']) : null,
                    'severity' => $severity,
                ], 'emails/layout'));
                DB::update('notifications', ['emailed_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
            }
            $count++;
        }
        return $count;
    }

    public static function permission(string $permissionKey, string $type, string $title, array $opts = []): int
    {
        return self::users(self::usersWithPermission($permissionKey), $type, $title, $opts);
    }

    public static function roles(array $roleSlugs, string $type, string $title, array $opts = []): int
    {
        if (!$roleSlugs) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($roleSlugs), '?'));
        $ids = array_column(DB::all(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug IN ($in) AND u.is_active = 1 AND u.deleted_at IS NULL",
            $roleSlugs
        ), 'id');
        return self::users($ids, $type, $title, $opts);
    }

    /** Active users who hold a permission through their role, a non-expired grant, or a full-access role. */
    public static function usersWithPermission(string $key): array
    {
        return array_map('intval', array_column(DB::all(
            "SELECT DISTINCT u.id FROM users u
               JOIN roles r ON r.id = u.role_id
              WHERE u.is_active = 1 AND u.deleted_at IS NULL
                AND NOT EXISTS (SELECT 1 FROM user_permissions d JOIN permissions pd ON pd.id = d.permission_id
                                 WHERE d.user_id = u.id AND pd.`key` = ? AND d.effect = 'deny' AND (d.expires_at IS NULL OR d.expires_at > NOW()))
                AND (r.is_super = 1
                     OR EXISTS (SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = u.role_id AND p.`key` = ?)
                     OR EXISTS (SELECT 1 FROM user_permissions g JOIN permissions pg ON pg.id = g.permission_id
                                 WHERE g.user_id = u.id AND pg.`key` = ? AND g.effect = 'grant' AND (g.expires_at IS NULL OR g.expires_at > NOW())))",
            [$key, $key, $key]
        ), 'id'));
    }

    public static function unreadCount(int $userId): int
    {
        return (int) DB::value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$userId]);
    }

    public static function absoluteUrl(string $url): string
    {
        if (preg_match('#^https?://#', $url)) {
            return $url;
        }
        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', (string) Env::get('APP_URL', ''));
        return $origin . $url;
    }
}
