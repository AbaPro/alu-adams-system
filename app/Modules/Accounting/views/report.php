<?php use App\Core\{View,Form};use App\Modules\Accounting\JournalRepository as J;
$p=$report['params'];$kind=$report['kind'];$query=array_filter(['from'=>$p['from'],'to'=>$p['to'],'project_id'=>$p['project_id'],'department_id'=>$p['department_id'],'partner_type'=>$p['partner_type'],'account_id'=>$p['account_id'],'analytic_account_id'=>$p['analytic_account_id'],'partner'=>$p['partner'],'cost_group'=>$p['cost_group']]);
$actions='';if(can('gl.reports.export'))foreach(['xlsx'=>'Excel','csv'=>'CSV','pdf'=>'PDF'] as $f=>$label)$actions.='<a class="btn btn-light" href="'.route('gl.reports.show',['kind'=>$kind],$query+['format'=>$f]).'">'.e(t('Export').' '.$label).'</a>'; ?>
<?= View::partial('partials/page_header',['title'=>$title.(isset($report['subtitle'])?' · '.$report['subtitle']:''),'subtitle'=>isset($report['note'])?t($report['note']):null,'actions'=>$actions]) ?>
<?= View::partial('accounting::nav') ?>
<form class="panel" method="get" action="<?= route('gl.reports.show',['kind'=>$kind]) ?>"><div class="panel-body"><div class="row g-3">
<?php if($kind!=='balance-sheet'): ?><div class="col-md-3"><?= Form::input('from',t('From date'),$p['from'],['type'=>'date']) ?></div><?php endif; ?>
<div class="col-md-3"><?= Form::input('to',t($kind==='balance-sheet'?'As of date':'To date'),$p['to'],['type'=>'date']) ?></div>
<?php if($kind==='account'): ?><div class="col-md-6"><?= Form::select('account_id',t('Account'),$accounts,$p['account_id'],['class'=>'js-select','required'=>true]) ?></div><?php endif; ?>
<?php if($kind==='partner-statement'): ?><div class="col-md-6"><?= Form::select('partner',t('Partner'),$partners,$p['partner'],['class'=>'js-select','required'=>true]) ?></div><?php endif; ?>
<?php if($kind==='partner-ledger'): ?><div class="col-md-3"><?= Form::select('partner_type',t('Partner type'),array_map('t',J::PARTNERS),$p['partner_type']) ?></div><?php endif; ?>
<div class="col-md-3"><?= Form::select('cost_group',t('Cost group'),['operating'=>t('Operating cost'),'management'=>t('Management cost')],$p['cost_group']) ?></div>
<div class="col-md-3"><?= Form::select('analytic_account_id',t('Analytic account'),$analytics,$p['analytic_account_id'],['class'=>'js-select','required'=>$kind==='analytic-ledger']) ?></div>
<div class="col-md-3"><?= Form::select('project_id',t('Project'),$projects,$p['project_id'],['class'=>'js-select']) ?></div>
<div class="col-md-3"><?= Form::select('department_id',t('Department'),$departments,$p['department_id'],['class'=>'js-select']) ?></div>
</div></div><div class="panel-foot"><button class="btn btn-primary"><?= e(t('Show report')) ?></button></div></form>
<?php if($kind==='balance-sheet' && empty($report['balanced'])): ?><div class="panel"><div class="panel-body text-danger"><?= e(t('Assets differ from liabilities plus equity. Check posting exceptions and unbalanced imports.')) ?></div></div><?php endif; ?>
<div class="panel"><div class="panel-body table-responsive"><table class="table table-sm"><thead><tr><?php foreach($report['columns'] as $k=>$label): ?><th<?= in_array($k,$report['money'],true)?' class="text-end"':'' ?>><?= e(t($label)) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if(!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>"><?= e(t('No posted lines for these filters.')) ?></td></tr><?php endif; ?>
<?php foreach($report['rows'] as $r): $style=$r['_style']??''; ?><tr<?= $style?' class="fw-bold"':'' ?>><?php foreach(array_keys($report['columns']) as $k): $v=$r[$k]??''; ?><td<?= in_array($k,$report['money'],true)?' class="text-end"':'' ?>><?php if($k==='code' && !empty($r['_account']) && can('gl.reports.view')): ?><a href="<?= route('gl.reports.show',['kind'=>'account'],['account_id'=>$r['_account'],'from'=>$kind==='balance-sheet'?\App\Modules\Accounting\ReportRepository::fiscalStart($p['to']):$p['from'],'to'=>$p['to']]) ?>"><?= e($v) ?></a><?php elseif($k==='number' && !empty($r['_entry'])): ?><a href="<?= route('gl.journals.show',['id'=>$r['_entry']]) ?>"><?= e($v) ?></a><?php else: ?><?= e(in_array($k,$report['money'],true) && $v!==''?money($v):$v) ?><?php endif; ?></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div></div>
