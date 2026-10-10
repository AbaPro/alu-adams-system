<?php
use App\Modules\Dashboard\ActivityRepository;
return [
    'key' => 'dashboard',
    'order' => 1,
    'permissions'=>[
        'hr.activity.view_all'=>['View people activity metadata','roles'=>['system_admin','hr'],'sensitive'=>true],
        'hr.activity.export'=>['Export people activity metadata','roles'=>['system_admin','hr'],'sensitive'=>true],
        'dashboard.kpis.view'=>['View scoped operational indicators','roles'=>['ceo','system_admin','commercial_director','sales','estimation','operation_manager','technical_office','supply_chain_manager','purchasing','storekeeper','production_manager','production_supervisor','project_manager','site_engineer','finance_manager','accountant','hr','data_entry']],
        'dashboard.kpis.export'=>['Export scoped operational indicators','roles'=>['ceo','system_admin','commercial_director','operation_manager','supply_chain_manager','production_manager','project_manager','finance_manager','accountant','hr']],
    ],
    'lists'=>['people_activity'=>ActivityRepository::definition()],
    'menu' => [
        ['group' => 'main', 'label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'order' => 1],
    ],
    'routes' => [
        ['GET','/people-activity','ActivityController@index','hr.activity.view_all','dashboard.activity'],
        ['GET','/reports/kpis','KpiController@index','dashboard.kpis.view','dashboard.kpis'],
        ['GET','/reports/kpis/export','KpiController@export','dashboard.kpis.export','dashboard.kpis.export'],
        ['GET', '/', 'DashboardController@index', 'auth', 'dashboard'],
    ],
];
