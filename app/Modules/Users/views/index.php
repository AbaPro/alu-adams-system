<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Users',
    'subtitle' => 'People who can sign in, their roles and access.',
    'actions' => (can('users.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'users']) . '">' . icon('file-import') . ' Import</a>' : '')
        . (can('users.create') ? '<a class="btn btn-primary" href="' . route('users.create') . '">' . icon('plus') . ' New user</a>' : ''),
]) ?>
<?= View::partial('partials/list', ['list' => 'users']) ?>
