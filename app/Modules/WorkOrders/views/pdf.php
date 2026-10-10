<?php
use App\Core\View;
use App\Modules\WorkOrders\WorkOrderRepository as R;
$context=R::paperContext($record);
$routes=json_decode($record['routes_json'],true);
$mark=fn(bool $yes)=>$yes?'X':'&nbsp;';
?>
<?= View::partial('pdf/title',['title'=>t($output?'Output list per villa / location':'Work Order'),'version'=>setting('pdf.'.($output?'work_order_output':'work_order').'.version'),'status'=>$record['status']==='approved'?'':t('NOT APPROVED')]) ?>
<table width="100%" style="margin-top:8px"><tr><td class="tab" width="20%"><?= e(t('Order info.')) ?></td><td class="rule ref"><?= e(t('Ref No.')) ?> <?= e($record['number']) ?> · <?= e(t('Rev')) ?> <?= e($record['revision']) ?></td></tr></table>
<table class="grid" width="100%">
<tr><td class="label"><?= e(t('Date')) ?>:</td><td><?= e($record['date']) ?></td><td class="label"><?= e(t('Project')) ?>:</td><td><?= e($project?$project['code'].' · '.$project['name']:t('Restricted project')) ?></td><td class="label"><?= e(t('Project manager')) ?>:</td><td><?= e($project?($context['manager']??'—'):t('Restricted project')) ?></td></tr>
<tr><td class="label"><?= e(t('Work order')) ?>:</td><td><?= e($record['number']) ?></td><td class="label"><?= e(t('Revision')) ?>:</td><td><?= e($record['revision']) ?></td><td class="label"><?= e(t('Total pages')) ?>:</td><td>{nbpg} (A4)</td></tr>
<tr><td class="label"><?= e(t('Location reference')) ?>:</td><td colspan="5"><?= e(($context['zone']??t('General')).' · '.$record['location_ref']) ?> · <?= e(t('Identical locations')) ?>: <?= e($record['repeat_count']) ?></td></tr>
<tr><td class="label"><?= e(t('Attention to')) ?>:</td><td colspan="3"><?= e($record['attention_to']??'') ?></td><td class="label"><?= e(t('Discipline')) ?>:</td><td><?= e($record['discipline'].' · '.t(R::DISCIPLINES[$record['discipline']])) ?></td></tr>
</table>
<?php if(!$output): ?>
<table width="100%" style="margin-top:8px"><tr><td class="tab" width="20%"><?= e(t('Order details')) ?></td><td class="rule">&nbsp;</td></tr></table>
<table class="grid" width="100%">
<tr><td class="label"><?= e(t('Allocation references')) ?>:</td><td><?= e(implode(' / ',array_column($mtos,'reference'))) ?></td><td class="label"><?= e(t('Expected start')) ?>:</td><td><?= e($record['expected_start']??'') ?></td></tr>
<tr><td class="label"><?= e(t('Total quantity')) ?>:</td><td><?= e($record['total_qty']) ?> <?= e(t('pieces')) ?></td><td class="label"><?= e(t('Expected delivery')) ?>:</td><td><?= e($record['expected_delivery']) ?></td></tr>
<tr><td class="label"><?= e(t('Total area')) ?>:</td><td><?= e($record['total_area_m2']) ?> m²</td><td class="label"><?= e(t('Expected installation')) ?>:</td><td><?= e($record['expected_installation']??'') ?></td></tr>
</table>
<table width="100%" style="margin-top:10px"><tr><td width="31%" style="vertical-align:top;padding-inline-end:12px">
<table class="lines" width="100%"><thead><tr><th colspan="2"><?= e(t('Processing route')) ?></th></tr></thead><tbody><?php foreach(R::ROUTES as $key=>$label): ?><tr><td width="10%" class="num"><?= $mark(in_array($key,$routes,true)) ?></td><td><?= e(t($label)) ?><?= $key==='other'&&$record['other_route']?': '.e($record['other_route']):'' ?></td></tr><?php endforeach; ?></tbody></table>
<p>&nbsp;</p><table class="lines" width="100%"><thead><tr><th colspan="2"><?= e(t('Goods to be delivered to')) ?></th></tr></thead><tbody><?php foreach(R::DELIVERY as $key=>$label): ?><tr><td width="10%" class="num"><?= $mark($record['deliver_to']===$key) ?></td><td><?= e(t($label)) ?><?= $key==='other'&&$record['other_delivery']?': '.e($record['other_delivery']):'' ?></td></tr><?php endforeach; ?></tbody></table>
</td><td width="3%"></td><td width="66%" style="vertical-align:top">
<table width="100%"><tr><td width="48%" style="vertical-align:top"><table class="lines" width="100%"><thead><tr><th colspan="2"><?= e(t('Order type')) ?></th></tr></thead><tbody><?php foreach(R::TYPES as $key=>$label): ?><tr><td width="10%" class="num"><?= $mark($record['order_type']===$key) ?></td><td><?= e(t($label)) ?></td></tr><?php endforeach; ?></tbody></table></td><td width="4%"></td><td width="48%" style="vertical-align:top"><table class="lines" width="100%"><thead><tr><th colspan="2"><?= e(t('Contents')) ?></th></tr></thead><tbody><?php foreach(R::contents((int)$record['id']) as $content): ?><tr><td width="10%" class="num">X</td><td><?= e(t($content)) ?></td></tr><?php endforeach; ?></tbody></table></td></tr></table>
<table class="lines" width="100%" style="margin-top:8px"><thead><tr><th colspan="4"><?= e(t('Work summary')) ?></th></tr><tr><?php foreach(['S.N','Item description','Total QTY','Area (m²)'] as $h): ?><th><?= e(t($h)) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($lines as $n=>$l): ?><tr><td><?= $n+1 ?></td><td><?= e($l['item_code'].' · '.$l['description']) ?></td><td class="num"><?= e($l['qty']) ?></td><td class="num"><?= e($l['area_m2']) ?></td></tr><?php endforeach; ?></tbody></table>
<p><strong><?= e(t('Notes')) ?>:</strong><br><?= nl2br(e($record['notes'])) ?></p><p><strong><?= e(t('Related glass order')) ?>:</strong> <?= e($record['related_glass_ref']??'') ?></p>
</td></tr></table>
<?php else: ?>
<p><?= e(t('Quantities below are per identical villa / location.')) ?> <?= e(t('Multiply by')) ?> <?= e($record['repeat_count']) ?> <?= e(t('for total order quantities.')) ?></p>
<table class="lines" width="100%"><thead><tr><?php foreach(['S.N','Item code','Item type','Description','QTY per location','Width (mm)','Height (mm)','Notes'] as $h): ?><th><?= e(t($h)) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach($lines as $n=>$l): ?><tr><?php foreach([$n+1,$l['item_code'],$l['item_type'],$l['description'],$l['qty_per_location'],$l['width_mm'],$l['height_mm'],$l['notes']] as $v): ?><td><?= e($v??'') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
<p><?= nl2br(e($record['notes'])) ?></p>
<?php endif; ?>
<table width="100%" style="margin-top:10px"><tr><td class="tab" width="20%"><?= e(t('Authorization')) ?></td><td class="rule">&nbsp;</td></tr></table>
<table class="auth" width="100%"><tr><td class="head"><?= e(t('Role')) ?></td><td class="head"><?= e(t('Name')) ?></td><td class="head"><?= e(t('Date / decision')) ?></td></tr><?php foreach($authorization as $a): ?><tr><td><?= e(t($a['label'])) ?></td><td><?= e($a['name']) ?></td><td><?= e($a['date']) ?></td></tr><?php endforeach; ?></table>
