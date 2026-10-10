<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', ['title' => $record['name'], 'subtitle' => $record['code'], 'crumbs' => [t('Clients') => route('clients.index'), $record['name'] => route('clients.show', ['id' => $record['id']]), t('Total') => null]]) ?>
<div class="gap-row mb-3">
  <a class="btn btn-light" href="<?= route('clients.show', ['id' => $record['id']]) ?>"><?= e(t('Separate')) ?></a>
  <a class="btn btn-primary" aria-current="page" href="<?= route('clients.total', ['id' => $record['id']]) ?>"><?= e(t('Total (with sub-clients)')) ?></a>
</div>
<p class="text-muted"><?= e(t('This client and its descendants that you have permission to view.')) ?></p>
<div class="row g-3 mb-3">
  <div class="col-sm-4"><div class="kpi"><small><?= e(t('Clients in this view')) ?></small><span class="kpi-value"><?= count($family) ?></span></div></div>
  <div class="col-sm-4"><div class="kpi"><small><?= e(t('Sub-clients in this view')) ?></small><span class="kpi-value"><?= count($family) - 1 ?></span></div></div>
  <?php if (can('contacts.view')): ?><div class="col-sm-4"><div class="kpi"><small><?= e(t('Contacts')) ?></small><span class="kpi-value"><?= count($contacts) ?></span></div></div><?php endif; ?>
</div>
<div class="panel"><div class="panel-head"><?= icon('building') ?><h2><?= e(t('Client family')) ?></h2>
  <?php if (can('clients.export')): ?><div class="ms-auto gap-row">
    <?php foreach (['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF'] as $format => $label): ?><a class="btn btn-light btn-sm" href="<?= route('lists.export', ['list' => 'clients'], ['format' => $format, 'f' => ['family_id' => $record['id']]]) ?>"><?= e(t($label)) ?></a><?php endforeach; ?>
  </div><?php endif; ?>
</div><div class="table-wrap"><table class="table"><thead><tr><th><?= e(t('Code')) ?></th><th><?= e(t('Client')) ?></th><th><?= e(t('Level')) ?></th><th><?= e(t('Type')) ?></th><th><?= e(t('Phone')) ?></th><th><?= e(t('Email')) ?></th></tr></thead><tbody>
<?php foreach ($family as $member): ?><tr><td class="code"><?= e($member['code']) ?></td>
  <td><a href="<?= route('clients.show', ['id' => $member['id']]) ?>"><?= e($member['name']) ?></a></td><td><?= e($member['depth']) ?></td>
  <td><?= e(t(App\Modules\Clients\ClientRepository::TYPES[$member['type']])) ?></td><td><?= e($member['phone']) ?></td><td><?= e($member['email']) ?></td>
</tr><?php endforeach; ?></tbody></table></div></div>
<?php if (can('contacts.view')): ?>
<div class="panel"><div class="panel-head"><?= icon('users') ?><h2><?= e(t('Contacts across this client family')) ?></h2></div>
  <?= View::partial('clients::contacts', ['contacts' => $contacts, 'withOwner' => true]) ?>
</div>
<?php endif; ?>
