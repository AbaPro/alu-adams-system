<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Bootstrap form fields with old-input + validation-error handling built in.
 * <?= Form::input('name', 'Name', $vendor['name'] ?? null, ['required' => true]) ?>
 */
final class Form
{
    public static function input(string $name, string $label, mixed $value = null, array $opts = []): string
    {
        $type = $opts['type'] ?? 'text';
        $value = old($name, $value);
        $attrs = self::attrs($name, $opts, ['type' => $type, 'value' => $type === 'password' ? null : $value]);
        $control = '<input ' . $attrs . '>';
        if (!empty($opts['prefix']) || !empty($opts['suffix'])) {
            $control = '<div class="input-group">'
                . (!empty($opts['prefix']) ? '<span class="input-group-text">' . e($opts['prefix']) . '</span>' : '')
                . $control
                . (!empty($opts['suffix']) ? '<span class="input-group-text">' . e($opts['suffix']) . '</span>' : '')
                . '</div>';
        }
        return self::wrap($name, $label, $control, $opts);
    }

    public static function textarea(string $name, string $label, mixed $value = null, array $opts = []): string
    {
        $value = old($name, $value);
        $opts['rows'] ??= 3;
        $control = '<textarea ' . self::attrs($name, $opts) . '>' . e($value) . '</textarea>';
        return self::wrap($name, $label, $control, $opts);
    }

    /** $options: [value => label]. Set 'multiple' => true for multi-select (name gets []). */
    public static function select(string $name, string $label, array $options, mixed $selected = null, array $opts = []): string
    {
        $selected = old($name, $selected);
        $selected = array_map('strval', is_array($selected) ? $selected : [$selected]);
        $html = '';
        if (!array_key_exists('placeholder', $opts) || $opts['placeholder'] !== false) {
            $html .= '<option value="">' . e($opts['placeholder'] ?? '— Select —') . '</option>';
        }
        foreach ($options as $value => $text) {
            $isSel = in_array((string) $value, $selected, true) ? ' selected' : '';
            $html .= '<option value="' . e($value) . '"' . $isSel . '>' . e($text) . '</option>';
        }
        $control = '<select ' . self::attrs($name, $opts, [], 'form-select') . '>' . $html . '</select>';
        return self::wrap($name, $label, $control, $opts);
    }

    public static function checkbox(string $name, string $label, bool $checked = false, array $opts = []): string
    {
        $old = $GLOBALS['_old'] ?? [];
        if ($old) {
            $checked = !empty($old[$name]);
        }
        $id = $opts['id'] ?? 'f_' . preg_replace('/\W/', '_', $name);
        $help = !empty($opts['help']) ? '<div class="form-text">' . e($opts['help']) . '</div>' : '';
        return '<div class="form-check form-switch mb-3">'
            . '<input type="hidden" name="' . e($name) . '" value="0">'
            . '<input class="form-check-input" type="checkbox" role="switch" id="' . e($id) . '" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . (!empty($opts['disabled']) ? ' disabled' : '') . '>'
            . '<label class="form-check-label" for="' . e($id) . '">' . e($label) . '</label>' . $help
            . '</div>';
    }

    private static function attrs(string $name, array $opts, array $extra = [], string $baseClass = 'form-control'): string
    {
        $id = $opts['id'] ?? 'f_' . preg_replace('/\W/', '_', $name);
        $isMultiple = !empty($opts['multiple']);
        $attrs = [
            'id' => $id,
            'name' => $name . ($isMultiple ? '[]' : ''),
            'class' => trim($baseClass . ' ' . ($opts['class'] ?? '') . (error_for($name) ? ' is-invalid' : '')),
        ] + $extra;
        foreach (['placeholder', 'step', 'min', 'max', 'maxlength', 'rows', 'autocomplete', 'inputmode', 'pattern', 'accept'] as $key) {
            if (isset($opts[$key]) && $opts[$key] !== false) {
                $attrs[$key] = $opts[$key];
            }
        }
        foreach ($opts['data'] ?? [] as $k => $v) {
            $attrs['data-' . $k] = $v;
        }
        $out = [];
        foreach ($attrs as $k => $v) {
            if ($v !== null) {
                $out[] = $k . '="' . e($v) . '"';
            }
        }
        foreach (['required', 'readonly', 'disabled', 'autofocus', 'multiple'] as $flag) {
            if (!empty($opts[$flag])) {
                $out[] = $flag;
            }
        }
        return implode(' ', array_unique($out));
    }

    private static function wrap(string $name, string $label, string $control, array $opts): string
    {
        $id = $opts['id'] ?? 'f_' . preg_replace('/\W/', '_', $name);
        $required = !empty($opts['required']) ? ' <span class="text-danger" aria-hidden="true">*</span>' : '';
        $error = error_for($name);
        $help = !empty($opts['help']) ? '<div class="form-text">' . e($opts['help']) . '</div>' : '';
        return '<div class="mb-3 ' . e($opts['wrap_class'] ?? '') . '">'
            . ($label !== '' ? '<label class="form-label" for="' . e($id) . '">' . e($label) . $required . '</label>' : '')
            . $control
            . ($error ? '<div class="invalid-feedback d-block">' . e($error) . '</div>' : '')
            . $help
            . '</div>';
    }
}
