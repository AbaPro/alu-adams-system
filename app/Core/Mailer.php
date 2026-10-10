<?php
declare(strict_types=1);

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;

/** Emails go into mail_queue and are sent by cron (bin/cron.php → mail:send), so pages never wait on SMTP. */
final class Mailer
{
    public static function queue(string $toEmail, ?string $toName, string $subject, string $html, ?string $sendAfter = null): int
    {
        return DB::insert('mail_queue', [
            'to_email' => $toEmail,
            'to_name' => $toName,
            'subject' => mb_substr($subject, 0, 255),
            'html' => $html,
            'send_after' => $sendAfter ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** Send up to $limit due emails. Failures retry with backoff (5, 15, 45 … min), max 6 attempts. */
    public static function sendQueued(int $limit = 50): array
    {
        if (!setting('mail.enabled', false)) {
            return ['sent' => 0, 'failed' => 0, 'skipped' => 'mail disabled'];
        }
        $rows = DB::all(
            'SELECT * FROM mail_queue WHERE sent_at IS NULL AND attempts < 6 AND send_after <= NOW() ORDER BY id LIMIT ' . (int) $limit
        );
        $sent = $failed = 0;
        foreach ($rows as $row) {
            try {
                self::sendNow($row['to_email'], $row['to_name'], $row['subject'], $row['html']);
                DB::update('mail_queue', ['sent_at' => date('Y-m-d H:i:s'), 'attempts' => $row['attempts'] + 1, 'last_error' => null], 'id = ?', [$row['id']]);
                $sent++;
            } catch (\Throwable $e) {
                $attempts = (int) $row['attempts'] + 1;
                DB::update('mail_queue', [
                    'attempts' => $attempts,
                    'last_error' => mb_substr($e->getMessage(), 0, 1000),
                    'send_after' => date('Y-m-d H:i:s', time() + 300 * (3 ** ($attempts - 1))),
                ], 'id = ?', [$row['id']]);
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    public static function sendNow(string $toEmail, ?string $toName, string $subject, string $html): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) setting('mail.host', '');
        $mail->Port = (int) setting('mail.port', 587);
        $encryption = (string) setting('mail.encryption', 'tls');
        $mail->SMTPSecure = $encryption === 'none' ? '' : $encryption;
        $mail->SMTPAutoTLS = $encryption !== 'none';
        $username = (string) setting('mail.username', '');
        if ($username !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = (string) setting('mail.password', '');
        }
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string) setting('mail.from_address', 'no-reply@localhost'), (string) setting('mail.from_name', setting('company.name', 'ALU ADAMS')));
        $mail->addAddress($toEmail, (string) $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>/i', "\n", $html))));
        $mail->send();
    }
}
