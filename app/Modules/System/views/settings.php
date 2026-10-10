<?php
use App\Core\Settings;
use App\Core\View;
use App\Modules\System\SettingsController;

$group = $groups[$active];
?>
<?= View::partial('partials/page_header', [
    'title' => 'Settings',
    'subtitle' => 'Values the system uses everywhere. Every change is recorded with who changed it and when.',
]) ?>
<div class="row g-3">
  <div class="col-lg-3">
    <nav class="panel settings-nav">
      <?php foreach ($groups as $key => $g): ?>
        <a href="<?= route('settings.index', [], ['group' => $key]) ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= icon($g['icon']) ?> <?= e($g['label']) ?></a>
      <?php endforeach; ?>
      <?php if (can('system.ip_whitelist.manage')): ?>
        <a href="<?= route('ip.index') ?>"><?= icon('world-check') ?> IP whitelist</a>
      <?php endif; ?>
      <?php if (can('lookups.view')): ?>
        <a href="<?= route('lookups.index') ?>"><?= icon('list') ?> <?= e(t('Lookups')) ?></a>
      <?php endif; ?>
      <?php if (can('system.tools')): ?>
        <a href="<?= route('jobs.index') ?>"><?= icon('clock-play') ?> <?= e(t('Scheduled jobs')) ?></a>
      <?php endif; ?>
    </nav>
  </div>
  <div class="col-lg-9">
    <form method="post" action="<?= route('settings.update', ['group' => $active]) ?>" class="panel">
      <?= csrf_field() ?>
      <div class="panel-head"><?= icon($group['icon']) ?><h2><?= e($group['label']) ?></h2></div>
      <div class="panel-body">
        <?php foreach ($group['settings'] as $key => $def):
            $field = SettingsController::field($key);
            $type = $def['type'] ?? 'string';
            $value = old($field, Settings::get($key));
            $error = error_for($field);
            $id = 'set_' . $field;
        ?>
          <div class="settings-row">
            <div>
              <label class="form-label mb-0" for="<?= e($id) ?>"><?= e($def['label'] ?? $key) ?></label>
              <div class="form-text mt-0"><code class="code"><?= e($key) ?></code><?= !empty($def['help']) ? ' · ' . e($def['help']) : '' ?></div>
            </div>
            <div>
              <?php if ($type === 'bool'): ?>
                <div class="form-check form-switch">
                  <input type="hidden" name="<?= e($field) ?>" value="0">
                  <input class="form-check-input" type="checkbox" role="switch" id="<?= e($id) ?>" name="<?= e($field) ?>" value="1"<?= $value ? ' checked' : '' ?>>
                </div>
              <?php elseif ($type === 'select'): ?>
                <select class="form-select<?= $error ? ' is-invalid' : '' ?>" id="<?= e($id) ?>" name="<?= e($field) ?>">
                  <?php foreach ($def['options'] as $ov => $ol): ?>
                    <option value="<?= e($ov) ?>"<?= (string) $ov === (string) $value ? ' selected' : '' ?>><?= e($ol) ?></option>
                  <?php endforeach; ?>
                </select>
              <?php elseif ($type === 'text' || $type === 'json'): ?>
                <textarea class="form-control<?= $type === 'json' ? ' code' : '' ?><?= $error ? ' is-invalid' : '' ?>" id="<?= e($id) ?>" name="<?= e($field) ?>" rows="<?= $type === 'json' ? 5 : 3 ?>"><?= e(is_array($value) ? json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : $value) ?></textarea>
              <?php elseif ($type === 'list'): ?>
                <textarea class="form-control code<?= $error ? ' is-invalid' : '' ?>" id="<?= e($id) ?>" name="<?= e($field) ?>" rows="3" placeholder="One per line"><?= e(implode("\n", (array) $value)) ?></textarea>
              <?php elseif ($type === 'secret'): ?>
                <input class="form-control<?= $error ? ' is-invalid' : '' ?>" type="password" id="<?= e($id) ?>" name="<?= e($field) ?>" autocomplete="new-password"
                       placeholder="<?= Settings::hasValue($key) ? '•••••••• (saved — leave empty to keep)' : 'Not set' ?>">
              <?php else: ?>
                <input class="form-control<?= $error ? ' is-invalid' : '' ?>" id="<?= e($id) ?>" name="<?= e($field) ?>"
                       type="<?= in_array($type, ['int', 'decimal'], true) ? 'number' : 'text' ?>"<?= $type === 'decimal' ? ' step="any"' : '' ?> value="<?= e($value) ?>">
              <?php endif; ?>
              <?php if ($error): ?><div class="invalid-feedback d-block"><?= e($error) ?></div><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="panel-foot">
        <div class="me-auto w-100" style="max-width: 420px"><label class="form-label" for="settings_reason"><?= e(t('Reason for the change (optional)')) ?></label>
          <input class="form-control form-control-sm" id="settings_reason" name="_reason" placeholder="<?= e(t('Saved in history')) ?>"></div>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Save <?= e(strtolower($group['label'])) ?></button>
      </div>
    </form>

    <?php if ($active === 'mail'): ?>
      <form method="post" action="<?= route('mail.test') ?>" class="mt-2 text-end"><?= csrf_field() ?>
        <button class="btn btn-light btn-sm"><?= icon('send') ?> Send a test email to <?= e(user('email') ?: 'me') ?></button>
        <div class="form-text">Uses the saved settings above — save first.</div>
      </form>
    <?php endif; ?>

    <div class="panel mt-3">
      <div class="panel-head"><?= icon('history') ?><h2>Recent changes</h2></div>
      <?php if (!$history): ?>
        <div class="empty-state"><?= icon('history') ?>No settings have been changed yet.</div>
      <?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>Setting</th><th>Old</th><th>New</th><th>By</th><th>Reason</th></tr></thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td class="text-nowrap"><?= e(fmt_date($h['created_at'], true)) ?></td>
              <td class="code"><?= e($h['setting_key']) ?></td>
              <td class="text-muted"><?= e(mb_strimwidth((string) $h['old_value'], 0, 40, '…')) ?></td>
              <td><?= e(mb_strimwidth((string) $h['new_value'], 0, 40, '…')) ?></td>
              <td><?= e($h['user_name'] ?? '—') ?></td>
              <td class="small"><?= e($h['reason'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
