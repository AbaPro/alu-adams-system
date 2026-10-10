<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Notification preferences',
    'crumbs' => ['Notifications' => route('notifications.index'), 'Preferences' => null],
    'subtitle' => 'Choose how you hear about each event. Critical alarms always reach you in the app and by email.',
]) ?>
<form method="post" action="<?= route('notifications.preferences') ?>" class="panel" style="max-width: 820px">
  <?= csrf_field() ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Event</th><th>Area</th><th class="text-center">In app</th><th class="text-center">Email</th></tr></thead>
    <tbody>
      <?php foreach ($types as $type => $def):
          $p = $prefs[$type] ?? null;
          $inApp = $p ? (bool) $p['in_app'] : true;
          $email = $p ? (bool) $p['email'] : (bool) ($def['email'] ?? false);
      ?>
        <tr>
          <td><?= e($def['label']) ?></td>
          <td class="text-muted small"><?= e($def['module']) ?></td>
          <td class="text-center"><input class="form-check-input" type="checkbox" name="in_app[<?= e($type) ?>]" value="1"<?= $inApp ? ' checked' : '' ?> aria-label="In app"></td>
          <td class="text-center"><input class="form-check-input" type="checkbox" name="email[<?= e($type) ?>]" value="1"<?= $email ? ' checked' : '' ?> aria-label="Email"></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="panel-foot"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Save preferences</button></div>
</form>
