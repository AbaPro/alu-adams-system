<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Products'), 'subtitle' => t('Product types, systems, drawings and optional bills of materials.'),
    'actions' => (can('products.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'products']) . '">' . icon('file-import') . ' ' . e(t('Import products')) . '</a>' . '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'product_bom']) . '">' . e(t('Import BOM')) . '</a>' : '')
        . (can('products.create') ? '<a class="btn btn-primary" href="' . route('products.create') . '">' . icon('plus') . ' ' . e(t('New product')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'products']) ?>
