<?php
use App\Core\Alarms;
use App\Core\DB;
use App\Core\Mailer;
use App\Core\Notify;

return [
    'key' => 'notifications',
    'name' => 'Notifications & alarms',
    'order' => 850,
    'menu' => [
        ['group' => 'admin', 'label' => 'Alarms', 'icon' => 'alarm', 'route' => 'alarms.index', 'permission' => 'alarms.view', 'order' => 6],
        ['group' => 'admin', 'label' => 'Scheduled jobs', 'icon' => 'clock-play', 'route' => 'jobs.index', 'permission' => 'system.tools', 'parent_routes' => ['settings.index', 'alarms.index'], 'order' => 20],
    ],
    'permissions' => [
        'alarms.view' => ['View all alarms', 'roles' => ['system_admin']],
        'alarms.acknowledge' => ['Acknowledge alarms', 'roles' => ['system_admin']],
        'alarms.receive_escalations' => ['Receive escalated alarms'],
    ],
    'routes' => [
        ['GET',  '/notifications',                 'NotificationController@index',       'auth', 'notifications.index'],
        ['GET',  '/notifications/unread-count',    'NotificationController@unreadCount', 'auth', 'notifications.count'],
        ['GET',  '/notifications/{id}/open',       'NotificationController@open',        'auth', 'notifications.open'],
        ['POST', '/notifications/read-all',        'NotificationController@readAll',     'auth', 'notifications.read_all'],
        ['GET',  '/account/notifications',         'NotificationController@preferences', 'auth', 'notifications.preferences'],
        ['POST', '/account/notifications',         'NotificationController@savePreferences', 'auth'],
        ['GET',  '/alarms',                        'AlarmController@index',       'alarms.view',        'alarms.index'],
        ['POST', '/alarms/{id}/acknowledge',       'AlarmController@acknowledge', 'alarms.acknowledge', 'alarms.acknowledge'],
        ['GET',  '/system/jobs',                   'AlarmController@jobs',        'system.tools',       'jobs.index'],
        ['POST', '/system/jobs/run',               'AlarmController@runJob',      'system.tools',       'jobs.run'],
        ['POST', '/system/mail/test',              'AlarmController@testMail',    'system.settings.manage', 'mail.test'],
    ],
    'notification_types' => [
        'alarm.security_ip_blocked' => ['label' => 'Blocked sign-in from unknown network', 'email' => true],
        'alarm.security_brute_force' => ['label' => 'Repeated failed sign-ins', 'email' => true],
        'alarm.escalated' => ['label' => 'Escalated alarms', 'email' => true],
        'digest.daily' => ['label' => 'Daily summary email', 'email' => true],
    ],
    'setting_groups' => [
        'mail' => ['label' => 'Email', 'icon' => 'mail'],
        'alarms' => ['label' => 'Alarms & notifications', 'icon' => 'bell'],
    ],
    'settings' => [
        'mail.enabled' => ['group' => 'mail', 'type' => 'bool', 'default' => false, 'label' => 'Send emails'],
        'mail.host' => ['group' => 'mail', 'type' => 'string', 'default' => env('MAIL_HOST', ''), 'label' => 'SMTP host'],
        'mail.port' => ['group' => 'mail', 'type' => 'int', 'default' => (int) env('MAIL_PORT', '587'), 'min' => 1, 'label' => 'SMTP port'],
        'mail.encryption' => ['group' => 'mail', 'type' => 'select', 'default' => env('MAIL_HOST') === 'mailpit' ? 'none' : 'tls', 'label' => 'Encryption',
            'options' => ['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None']],
        'mail.username' => ['group' => 'mail', 'type' => 'string', 'default' => '', 'label' => 'SMTP username'],
        'mail.password' => ['group' => 'mail', 'type' => 'secret', 'default' => '', 'label' => 'SMTP password'],
        'mail.from_address' => ['group' => 'mail', 'type' => 'string', 'default' => 'no-reply@aluadams.local', 'label' => 'From address'],
        'mail.from_name' => ['group' => 'mail', 'type' => 'string', 'default' => 'ALU ADAMS System', 'label' => 'From name'],
        'alarms.escalate_after_hours' => ['group' => 'alarms', 'type' => 'int', 'default' => 4, 'min' => 1, 'label' => 'Escalate unacknowledged critical alarms after (hours)'],
        'alarms.brute_force_threshold' => ['group' => 'alarms', 'type' => 'int', 'default' => 10, 'min' => 3, 'label' => 'Failed sign-ins from one IP within 15 minutes that raise an alarm'],
        'notifications.digest_time' => ['group' => 'alarms', 'type' => 'string', 'default' => '07:00', 'label' => 'Daily summary email time (HH:MM)'],
        'notifications.retention_days' => ['group' => 'alarms', 'type' => 'int', 'default' => 180, 'min' => 30, 'label' => 'Delete read notifications after (days)'],
    ],
    'alarms' => [
        // A29: sign-in attempts rejected by the IP whitelist in the last hour.
        'security_ip_blocked' => [
            'label' => 'Blocked sign-in from unknown network',
            'check' => function () {
                $rows = DB::all("SELECT ip, COUNT(*) AS n, MAX(created_at) AS last_at FROM login_attempts
                                  WHERE reason = 'ip_blocked' AND created_at > NOW() - INTERVAL 1 HOUR GROUP BY ip");
                $to = Notify::usersWithPermission('system.ip_whitelist.manage');
                return array_map(fn ($r) => [
                    'key' => $r['ip'] . ':' . date('YmdH'),
                    'title' => "Sign-in blocked from {$r['ip']} ({$r['n']}×)",
                    'body' => 'Someone tried to sign in from a network that is not whitelisted. If this is a new office line, add it to the IP whitelist.',
                    'severity' => 'warning',
                    'recipients' => $to,
                    'url' => route('ip.index'),
                ], $rows);
            },
        ],
        // A29: brute force — many failed sign-ins from one IP in 15 minutes.
        'security_brute_force' => [
            'label' => 'Repeated failed sign-ins',
            'check' => function () {
                $threshold = (int) setting('alarms.brute_force_threshold', 10);
                $rows = DB::all("SELECT ip, COUNT(*) AS n FROM login_attempts WHERE success = 0 AND created_at > NOW() - INTERVAL 15 MINUTE
                                 GROUP BY ip HAVING n >= ?", [$threshold]);
                $to = Notify::usersWithPermission('system.ip_whitelist.manage');
                return array_map(fn ($r) => [
                    'key' => $r['ip'],
                    'title' => "{$r['n']} failed sign-ins from {$r['ip']} in 15 minutes",
                    'body' => 'Possible password guessing. Accounts lock automatically; check the audit log.',
                    'severity' => 'critical',
                    'recipients' => $to,
                    'url' => route('audit.index', [], ['f' => ['action' => ['login']]]),
                ], $rows);
            },
        ],
    ],
    'cron' => [
        'alarms:scan' => ['every' => 15, 'label' => 'Check alarm conditions', 'run' => fn () => Alarms::scan()],
        'alarms:escalate' => ['every' => 60, 'label' => 'Escalate unacknowledged critical alarms', 'run' => fn () => Alarms::escalate() . ' escalated'],
        'digest:daily' => ['at' => '07:00', 'at_setting' => 'notifications.digest_time', 'label' => 'Daily summary email', 'run' => fn () => \App\Modules\Notifications\Digest::send()],
        // Last, so emails created by the jobs above go out in the same run.
        'mail:send' => ['every' => 5, 'label' => 'Send queued emails', 'run' => fn () => Mailer::sendQueued()],
        'cleanup:daily' => ['at' => '03:00', 'label' => 'Clean old notifications, sent emails and temp files', 'run' => fn () => \App\Modules\Notifications\Digest::cleanup()],
    ],
];
