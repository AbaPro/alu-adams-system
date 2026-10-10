<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'crumbs'=>can('hr.employees.view')?[t('Employees')=>route('employees.index'),$title=>null]:[]]) ?>
<p><?= e(t('Open an employee record to create a resignation. Finance confirms the signed clearance, then a separate HR reviewer approves on or after the last working day.')) ?></p>
<?= View::partial('partials/list',['list'=>'resignations']) ?>
