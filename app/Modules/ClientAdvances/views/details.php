<?php if(!empty($print)): ?>
<?= \App\Core\View::partial('pdf/title',['title'=>t('Customer advance').' · '.$record['number'],'status'=>t(ucfirst($record['status']))]) ?><br>
<?= \App\Core\View::partial('pdf/record_fields',['record'=>$record+['available'=>$available],'labels'=>['client'=>'Client','project_code'=>'Project','account_code'=>'Receiving account','date'=>'Receipt date','reference'=>'Receipt / bank reference','method'=>'Method','amount'=>'Received amount','available'=>'Available after reservations','currency'=>'Currency','description'=>'Purpose / receipt details'],'references'=>[]]) ?>
<?php else: ?>
<dl class="dl-grid"><?php foreach(['client'=>'Client','project_code'=>'Project','account_code'=>'Receiving account','method'=>'Method','date'=>'Receipt date','reference'=>'Receipt / bank reference','currency'=>'Currency','amount'=>'Received amount','status'=>'Status','description'=>'Purpose / receipt details'] as $k=>$label): ?><dt><?= e(t($label)) ?></dt><dd><?= e($record[$k]) ?></dd><?php endforeach; ?><dt><?= e(t('Available after reservations')) ?></dt><dd><?= e($available.' '.$record['currency']) ?></dd></dl>

<?php endif; ?>
