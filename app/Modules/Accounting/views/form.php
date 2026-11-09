<?php use App\Core\{View,Form}; ?>
<?= View::partial('partials/page_header',['title'=>$title]) ?>
<form class="panel" method="post" action="<?= $action ?>"><?= csrf_field() ?><div class="panel-body"><div class="row g-3"><?= View::partial('partials/directory_fields',['fields'=>$fields,'record'=>$record]) ?></div><?php if(!empty($changeReason)): ?><?= Form::textarea('reason',t('Reason for change'),null,['required'=>true]) ?><?php endif; ?></div><div class="panel-foot"><button class="btn btn-primary"><?= e($button) ?></button></div></form>
