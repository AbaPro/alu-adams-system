<?php
use App\Core\Form;
foreach ($fields as $key => $field) {
    $value = $record[$key] ?? $field['default'] ?? null;
    $opts = ['required' => str_contains($field['rules'], 'required')];
    foreach (['type', 'min', 'max', 'step', 'help', 'readonly'] as $option) {
        if (isset($field[$option])) { $opts[$option] = $option === 'help' ? t($field[$option]) : $field[$option]; }
    }
    if (preg_match('/max:(\d+)/', $field['rules'], $match)) { $opts['maxlength'] = (int) $match[1]; }
    echo '<div class="col-md-6"' . (!empty($field['when']) ? ' data-field-when="' . e(json_encode($field['when'], JSON_THROW_ON_ERROR)) . '"' : '') . '>';
    if ($field['rules'] === 'bool') { echo Form::checkbox($key, t($field['label']), (bool) $value); }
    elseif (isset($field['options'])) { echo Form::select($key, t($field['label']), array_map('t', $field['options']), $value, $opts + ['class' => 'js-select']); }
    elseif (!empty($field['textarea'])) { echo Form::textarea($key, t($field['label']), $value, $opts); }
    else { echo Form::input($key, t($field['label']), $value, $opts); }
    echo '</div>';
}
