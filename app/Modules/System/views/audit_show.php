<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => $title,
    'crumbs' => ['Audit log' => route('audit.index'), '#' . $entry['id'] => null],
    'subtitle' => fmt_date($entry['created_at'], true) . ' · ' . ($entry['user_name'] ?? 'System') . ' · ' . ($entry['ip'] ?? ''),
    'actions' => $entry['entity_id'] ? '<a class="btn btn-light" href="' . route('audit.index', [], ['f' => ['entity_type' => $entry['entity_type'], 'entity_id' => $entry['entity_id']]]) . '">' . icon('history') . ' Full history of this record</a>' : '',
]) ?>
<div class="panel"><div class="panel-body"><?= View::partial('partials/audit_entries', ['entries' => [$entry]]) ?></div></div>
