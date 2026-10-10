<?php use App\Core\View;$actions='';if(can('hr.employees.create'))$actions.='<a class="btn btn-primary" href="'.route('employees.create').'">'.e(t('New employee')).'</a>';if(can('hr.employees.import'))$actions.='<a class="btn btn-light" href="'.route('imports.show',['type'=>'employees']).'">'.e(t('Import employees')).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>$actions]) ?>
<p><?= e(t('Employment records are separate from login accounts. Contracts and signed papers stay inside each employee record.')) ?></p>
<?= View::partial('partials/list',['list'=>'employees']) ?>
<?php if(can('hr.contracts.view')): ?><h2><?= e(t('Employment contracts')) ?></h2><?= View::partial('partials/list',['list'=>'employee_contracts']) ?><?php endif; ?>

<?php if(can('hr.resignations.view')): ?><h2><?= e(t('Resignations and clearance')) ?></h2><p><a class="btn btn-light" href="<?= route('employees.exits') ?>"><?= e(t('Open resignations and clearance')) ?></a></p><?= View::partial('partials/list',['list'=>'resignations']) ?><?php endif; ?>

<?php if(can('hr.activity.view_all')): ?><p><a class="btn btn-light" href="<?= route('dashboard.activity') ?>"><?= e(t('People activity')) ?></a></p><?php endif; ?>
