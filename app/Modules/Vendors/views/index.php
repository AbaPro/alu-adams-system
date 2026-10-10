<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Vendors'), 'subtitle' => t('Suppliers, registration documents and purchasing contacts.'),
    'actions' => (can('vendors.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'vendors']) . '">' . icon('file-import') . ' ' . e(t('Import')) . '</a>' : '')
        . (can('vendors.create') ? '<a class="btn btn-primary" href="' . route('vendors.create') . '">' . icon('plus') . ' ' . e(t('New vendor')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'vendors']) ?>
