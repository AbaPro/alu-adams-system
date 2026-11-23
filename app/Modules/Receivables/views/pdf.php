<?php use App\Core\View;use App\Modules\Receivables\ReceivableRepository as R; ?>
<?= View::partial('pdf/title',['title'=>t(R::TITLES[$kind]).' · '.$record['number'],'status'=>t(R::STATUSES[$record['status']])]) ?>
<br>
<?= View::partial('receivables::details',['kind'=>$kind,'record'=>$record,'print'=>true]) ?>
<?php if($kind==='ipcs'): ?><?= View::partial('receivables::priced_details',['record'=>$record,'print'=>true]) ?><?php endif; ?>
