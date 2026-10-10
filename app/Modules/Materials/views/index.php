<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Materials'), 'subtitle' => t('Material specifications, stock thresholds and supplier codes.'),
    'actions' => (can('materials.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'materials']) . '">' . icon('file-import') . ' ' . e(t('Import materials')) . '</a><a class="btn btn-light" href="' . route('imports.show', ['type' => 'material_vendors']) . '">' . e(t('Import suppliers')) . '</a>' : '')
        . (can('materials.create') ? '<a class="btn btn-primary" href="' . route('materials.create') . '">' . icon('plus') . ' ' . e(t('New material')) . '</a>' : '')]) ?>
<?= View::partial('partials/list', ['list' => 'materials']) ?>
