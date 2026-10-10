<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Condition-based alarms (docs/06-ALERTS-DEADLINES.md).
 * Modules declare rules in their manifest:
 *   'alarms' => ['cheque_due' => ['label' => 'Cheque due', 'check' => fn () => [ [key, title, severity, recipients, url, entity_type, entity_id, body], … ]]]
 * Each returned item is one active condition. A condition notifies its recipients once (deduplicated by key);
 * when it is no longer returned, the alarm resolves itself.
 */
final class Alarms
{
    /** Evaluate every rule. Returns per-rule counts. */
    public static function scan(): array
    {
        $report = [];
        foreach (Modules::collect('alarms') as $rule => $def) {
            try {
                $items = ($def['check'])();
                [$raised, $resolved] = self::sync($rule, $items);
                $report[$rule] = "active " . count($items) . ", new $raised, resolved $resolved";
            } catch (\Throwable $e) {
                Log::error("Alarm rule [$rule] failed", ['error' => $e->getMessage()]);
                $report[$rule] = 'error: ' . $e->getMessage();
            }
        }
        return $report;
    }

    /** @return array{0:int,1:int} [raised, resolved] */
    public static function sync(string $rule, array $items): array
    {
        $raised = 0;
        $activeKeys = [];
        foreach ($items as $item) {
            $key = $rule . ':' . $item['key'];
            $activeKeys[] = $key;
            $existing = DB::one('SELECT id, resolved_at FROM alarms WHERE dedupe_key = ?', [$key]);
            $severity = $item['severity'] ?? 'warning';

            if ($existing && $existing['resolved_at'] === null) {
                DB::update('alarms', ['last_raised_at' => date('Y-m-d H:i:s'), 'severity' => $severity, 'title' => mb_substr($item['title'], 0, 255)], 'id = ?', [$existing['id']]);
                continue;
            }
            if ($existing) {
                DB::update('alarms', [
                    'resolved_at' => null, 'acknowledged_at' => null, 'acknowledged_by' => null, 'escalation_level' => 0,
                    'first_raised_at' => date('Y-m-d H:i:s'), 'last_raised_at' => date('Y-m-d H:i:s'),
                    'severity' => $severity, 'title' => mb_substr($item['title'], 0, 255), 'url' => $item['url'] ?? null,
                ], 'id = ?', [$existing['id']]);
            } else {
                DB::insert('alarms', [
                    'rule_key' => $rule,
                    'dedupe_key' => $key,
                    'entity_type' => $item['entity_type'] ?? null,
                    'entity_id' => $item['entity_id'] ?? null,
                    'severity' => $severity,
                    'title' => mb_substr($item['title'], 0, 255),
                    'url' => $item['url'] ?? null,
                ]);
            }
            Notify::users($item['recipients'] ?? [], 'alarm.' . $rule, $item['title'], [
                'severity' => $severity,
                'body' => $item['body'] ?? null,
                'url' => $item['url'] ?? null,
                'entity_type' => $item['entity_type'] ?? null,
                'entity_id' => $item['entity_id'] ?? null,
            ]);
            $raised++;
        }

        $params = [$rule];
        $sql = 'UPDATE alarms SET resolved_at = NOW() WHERE rule_key = ? AND resolved_at IS NULL';
        if ($activeKeys) {
            $sql .= ' AND dedupe_key NOT IN (' . implode(',', array_fill(0, count($activeKeys), '?')) . ')';
            $params = [...$params, ...$activeKeys];
        }
        $resolved = DB::run($sql, $params)->rowCount();
        return [$raised, $resolved];
    }

    /** Critical alarms not acknowledged within the configured hours are escalated (once per level, max 3). */
    public static function escalate(): int
    {
        $hours = max(1, (int) setting('alarms.escalate_after_hours', 4));
        $rows = DB::all(
            "SELECT * FROM alarms WHERE resolved_at IS NULL AND acknowledged_at IS NULL AND severity = 'critical'
               AND escalation_level < 3 AND first_raised_at < NOW() - INTERVAL (? * (escalation_level + 1)) HOUR",
            [$hours]
        );
        foreach ($rows as $a) {
            DB::update('alarms', ['escalation_level' => (int) $a['escalation_level'] + 1], 'id = ?', [$a['id']]);
            Notify::permission('alarms.receive_escalations', 'alarm.escalated', 'Escalated: ' . $a['title'], [
                'severity' => 'critical',
                'body' => 'Not acknowledged for ' . ($hours * ((int) $a['escalation_level'] + 1)) . ' hours.',
                'url' => $a['url'] ?: route('alarms.index'),
            ]);
        }
        return count($rows);
    }
}
