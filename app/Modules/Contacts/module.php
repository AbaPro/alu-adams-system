<?php
use App\Modules\Contacts\{ContactImport, ContactRepository};

$viewRoles = ['system_admin', 'commercial_director', 'sales', 'estimation', 'supply_chain_manager', 'purchasing', 'finance_manager', 'accountant', 'hr', 'data_entry'];
$editRoles = ['system_admin', 'supply_chain_manager', 'purchasing', 'commercial_director', 'sales', 'data_entry'];
$columns = [
    'name' => ['label' => 'Name', 'sql' => 'c.name', 'searchable' => true],
    'owner_name' => ['label' => 'Organization', 'sql' => fn () => ContactRepository::ownerNameSql(), 'searchable' => true],
    'owner_type' => ['label' => 'Contact for', 'sql' => 'c.owner_type'],
    'position' => ['label' => 'Position', 'sql' => 'c.position', 'searchable' => true],
    'mobile' => ['label' => 'Mobile', 'sql' => 'c.mobile', 'searchable' => true],
    'phone' => ['label' => 'Phone', 'sql' => 'c.phone', 'searchable' => true, 'visible' => false],
    'whatsapp' => ['label' => 'WhatsApp', 'sql' => 'c.whatsapp', 'searchable' => true, 'visible' => false],
    'email' => ['label' => 'Email', 'sql' => 'c.email', 'searchable' => true, 'type' => 'email'],
    'is_primary' => ['label' => 'Primary', 'sql' => 'c.is_primary', 'type' => 'bool'],
    'notes' => ['label' => 'Notes', 'sql' => 'c.notes', 'searchable' => true, 'visible' => false],
    'created_at' => ['label' => 'Created', 'sql' => 'c.created_at', 'type' => 'date', 'visible' => false],
];
return [
    'key' => 'contacts', 'name' => 'Contacts', 'order' => 110,
    'menu' => [['group' => 'master_data', 'label' => 'Contacts', 'icon' => 'address-book', 'route' => 'contacts.index', 'permission' => 'contacts.view', 'order' => 2]],
    'permissions' => [
        'contacts.view' => ['View shared contacts', 'roles' => $viewRoles],
        'contacts.create' => ['Create contacts', 'roles' => $editRoles],
        'contacts.edit' => ['Edit contacts and choose primary contacts', 'roles' => $editRoles],
        'contacts.delete' => ['Delete contacts', 'roles' => ['system_admin', 'supply_chain_manager', 'commercial_director'], 'sensitive' => true],
        'contacts.export' => ['Export contacts', 'roles' => ['system_admin', 'supply_chain_manager', 'purchasing', 'commercial_director', 'hr']],
        'contacts.import' => ['Import contacts', 'roles' => ['system_admin', 'supply_chain_manager', 'purchasing', 'commercial_director'], 'sensitive' => true],
    ],
    'routes' => [
        ['GET', '/contacts', 'ContactController@index', 'contacts.view', 'contacts.index'],
        ['GET', '/contacts/create', 'ContactController@create', 'contacts.create', 'contacts.create'],
        ['POST', '/contacts', 'ContactController@store', 'contacts.create', 'contacts.store'],
        ['GET', '/contacts/{id}', 'ContactController@show', 'contacts.view', 'contacts.show'],
        ['GET', '/contacts/{id}/edit', 'ContactController@edit', 'contacts.edit', 'contacts.edit'],
        ['POST', '/contacts/{id}', 'ContactController@update', 'contacts.edit', 'contacts.update'],
        ['POST', '/contacts/{id}/delete', 'ContactController@destroy', 'contacts.delete', 'contacts.delete'],
    ],
    'lists' => ['contacts' => ['title' => 'Contacts', 'permission' => 'contacts.view', 'export_permission' => 'contacts.export', 'id' => 'c.id', 'from' => 'contacts c',
        'where' => 'c.deleted_at IS NULL', 'default_sort' => ['name', 'asc'], 'columns' => $columns,
        'row_url' => fn ($r) => route('contacts.show', ['id' => $r['__id']]),
        'filters' => [
            'owner_type' => ['label' => 'Contact for', 'type' => 'select', 'sql' => 'c.owner_type', 'options' => fn () => ['other' => 'Other'] + array_map(fn ($o) => $o['label'], ContactRepository::owners())],
            'owner_id' => ['label' => 'Owner ID', 'type' => 'text', 'where' => fn ($value) => ['c.owner_id = ?', [(int) $value]]],
            'is_primary' => ['label' => 'Primary', 'type' => 'select', 'sql' => 'c.is_primary', 'options' => ['1' => 'Yes', '0' => 'No']],
        ],
    ]],
    'search' => ['contact' => ['label' => 'Contacts', 'icon' => 'address-book', 'rebuild' => [ContactRepository::class, 'searchRows']]],
    'imports' => ['contacts' => ['label' => 'Contacts', 'icon' => 'address-book', 'description' => 'Import a separate contacts sheet after its vendors. Match owners by code or unambiguous name.',
        'permission' => 'contacts.import', 'entry_route' => 'contacts.index', 'columns' => ContactImport::columns(), 'validate' => [ContactImport::class, 'validate'], 'save' => [ContactImport::class, 'save']]],
];
