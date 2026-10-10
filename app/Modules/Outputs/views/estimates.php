<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>t('Material estimates'),'crumbs'=>[t('Project output items')=>route('outputs.index'),t('Material estimates')=>null]]) ?>
<p class="form-text"><?= e(t('Current BOM estimates only; accessible product and material lines. Totals are rounded after multiplying by whole-piece quantity. No stock reservation or budget posting.')) ?></p>
<?= View::partial('partials/list',['list'=>'output_estimates']) ?>
