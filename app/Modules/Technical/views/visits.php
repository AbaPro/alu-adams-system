<?php use App\Core\View; $actions=''; if (can('technical.visits.create')) { $actions.='<a class="btn btn-primary" href="' . route('technical.visits.create') . '">' . e(t('New site visit')) . '</a>'; } if (can('technical.visits.import')) { $actions.='<a class="btn btn-light" href="' . route('imports.show',['type'=>'site_visits']) . '">' . e(t('Import visits')) . '</a>'; } ?>
<?= View::partial('partials/page_header',['title'=>t('Site visits'),'crumbs'=>[t('Site visits')=>null],'actions'=>$actions]) ?>
<?= View::partial('partials/list',['list'=>'site_visits']) ?>
