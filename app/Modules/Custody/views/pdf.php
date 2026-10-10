<h1><?= e(t($settlement?'Advance settlement':'Employee advance').': '.($settlement['number']??$record['number'])) ?></h1><p><?= e(t('Status').': '.t(ucfirst(str_replace('_',' ',$settlement['status']??$record['status'])))) ?></p>
<?= \App\Core\View::partial($settlement?'custody::settlement_details':'custody::details',['record'=>$record,'settlement'=>$settlement]) ?>
