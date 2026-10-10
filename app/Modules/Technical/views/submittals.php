<?php use App\Core\View; $actions=''; if (can('technical.submittals.create')) { $actions.='<a class="btn btn-primary" href="' . route('technical.submittals.create') . '">' . e(t('New submittal')) . '</a>'; } if (can('technical.submittals.import')) { $actions.='<a class="btn btn-light" href="' . route('imports.show',['type'=>'submittals']) . '">' . e(t('Import drafts')) . '</a>'; } ?>
<?= View::partial('partials/page_header',['title'=>t('Submittals'),'crumbs'=>[t('Submittals')=>null],'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'submittals']) ?>
