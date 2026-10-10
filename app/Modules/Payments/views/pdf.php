<h1><?= e(t($kind==='bills'?'Vendor bill record':'Payment voucher').': '.$record['number']) ?></h1><p><?= e(t('Status').': '.t(ucfirst(str_replace('_',' ',$record['status'])))) ?></p>
<?= \App\Core\View::partial('payments::details',['kind'=>$kind,'record'=>$record]) ?>
