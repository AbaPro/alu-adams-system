<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Assets') => route('assets.index'), $parent['name'] => route('assets.show', ['id' => $parent['id']]), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('assets.maintenance.update', ['id' => $parent['id'], 'link' => $record['id']]) : route('assets.maintenance.store', ['id' => $parent['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
<?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('assets.show', ['id' => $parent['id']]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save')) ?></button></div></form>

<?php if ($isEdit): ?><?= View::partial('partials/record_history', ['entity' => 'asset_maintenance', 'id' => (int) $record['id']]) ?><?php endif; ?>
