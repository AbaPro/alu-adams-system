<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Document numbers from editable format templates (Settings → Numbering).
 * Tokens: {yyyy} {yy} {mm} {dd} {project} {zone} {zone_compact} {item} {seq} {seq:4} (zero-padded) and any key
 * passed in $context. The sequence restarts whenever the resolved prefix changes, so "{project}/{yy}/{seq}"
 * counts per project per year and "PO-{yyyy}-{seq:4}" counts per year.
 *
 *   Numbering::next('mto', ['project' => 46])           // 46/26/7
 *   Numbering::next('wo_al', ['zone' => 'CL10-B02'])    // CL10-B02-AL-01
 * Formats are declared by modules as settings 'numbering.<key>' (type string) with their default.
 */
final class Numbering
{
    public static function next(string $key, array $context = []): string
    {
        $format = (string) setting("numbering.$key", '');
        if ($format === '' || !str_contains($format, '{seq')) {
            throw new \RuntimeException("Numbering format for [$key] is missing or has no {seq} token.");
        }
        $resolved = self::resolveTokens($format, $context);
        $scope = mb_substr(preg_replace('/\{seq(?::\d+)?\}/', '#', $resolved), 0, 120);

        $value = DB::transaction(function () use ($key, $scope) {
            DB::run('INSERT IGNORE INTO number_sequences (seq_key, scope, last_value) VALUES (?, ?, 0)', [$key, $scope]);
            $current = (int) DB::value('SELECT last_value FROM number_sequences WHERE seq_key = ? AND scope = ? FOR UPDATE', [$key, $scope]);
            $next = $current + 1;
            DB::run('UPDATE number_sequences SET last_value = ? WHERE seq_key = ? AND scope = ?', [$next, $key, $scope]);
            return $next;
        });

        return preg_replace_callback('/\{seq(?::(\d+))?\}/', fn ($m) => str_pad((string) $value, (int) ($m[1] ?? 0), '0', STR_PAD_LEFT), $resolved);
    }

    /** What the next number would look like, without consuming it. */
    public static function preview(string $key, array $context = []): string
    {
        $format = (string) setting("numbering.$key", '');
        $resolved = self::resolveTokens($format, $context);
        $scope = mb_substr(preg_replace('/\{seq(?::\d+)?\}/', '#', $resolved), 0, 120);
        $current = (int) DB::value('SELECT last_value FROM number_sequences WHERE seq_key = ? AND scope = ?', [$key, $scope]);
        return preg_replace_callback('/\{seq(?::(\d+))?\}/', fn ($m) => str_pad((string) ($current + 1), (int) ($m[1] ?? 0), '0', STR_PAD_LEFT), $resolved);
    }

    private static function resolveTokens(string $format, array $context): string
    {
        $context += [
            'yyyy' => date('Y'),
            'yy' => date('y'),
            'mm' => date('m'),
            'dd' => date('d'),
        ];
        if (isset($context['zone']) && !isset($context['zone_compact'])) {
            $context['zone_compact'] = preg_replace('/[^A-Za-z0-9]/', '', (string) $context['zone']);
        }
        return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($context) {
            if ($m[1] === 'seq') {
                return $m[0];
            }
            if (!array_key_exists($m[1], $context)) {
                throw new \InvalidArgumentException("Numbering token {{$m[1]}} needs a value.");
            }
            return (string) $context[$m[1]];
        }, $format);
    }
}
