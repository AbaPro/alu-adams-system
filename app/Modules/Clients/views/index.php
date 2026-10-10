<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Clients'), 'subtitle' => t('Clients and sub-clients. Open a client for separate details or its total view.'),
    'actions' => (can('clients.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'clients']) . '">' . icon('file-import') . ' ' . e(t('Import')) . '</a>' : '')
        . (can('clients.create') ? '<a class="btn btn-primary" href="' . route('clients.create') . '">' . icon('plus') . ' ' . e(t('New client')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'clients']) ?>
