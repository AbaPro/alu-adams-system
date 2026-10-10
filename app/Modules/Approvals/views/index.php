<?php use App\Core\View; ?>
<?= View::partial('partials/page_header', [
    'title' => 'Approvals',
    'subtitle' => $waiting ? "$waiting request(s) waiting for you." : 'Nothing is waiting for you.',
    'actions' => $waiting && empty($_GET['f']) ? '<a class="btn btn-primary" href="' . route('approvals.index', [], ['f' => ['box' => 'mine']]) . '">' . icon('inbox') . ' Waiting for me</a>' : '',
]) ?>
<?= View::partial('partials/list', ['list' => 'approvals']) ?>
