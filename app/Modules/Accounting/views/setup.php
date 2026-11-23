<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'actions'=>can('gl.accounts.create')?'<a class="btn btn-primary" href="'.route('gl.setup.create',['kind'=>$kind]).'">'.e(t('New record')).'</a>':'']) ?>
<?= View::partial('accounting::nav') ?>
<div class="panel"><div class="panel-body table-responsive"><table class="table"><thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Name')) ?></th><?php if($kind==='analytics'): ?><th><?= e(t('Purpose')) ?></th><th><?= e(t('Cost group')) ?></th><?php endif; ?><th><?= e(t('Status')) ?></th><th><?= e(t('Actions')) ?></th></tr></thead><tbody>
<?php foreach($rows as $r): ?><tr><td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><?php if($kind==='analytics'): ?><td><?= e(t(ucfirst(str_replace('_',' ',$r['kind'])))) ?></td><td><?= e(t(ucfirst($r['cost_group']))) ?></td><?php endif; ?><td><?= e(t($r['is_active']?'Active':'Inactive')) ?></td><td><?php if(can('gl.accounts.edit')): ?><a href="<?= route('gl.setup.edit',['kind'=>$kind,'id'=>$r['id']]) ?>"><?= e(t('Edit')) ?></a><?php endif; ?></td></tr><?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="6"><?= e(t('No records yet. Create your first record to start classifying entries.')) ?></td></tr><?php endif; ?>
</tbody></table></div></div>
