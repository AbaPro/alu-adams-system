<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Small rule-based validator.
 * Rules (pipe-separated): required, nullable, string, int, numeric, decimal, bool, email, date, max:n, min:n (length),
 * min_value:n, max_value:n,
 * between:a,b, in:a,b,c, regex:/…/, confirmed, unique:table,column[,ignoreId], exists:table,column, ip_or_cidr,
 * array, phone.
 * Returns [cleanData, errors]. Clean data contains only fields that have rules; empty strings become null.
 */
final class Validator
{
    public static function make(array $data, array $rules, array $labels = []): array
    {
        $clean = [];
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $fieldRules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $label = $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
            $isEmpty = $value === null || $value === '' || $value === [];

            if (in_array('bool', $fieldRules, true)) {
                $clean[$field] = in_array($value, ['1', 1, true, 'on', 'yes'], true) ? 1 : 0;
                continue;
            }

            if ($isEmpty) {
                if (in_array('required', $fieldRules, true)) {
                    $errors[$field] = "$label is required.";
                }
                $clean[$field] = in_array('array', $fieldRules, true) ? [] : null;
                continue;
            }

            foreach ($fieldRules as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = self::check($name, $arg, $value, $label, $data, $field);
                if ($error !== null) {
                    $errors[$field] = $error;
                    break;
                }
            }

            if (!isset($errors[$field])) {
                if (in_array('int', $fieldRules, true)) {
                    $value = (int) $value;
                } elseif (in_array('numeric', $fieldRules, true) || in_array('decimal', $fieldRules, true)) {
                    $value = self::normalizeNumber((string) $value);
                }
                $clean[$field] = $value;
            }
        }

        return [$clean, $errors];
    }

    /** Accept Arabic-Indic digits and thousands separators, return a plain numeric string. */
    public static function normalizeNumber(string $value): string
    {
        $value = strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '', ',' => '']);
        return trim($value);
    }

    private static function check(string $rule, ?string $arg, mixed $value, string $label, array $data, string $field): ?string
    {
        switch ($rule) {
            case 'required':
            case 'nullable':
            case 'array':
                return null;
            case 'string':
                return is_string($value) ? null : "$label must be text.";
            case 'int':
                return filter_var(self::normalizeNumber((string) $value), FILTER_VALIDATE_INT) !== false ? null : "$label must be a whole number.";
            case 'numeric':
            case 'decimal':
                return is_numeric(self::normalizeNumber((string) $value)) ? null : "$label must be a number.";
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : "$label must be a valid email address.";
            case 'phone':
                return preg_match('/^[+0-9 ()\-]{6,20}$/', (string) $value) ? null : "$label must be a valid phone number.";
            case 'date':
                $d = \DateTime::createFromFormat('Y-m-d', (string) $value);
                return $d && $d->format('Y-m-d') === $value ? null : "$label must be a valid date.";
            case 'max':
                return mb_strlen((string) $value) <= (int) $arg ? null : "$label may not be longer than $arg characters.";
            case 'min':
                return mb_strlen((string) $value) >= (int) $arg ? null : "$label must be at least $arg characters.";
            case 'min_value':
                return (float) self::normalizeNumber((string) $value) >= (float) $arg ? null : "$label must be at least $arg.";
            case 'max_value':
                return (float) self::normalizeNumber((string) $value) <= (float) $arg ? null : "$label may not be greater than $arg.";
            case 'between':
                [$lo, $hi] = explode(',', (string) $arg);
                $n = (float) self::normalizeNumber((string) $value);
                return $n >= (float) $lo && $n <= (float) $hi ? null : "$label must be between $lo and $hi.";
            case 'in':
                $values = is_array($value) ? $value : [$value];
                $allowed = explode(',', (string) $arg);
                return array_diff(array_map('strval', $values), $allowed) ? "$label has an invalid value." : null;
            case 'regex':
                return preg_match((string) $arg, (string) $value) ? null : "$label has an invalid format.";
            case 'confirmed':
                return ($data[$field . '_confirmation'] ?? null) === $value ? null : "$label confirmation does not match.";
            case 'unique':
                [$table, $column, $ignore] = array_pad(explode(',', (string) $arg), 3, null);
                $sql = "SELECT COUNT(*) FROM `$table` WHERE `$column` = ?";
                $params = [$value];
                if (DB::value("SHOW COLUMNS FROM `$table` LIKE 'deleted_at'")) {
                    $sql .= ' AND deleted_at IS NULL';
                }
                if ($ignore) {
                    $sql .= ' AND id <> ?';
                    $params[] = (int) $ignore;
                }
                return (int) DB::value($sql, $params) === 0 ? null : "$label is already taken.";
            case 'exists':
                [$table, $column] = array_pad(explode(',', (string) $arg), 2, 'id');
                $values = is_array($value) ? $value : [$value];
                foreach ($values as $v) {
                    if (!DB::value("SELECT 1 FROM `$table` WHERE `$column` = ? LIMIT 1", [$v])) {
                        return "Selected $label is invalid.";
                    }
                }
                return null;
            case 'ip_or_cidr':
                return IpRange::isValid((string) $value) ? null : "$label must be an IP address or CIDR range.";
            default:
                throw new \InvalidArgumentException("Unknown validation rule [$rule]");
        }
    }
}
