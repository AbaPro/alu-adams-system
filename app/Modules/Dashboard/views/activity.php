<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>[t('Dashboard')=>route('dashboard'),$title=>null]]) ?>
<p><?= e(t('Recorded actions across the system. Filter by person, action, record type or date. This timeline contains activity metadata; document contents, reasons, financial values and private HR fields remain protected in their source pages.')) ?></p>
<p class="form-text"><?= e(t('An action count is not a measure of attendance, time worked or productivity. Automated actions may appear as System.')) ?></p>
<?= View::partial('partials/list',['list'=>'people_activity']) ?>
