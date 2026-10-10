<?php
declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;
use App\Core\HttpException;
use App\Core\Modules;
use App\Core\Request;
use App\Core\Settings;

final class SettingsController extends Controller
{
    public function index(): void
    {
        $groups = self::groups();
        $active = (string) ($_GET['group'] ?? array_key_first($groups));
        if (!isset($groups[$active])) {
            throw new HttpException(404, 'Settings group not found.');
        }
        $history = DB::all(
            'SELECT h.*, u.name AS user_name FROM settings_history h LEFT JOIN users u ON u.id = h.changed_by
              ORDER BY h.id DESC LIMIT 30'
        );
        $this->view('system::settings', [
            'title' => 'Settings',
            'groups' => $groups,
            'active' => $active,
            'history' => $history,
        ]);
    }

    public function update(string $group): void
    {
        $groups = self::groups();
        if (!isset($groups[$group])) {
            throw new HttpException(404, 'Settings group not found.');
        }

        $errors = [];
        $values = [];
        foreach ($groups[$group]['settings'] as $key => $def) {
            $field = self::field($key);
            $raw = $_POST[$field] ?? null;
            [$value, $error] = self::parse($def, $raw);
            if ($error) {
                $errors[$field] = $error;
                continue;
            }
            if (($def['type'] ?? '') === 'secret' && ($value === null || $value === '')) {
                continue; // empty secret field = keep current value
            }
            $values[$key] = $value;
        }

        if (isset($values['security.ip_whitelist_enabled']) && $values['security.ip_whitelist_enabled']) {
            if (!Auth::user()['ip_exempt'] && !self::ipWhitelisted(Request::ip())) {
                $errors[self::field('security.ip_whitelist_enabled')] = 'Your current IP (' . Request::ip() . ') is not in the whitelist, so enabling this would lock you out. Add it first.';
            }
        }

        if ($errors) {
            Flash::withInput($_POST, $errors);
            Flash::set('danger', 'Some settings are invalid. Nothing was saved.');
            $this->redirect(route('settings.index', [], ['group' => $group]));
        }

        $reason = trim((string) ($_POST['_reason'] ?? '')) ?: null;
        DB::transaction(function () use ($values, $reason) {
            foreach ($values as $key => $value) {
                Settings::set($key, $value, $reason);
            }
        });
        Flash::set('success', $groups[$group]['label'] . ' settings saved.');
        $this->redirect(route('settings.index', [], ['group' => $group]));
    }

    /** Groups (from manifests' 'setting_groups') with their settings attached, in a stable order. */
    public static function groups(): array
    {
        $meta = Modules::collect('setting_groups');
        $groups = [];
        foreach (Settings::definitions() as $key => $def) {
            $g = $def['group'] ?? 'other';
            $groups[$g] ??= ['label' => $meta[$g]['label'] ?? ucfirst(str_replace('_', ' ', $g)), 'icon' => $meta[$g]['icon'] ?? 'settings', 'settings' => []];
            $groups[$g]['settings'][$key] = $def;
        }
        $order = array_keys($meta);
        uksort($groups, function ($a, $b) use ($order) {
            $ia = array_search($a, $order, true);
            $ib = array_search($b, $order, true);
            return ($ia === false ? 999 : $ia) <=> ($ib === false ? 999 : $ib);
        });
        return $groups;
    }

    /** Form field name for a setting key (dots aren't safe in PHP POST keys). */
    public static function field(string $key): string
    {
        return 's_' . str_replace('.', '__', $key);
    }

    /** @return array{0: mixed, 1: ?string} [value, error] */
    private static function parse(array $def, mixed $raw): array
    {
        $type = $def['type'] ?? 'string';
        $label = $def['label'] ?? 'Value';
        $raw = is_string($raw) ? trim($raw) : $raw;

        switch ($type) {
            case 'bool':
                return [$raw === '1', null];
            case 'int':
                if ($raw === '' || $raw === null || filter_var($raw, FILTER_VALIDATE_INT) === false) {
                    return [null, "$label must be a whole number."];
                }
                if (isset($def['min']) && (int) $raw < $def['min']) {
                    return [null, "$label must be at least {$def['min']}."];
                }
                return [(string) (int) $raw, null];
            case 'decimal':
                return is_numeric($raw) ? [(string) (float) $raw, null] : [null, "$label must be a number."];
            case 'select':
                return array_key_exists((string) $raw, $def['options'] ?? []) ? [(string) $raw, null] : [null, "$label has an invalid value."];
            case 'list':
                $items = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $raw)), fn ($v) => $v !== ''));
                return [$items, null];
            case 'json':
                if ($raw === '' || $raw === null) {
                    return ['[]', null];
                }
                json_decode((string) $raw);
                return json_last_error() === JSON_ERROR_NONE ? [(string) $raw, null] : [null, "$label must be valid JSON."];
            default:
                $max = $type === 'text' ? 2000 : 500;
                return mb_strlen((string) $raw) <= $max ? [(string) $raw, null] : [null, "$label is too long."];
        }
    }

    private static function ipWhitelisted(string $ip): bool
    {
        $ranges = array_column(DB::all('SELECT cidr FROM ip_whitelist WHERE is_active = 1'), 'cidr');
        return \App\Core\IpRange::inAny($ranges, $ip);
    }
}
