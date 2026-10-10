<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Contacts'), 'subtitle' => t('Shared contact book for vendors, clients and other organizations.'),
    'actions' => (can('contacts.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'contacts']) . '">' . icon('file-import') . ' ' . e(t('Import')) . '</a>' : '')
        . (can('contacts.create') ? '<a class="btn btn-primary" href="' . route('contacts.create') . '">' . icon('plus') . ' ' . e(t('New contact')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'contacts']) ?>
