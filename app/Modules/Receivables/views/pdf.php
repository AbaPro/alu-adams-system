<?php use App\Core\View;use App\Modules\Receivables\ReceivableRepository as R; ?>
<h1><?= e(t(R::TITLES[$kind])) ?> · <?= e($record['number']) ?></h1><p><?= e(t(R::STATUSES[$record['status']])) ?></p>
<?= View::partial('receivables::details',['kind'=>$kind,'record'=>$record]) ?>
