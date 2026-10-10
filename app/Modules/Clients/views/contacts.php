<?php if (!$contacts): ?><div class="empty-state"><?= e(t('No contacts yet.')) ?></div><?php else: ?>
<div class="table-wrap"><table class="table"><thead><tr>
  <?php if (!empty($withOwner)): ?><th><?= e(t('Client')) ?></th><?php endif; ?>
  <th><?= e(t('Name')) ?></th><th><?= e(t('Position')) ?></th><th><?= e(t('Mobile')) ?></th><th><?= e(t('Email')) ?></th>
</tr></thead><tbody>
<?php foreach ($contacts as $contact): ?><tr>
  <?php if (!empty($withOwner)): ?><td><a href="<?= route('clients.show', ['id' => $contact['owner_id']]) ?>"><?= e($contact['owner_name']) ?></a></td><?php endif; ?>
  <td><a href="<?= route('contacts.show', ['id' => $contact['id']]) ?>"><?= e($contact['name']) ?></a> <?= $contact['is_primary'] ? '<span class="chip chip-brand">' . e(t('Primary')) . '</span>' : '' ?></td>
  <td><?= e($contact['position']) ?></td><td><?= e($contact['mobile']) ?></td><td><?= e($contact['email']) ?></td>
</tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
