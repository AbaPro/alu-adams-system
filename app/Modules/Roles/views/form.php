<?php
use App\Core\Form;
use App\Core\Permission;
use App\Core\View;

$isEdit = !empty($role['id']);
$canManage = can('roles.manage');
$locked = !$canManage || !empty($role['is_super']);
$scopeLabels = ['own' => 'Own records', 'assigned' => 'Assigned projects', 'department' => 'Department', 'all' => 'All'];
$actions = '';
if ($isEdit && $canManage) {
    $actions .= '<form method="post" action="' . route('roles.clone', ['id' => $role['id']]) . '">' . csrf_field() . '<button class="btn btn-light">' . icon('copy') . ' Duplicate</button></form>';
    if (!$role['is_system']) {
        $actions .= '<form method="post" action="' . route('roles.delete', ['id' => $role['id']]) . '">' . csrf_field()
            . '<button class="btn btn-outline-danger" data-confirm="Delete this role?">' . icon('trash') . ' Delete</button></form>';
    }
}
?>
<?= View::partial('partials/page_header', [
    'title' => $title,
    'subtitle' => $isEdit ? ($userCount ?? 0) . ' user(s) have this role.' : 'Pick what this role can do.',
    'crumbs' => ['Roles' => route('roles.index'), ($isEdit ? $role['name'] : 'New role') => null],
    'badges' => !empty($role['is_super']) ? '<span class="chip chip-brand">Full access</span>' : (!empty($role['is_system']) ? '<span class="chip chip-neutral">System role</span>' : ''),
    'actions' => $actions,
]) ?>

<form method="post" action="<?= $isEdit ? route('roles.update', ['id' => $role['id']]) : route('roles.store') ?>">
  <?= csrf_field() ?>
  <div class="panel mb-3">
    <div class="panel-body row">
      <div class="col-md-5"><?= Form::input('name', 'Role name', $role['name'] ?? null, ['required' => true, 'readonly' => !$canManage]) ?></div>
      <div class="col-md-7"><?= Form::input('description', 'Description', $role['description'] ?? null, ['readonly' => !$canManage]) ?></div>
    </div>
  </div>

  <?php if (!empty($role['is_super'])): ?>
    <div class="alert alert-info">This role has full access to every module and permission, including future ones. It can't be limited.</div>
  <?php else: ?>
  <div class="gap-row mb-2">
    <div class="list-search" style="flex: 0 1 360px"><?= icon('search') ?><input type="search" aria-label="<?= e(t('Filter permissions')) ?>" id="permFilter" placeholder="Filter permissions…"></div>
    <span class="text-muted small ms-auto"><span id="permCount"><?= count($granted) ?></span> selected</span>
  </div>
  <div id="permMatrix">
  <?php foreach ($groups as $moduleName => $perms):
      $onCount = count(array_filter($perms, fn ($p) => isset($granted[$p['key']])));
  ?>
    <section class="perm-module">
      <div class="perm-module-head">
        <?php if (!$locked): ?><input class="form-check-input js-perm-all" type="checkbox" aria-label="Select all in <?= e($moduleName) ?>"<?= $onCount === count($perms) ? ' checked' : '' ?>><?php endif; ?>
        <span><?= e($moduleName) ?></span>
        <span class="text-muted fw-normal small ms-auto"><?= $onCount ?>/<?= count($perms) ?></span>
      </div>
      <?php foreach ($perms as $p): $on = isset($granted[$p['key']]); $id = 'perm' . $p['id']; ?>
        <div class="perm-row" data-search="<?= e(strtolower($p['key'] . ' ' . $p['label'])) ?>">
          <div class="form-check m-0">
            <input type="hidden" name="perm[<?= (int) $p['id'] ?>][on]" value="0">
            <input class="form-check-input js-perm" type="checkbox" id="<?= $id ?>" name="perm[<?= (int) $p['id'] ?>][on]" value="1"<?= $on ? ' checked' : '' ?><?= $locked ? ' disabled' : '' ?>>
            <label class="form-check-label" for="<?= $id ?>"><?= e($p['label']) ?><?= $p['is_sensitive'] ? ' <span class="chip chip-warning ms-1">sensitive</span>' : '' ?>
              <br><code><?= e($p['key']) ?></code></label>
          </div>
          <select class="form-select form-select-sm" name="perm[<?= (int) $p['id'] ?>][scope]" aria-label="Scope"<?= $locked ? ' disabled' : '' ?>>
            <?php foreach (Permission::SCOPES as $s): ?>
              <option value="<?= $s ?>"<?= ($granted[$p['key']] ?? 'all') === $s ? ' selected' : '' ?>><?= $scopeLabels[$s] ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($canManage): ?>
  <div class="panel mt-3"><div class="panel-foot">
    <a class="btn btn-light" href="<?= route('roles.index') ?>">Cancel</a>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isEdit ? 'Save role' : 'Create role' ?></button>
  </div></div>
  <?php endif; ?>
</form>

<script>
(function () {
  const matrix = document.getElementById('permMatrix');
  if (!matrix) return;
  const count = document.getElementById('permCount');
  const update = () => { count.textContent = matrix.querySelectorAll('.js-perm:checked').length; };
  matrix.addEventListener('change', function (e) {
    if (e.target.classList.contains('js-perm-all')) {
      e.target.closest('.perm-module').querySelectorAll('.js-perm').forEach(cb => { cb.checked = e.target.checked; });
    }
    update();
  });
  document.getElementById('permFilter').addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    matrix.querySelectorAll('.perm-module').forEach(function (mod) {
      let any = false;
      mod.querySelectorAll('.perm-row').forEach(function (row) {
        const show = !q || row.dataset.search.includes(q);
        row.style.display = show ? '' : 'none';
        any = any || show;
      });
      mod.style.display = any ? '' : 'none';
    });
  });
})();
</script>

<?php if ($isEdit): ?>
<div class="mt-3"><?= View::partial('partials/record_history', ['entity' => 'role', 'id' => (int) $role['id']]) ?></div>
<?php endif; ?>
