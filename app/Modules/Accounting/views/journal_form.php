<?php use App\Core\View;
$rows=array_values(array_filter((array)(old('lines')?:$lines),'is_array'));$count=max(8,count($rows)+4);
$select=function(string $name,string $label,array $options,$value){$h='<select class="form-select form-select-sm js-select" name="'.e($name).'" aria-label="'.e($label).'"><option value="">—</option>';foreach($options as $k=>$v)$h.='<option value="'.e($k).'"'.((string)$k===(string)$value?' selected':'').'>'.e($v).'</option>';return $h.'</select>';}; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Debits must equal credits. Save as a draft; a different Finance user approves it before it affects the ledger.')]) ?>
<form class="panel" method="post" action="<?= $action ?>"><?= csrf_field() ?><div class="panel-body">
<div class="row g-3"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div>
<h2 class="h6 mt-4"><?= e(t('Journal lines')) ?></h2>
<p><?= e(t('Leave unused rows empty. Need more rows? Save the draft and edit it again; four new empty rows appear each time.')) ?></p>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>#</th><th><?= e(t('Account')) ?></th><th><?= e(t('Partner')) ?></th><th><?= e(t('Project')) ?></th><th><?= e(t('Department')) ?></th><th><?= e(t('Analytic account')) ?></th><th><?= e(t('Line description')) ?></th><th><?= e(t('Debit')) ?></th><th><?= e(t('Credit')) ?></th></tr></thead><tbody>
<?php for($i=0;$i<$count;$i++): $r=$rows[$i]??[];$n=$i+1;$p="lines[$i]"; ?>
<tr><td><?= $n ?></td>
<td><?= $select($p.'[gl_account_id]',t('Account, line').' '.$n,$accounts,$r['gl_account_id']??'') ?></td>
<td><?= $select($p.'[partner]',t('Partner, line').' '.$n,$partners,$r['partner']??'') ?></td>
<td><?= $select($p.'[project_id]',t('Project, line').' '.$n,$projects,$r['project_id']??'') ?></td>
<td><?= $select($p.'[department_id]',t('Department, line').' '.$n,$departments,$r['department_id']??'') ?></td>
<td><?= $select($p.'[analytic_account_id]',t('Analytic account, line').' '.$n,$analytics,$r['analytic_account_id']??'') ?></td>
<td><input class="form-control form-control-sm" name="<?= e($p) ?>[description]" maxlength="500" value="<?= e($r['description']??'') ?>" aria-label="<?= e(t('Line description, line').' '.$n) ?>"></td>
<td><input class="form-control form-control-sm" name="<?= e($p) ?>[debit]" inputmode="decimal" value="<?= e(isset($r['debit']) && bccomp((string)$r['debit'],'0',2)!==0?$r['debit']:'') ?>" aria-label="<?= e(t('Debit, line').' '.$n) ?>"></td>
<td><input class="form-control form-control-sm" name="<?= e($p) ?>[credit]" inputmode="decimal" value="<?= e(isset($r['credit']) && bccomp((string)$r['credit'],'0',2)!==0?$r['credit']:'') ?>" aria-label="<?= e(t('Credit, line').' '.$n) ?>"></td></tr>
<?php endfor; ?>
</tbody></table></div></div><div class="panel-foot"><button class="btn btn-primary"><?= e(t('Save draft')) ?></button></div></form>
