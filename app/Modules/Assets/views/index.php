<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Assets'), 'subtitle' => t('Custodians, locations, warranty dates and maintenance history.'),
    'actions' => (can('assets.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'assets']) . '">' . icon('file-import') . ' ' . e(t('Import assets')) . '</a>' : '')
        . (can('assets.create') ? '<a class="btn btn-primary" href="' . route('assets.create') . '">' . icon('plus') . ' ' . e(t('New asset')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'assets']) ?>
