<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Mandatory reasons for sensitive actions (edit after approval, serial changes, late actions, adjustments).
 * Front end: add data-justify="Question to ask" to a <form>; the shared modal collects the reason as `_reason`.
 * Back end: $reason = Justification::require();  then pass it to Audit::updated(..., $reason).
 */
final class Justification
{
    public static function require(string $field = '_reason'): string
    {
        $reason = trim((string) ($_POST[$field] ?? ''));
        $min = (int) setting('justification.min_length', 15);
        if (mb_strlen($reason) < $min) {
            throw new HttpException(400, "A justification of at least $min characters is required.");
        }
        return mb_substr($reason, 0, 1000);
    }
}
