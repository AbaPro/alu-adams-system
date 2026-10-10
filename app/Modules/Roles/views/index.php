<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Roles & permissions',
    'subtitle' => 'A role is a set of permissions. Each permission has a scope: own records, assigned projects, department, or all.',
    'actions' => can('roles.manage') ? '<a class="btn btn-primary" href="' . route('roles.create') . '">' . icon('plus') . ' New role</a>' : '',
]) ?>
<?= View::partial('partials/list', ['list' => 'roles']) ?>
