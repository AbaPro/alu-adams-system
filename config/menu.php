<?php
// Sidebar groups, in display order. Modules attach items to a group via their manifest 'menu' section.
return [
    'main'         => ['label' => null,              'icon' => null],
    'commercial'   => ['label' => 'Commercial',      'icon' => 'briefcase'],
    'projects'     => ['label' => 'Projects',        'icon' => 'building-skyscraper'],
    'technical'    => ['label' => 'Technical office','icon' => 'ruler-measure'],
    'supply_chain' => ['label' => 'Supply chain',    'icon' => 'truck-delivery'],
    'production'   => ['label' => 'Production',      'icon' => 'tool'],
    'finance'      => ['label' => 'Finance',         'icon' => 'cash'],
    'hr'           => ['label' => 'HR',              'icon' => 'users-group'],
    'master_data'  => ['label' => 'Master data',     'icon' => 'database'],
    'admin'        => ['label' => 'Administration',  'icon' => 'settings'],
];
