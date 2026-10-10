<?php use App\Core\{Form, View}; $isEdit = !empty($record['id']); ?>
<?= View::partial('partials/page_header', ['title' => $title, 'crumbs' => [t('Quotations') => route('quotations.index'), $parent['number'] => route('quotations.show', ['id' => $parent['id']]), $title => null]]) ?>
<form class="panel" method="post" action="<?= $isEdit ? route('quotations.items.update', ['id' => $parent['id'], 'link' => $record['id']]) : route('quotations.items.store', ['id' => $parent['id']]) ?>">
<?= csrf_field() ?><div class="panel-body"><div class="row"><?= View::partial('partials/directory_fields', ['fields' => $fields, 'record' => $record]) ?></div>
<?php if ($isEdit): ?><?= Form::input('reason', t('Reason for the change (optional)'), null, ['maxlength' => 500]) ?><?php endif; ?>
</div><div class="panel-foot"><a class="btn btn-light" href="<?= route('quotations.show', ['id' => $parent['id']]) ?>"><?= e(t('Cancel')) ?></a><button class="btn btn-primary"><?= e(t('Save')) ?></button></div></form>

<?php if ($isEdit): ?><?= View::partial('partials/record_history', ['entity' => 'quotation_item', 'id' => (int) $record['id']]) ?><?php endif; ?>
