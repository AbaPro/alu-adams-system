<?php use App\Core\View; ?>
<?= View::partial('partials/page_header',['title'=>$title,'subtitle'=>t('Match bank statement lines or confirm a signed cash count against the recorded movements.'),'actions'=>can('finance.statements.create')?'<a class="btn btn-primary" href="'.route('treasury_statements.create').'">'.e(t('New statement or cash count')).'</a>':'']) ?>
<?= View::partial('finance::nav') ?><?= View::partial('partials/list',['list'=>'treasury_statements']) ?>
