<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Audit log',
    'subtitle' => 'Every change, login, export and approval, with who did it, when, from where, and why.',
]) ?>
<?= View::partial('partials/list', ['list' => 'audit']) ?>
