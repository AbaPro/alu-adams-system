<?php use App\Core\View;
$actions = can('lookups.import') ? '<a class="btn btn-light" href="' . route('imports.show', ['type' => 'lookups_' . $type]) . '">' . icon('file-import') . ' ' . e(t('Import')) . '</a>' : '';
if (can('lookups.create')) {
    $actions .= '<a class="btn btn-primary" href="' . route('lookups.create', ['type' => $type]) . '">' . icon('plus') . ' ' . e(t('New lookup')) . '</a>';
}
?>
<?= View::partial('partials/page_header', ['subtitle'=>t('Manage the reference values available in forms across the system.'),'title' => t($definition['label']), 'crumbs' => [t('Lookups') => route('lookups.index'), t($definition['label']) => null], 'actions' => $actions]) ?>
<?= View::partial('partials/list', ['list' => 'lookups_' . $type]) ?>
