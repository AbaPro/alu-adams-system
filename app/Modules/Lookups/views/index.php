<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => t('Lookups'), 'subtitle' => t('Lists used by people, materials, assets and stock.'), 'crumbs' => [t('Settings') => can('system.settings.manage') ? route('settings.index') : null, t('Lookups') => null]]) ?>
<div class="row g-3">
<?php foreach ($definitions as $type => $def): ?>
  <div class="col-md-6 col-xl-4"><a class="panel d-block p-3" href="<?= route('lookups.list', ['type' => $type]) ?>"><?= icon('list') ?> <?= e(t($def['label'])) ?></a></div>
<?php endforeach; ?>
</div>
