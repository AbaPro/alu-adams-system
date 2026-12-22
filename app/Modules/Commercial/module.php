<?php
use App\Modules\Commercial\{CommercialImport, LeadRepository, QuotationRepository};
$leadView = ['system_admin', 'commercial_director', 'sales', 'estimation', 'operation_manager', 'data_entry'];
$leadEdit = ['system_admin', 'commercial_director', 'sales', 'estimation', 'data_entry'];
$quoteView = ['system_admin', 'commercial_director', 'sales', 'estimation', 'finance_manager', 'accountant', 'operation_manager'];
$quoteEdit = ['system_admin', 'commercial_director', 'estimation'];
$scopes = ['sales' => 'own', 'estimation' => 'assigned'];
$leadColumns = [];
foreach (LeadRepository::fields() as $key => $f) { $leadColumns[$key] = ['label' => $f['label'], 'sql' => "r.`$key`", 'searchable' => str_contains($f['rules'], 'string'), 'visible' => in_array($key, ['code','name','client_id','sales_user_id','estimator_user_id','expected_value','due_at'], true)]; }
$leadColumns['client_id']['sql'] = [LeadRepository::class, 'clientNameSql']; $leadColumns['client_id']['searchable'] = true;
$leadColumns['sales_user_id']['sql'] = 's.name'; $leadColumns['estimator_user_id']['sql'] = 'e.name';
$leadColumns['expected_value']['type'] = 'money'; $leadColumns['due_at']['type'] = 'date';
$leadColumns['status'] = ['label' => 'Status', 'sql' => 'r.status', 'map' => array_map('t', LeadRepository::STATUSES)];
$quoteColumns = ['number' => ['label' => 'Quotation number', 'sql' => 'q.number', 'searchable' => true], 'revision' => ['label' => 'Revision', 'sql' => 'q.revision'],
    'lead' => ['label' => 'Project name', 'sql' => 'l.name', 'searchable' => true], 'date' => ['label' => 'Quotation date', 'sql' => 'q.date', 'type' => 'date'],
    'valid_until' => ['label' => 'Valid until', 'sql' => 'q.valid_until', 'type' => 'date'], 'total' => ['label' => 'Total', 'sql' => 'q.total', 'type' => 'money'], 'status' => ['label' => 'Status', 'sql' => 'q.status', 'map' => array_map('t', QuotationRepository::STATUSES)]];
$itemColumns = ['number' => ['label' => 'Quotation number', 'sql' => 'q.number'], 'revision' => ['label' => 'Revision', 'sql' => 'q.revision']];
foreach (QuotationRepository::itemFields() as $key => $f) {
    $itemColumns[$key] = ['label' => $f['label'], 'sql' => "i.`$key`", 'searchable' => in_array($key, ['description','unit'], true)];
    if (in_array($key, ['qty','width_mm','height_mm','length_mm','min_area_m2','qty_override'], true)) { $itemColumns[$key]['type'] = 'qty'; }
    if ($key === 'pricing_basis') { $itemColumns[$key]['map'] = array_map('t', QuotationRepository::BASES); }
    if ($key === 'unit_price') { $itemColumns[$key]['type'] = 'money'; }
}
$itemColumns['product_id']['sql'] = fn () => QuotationRepository::productCodeSql();
$itemColumns['area_m2'] = ['label' => 'Area per piece (m²)', 'sql' => 'i.area_m2', 'type' => 'qty'];
$itemColumns['calculated_qty'] = ['label' => 'Calculated quantity', 'sql' => 'i.calculated_qty', 'type' => 'qty'];
$itemColumns['total'] = ['label' => 'Line total', 'sql' => 'i.total', 'type' => 'money'];
return [
 'key' => 'commercial', 'name' => 'Commercial', 'order' => 180,
 'menu' => [
    ['group' => 'commercial', 'label' => 'Leads', 'icon' => 'briefcase', 'route' => 'leads.index', 'permission' => 'leads.view', 'order' => 1],
    ['group' => 'commercial', 'label' => 'Quotations', 'icon' => 'file-invoice', 'route' => 'quotations.index', 'permission' => 'quotations.view', 'parent_routes' => ['leads.index'], 'order' => 2]],
 'permissions' => [
    'leads.view' => ['View leads', 'roles' => $leadView, 'role_scopes' => $scopes], 'leads.create' => ['Create leads', 'roles' => ['system_admin','commercial_director','sales','data_entry'], 'role_scopes' => ['sales' => 'own']],
    'leads.assign_estimator' => ['Assign an estimator to accessible leads', 'roles' => ['system_admin','commercial_director','sales'], 'role_scopes' => ['sales'=>'own'], 'sensitive' => true],
    'leads.edit' => ['Edit leads and assignments', 'roles' => $leadEdit, 'role_scopes' => $scopes], 'leads.delete' => ['Delete unused leads', 'roles' => ['system_admin','commercial_director'], 'sensitive' => true],
    'leads.export' => ['Export leads', 'roles' => array_values(array_diff($leadView, ['data_entry'])), 'role_scopes' => $scopes], 'leads.import' => ['Import leads', 'roles' => ['system_admin','commercial_director','data_entry'], 'sensitive' => true],
    'quotations.view' => ['View quotations and prices', 'roles' => $quoteView, 'role_scopes' => $scopes], 'quotations.create' => ['Create quotations and revisions', 'roles' => $quoteEdit, 'role_scopes' => ['estimation' => 'assigned']],
    'quotations.edit' => ['Edit draft quotations, items and documents', 'roles' => $quoteEdit, 'role_scopes' => ['estimation' => 'assigned']],
    'quotations.submit' => ['Submit quotations for commercial approval', 'roles' => $quoteEdit], 'quotations.approve' => ['Approve quotations for sending (global workflow authority)', 'roles' => ['system_admin','commercial_director'], 'sensitive' => true],
    'quotations.send' => ['Record quotation sending and client decisions', 'roles' => ['system_admin','commercial_director','estimation'], 'role_scopes' => ['estimation' => 'assigned']],
    'quotations.export' => ['Export quotations and items', 'roles' => $quoteView, 'role_scopes' => $scopes], 'quotations.import' => ['Import items into draft quotations', 'roles' => $quoteEdit, 'sensitive' => true]],
 'routes' => [
    ['GET','/leads','LeadController@index','leads.view','leads.index'], ['GET','/leads/create','LeadController@create','leads.create','leads.create'], ['POST','/leads','LeadController@store','leads.create','leads.store'],
    ['GET','/leads/{id}','LeadController@show','leads.view','leads.show'], ['GET','/leads/{id}/edit','LeadController@edit','leads.edit','leads.edit'], ['POST','/leads/{id}','LeadController@update','leads.edit','leads.update'],
    ['POST','/leads/{id}/delete','LeadController@destroy','leads.delete','leads.delete'], ['POST','/leads/{id}/lost','LeadController@lost','leads.edit','leads.lost'],
    ['GET','/quotations','QuotationController@index','quotations.view','quotations.index'],
    ['GET','/leads/{id}/quotations/create','QuotationController@create','quotations.create','quotations.create'], ['POST','/leads/{id}/quotations','QuotationController@store','quotations.create','quotations.store'],
    ['GET','/quotations/{id}','QuotationController@show','quotations.view','quotations.show'], ['GET','/quotations/{id}/edit','QuotationController@edit','quotations.edit','quotations.edit'], ['POST','/quotations/{id}','QuotationController@update','quotations.edit','quotations.update'],
    ['GET','/quotations/{id}/items/create','QuotationController@createItem','quotations.edit','quotations.items.create'], ['POST','/quotations/{id}/items','QuotationController@storeItem','quotations.edit','quotations.items.store'],
    ['GET','/quotations/{id}/items/{link}/edit','QuotationController@editItem','quotations.edit','quotations.items.edit'], ['POST','/quotations/{id}/items/{link}','QuotationController@updateItem','quotations.edit','quotations.items.update'], ['POST','/quotations/{id}/items/{link}/delete','QuotationController@deleteItem','quotations.edit','quotations.items.delete'],
    ['POST','/quotations/{id}/submit','QuotationController@submit','quotations.submit','quotations.submit'], ['POST','/quotations/{id}/send','QuotationController@send','quotations.send','quotations.send'],
    ['POST','/quotations/{id}/decide','QuotationController@decide','quotations.send','quotations.decide'], ['POST','/quotations/{id}/revise','QuotationController@revise','quotations.create','quotations.revise'], ['GET','/quotations/{id}/pdf','QuotationController@pdf','quotations.export','quotations.pdf']],
 'attachments' => [
    'lead' => ['view' => 'leads.view', 'manage' => 'leads.edit', 'exists' => fn ($id) => LeadRepository::find($id) !== null, 'can_manage' => fn ($id) => LeadRepository::find($id,'leads.edit') !== null],
    'quotation' => ['view' => 'quotations.view', 'manage' => 'quotations.edit', 'exists' => fn ($id) => QuotationRepository::find($id) !== null, 'can_manage' => fn ($id) => QuotationRepository::editable($id) !== null]],
 'lists' => [
    'leads' => ['title' => 'Leads','permission' => 'leads.view','export_permission' => 'leads.export','id' => 'r.id','from' => 'leads r JOIN users s ON s.id=r.sales_user_id LEFT JOIN users e ON e.id=r.estimator_user_id',
        'where' => function () { [$sql,$p] = LeadRepository::scope(); return ["r.deleted_at IS NULL AND ($sql)",$p]; }, 'export_scope' => fn () => LeadRepository::scope('leads.export'), 'columns' => $leadColumns, 'default_sort' => ['code','asc'], 'row_url' => fn ($r) => route('leads.show',['id'=>$r['__id']]),
        'filters' => ['status' => ['label'=>'Status','type'=>'select','sql'=>'r.status','options'=>LeadRepository::STATUSES], 'due_at'=>['label'=>'Estimation due date','type'=>'date_range','sql'=>'r.due_at'], 'estimator_user_id'=>['label'=>'Assigned estimator','type'=>'select','sql'=>'r.estimator_user_id','options'=>fn()=>LeadRepository::referenceOptions('users')]]],
    'quotations' => ['title'=>'Quotations','permission'=>'quotations.view','export_permission'=>'quotations.export','id'=>'q.id','from'=>'quotations q JOIN leads l ON l.id=q.lead_id',
        'where'=> function () { [$sql,$p]=QuotationRepository::scope(); return ["q.deleted_at IS NULL AND l.deleted_at IS NULL AND ($sql)",$p]; }, 'export_scope'=>fn()=>QuotationRepository::scope('quotations.export'), 'columns'=>$quoteColumns,'default_sort'=>['number','desc'],'row_url'=>fn($r)=>route('quotations.show',['id'=>$r['__id']]),
        'filters'=>['status'=>['label'=>'Status','type'=>'select','sql'=>'q.status','options'=>QuotationRepository::STATUSES],'valid_until'=>['label'=>'Valid until','type'=>'date_range','sql'=>'q.valid_until'],'lead_id'=>['label'=>'Lead ID','type'=>'text','where'=>fn($v)=>['q.lead_id=?',[(int)$v]]]]],
    'quotation_items' => ['title'=>'Quotation items','permission'=>'quotations.view','export_permission'=>'quotations.export','id'=>'i.id','from'=>'quotation_items i JOIN quotations q ON q.id=i.quotation_id JOIN leads l ON l.id=q.lead_id',
        'where'=>function () { [$sql,$p]=QuotationRepository::scope(); return ["i.deleted_at IS NULL AND q.deleted_at IS NULL AND l.deleted_at IS NULL AND ($sql)",$p]; },'export_scope'=>fn()=>QuotationRepository::scope('quotations.export'),'columns'=>$itemColumns,'default_sort'=>['description','asc'],'extra_select'=>['quotation_id'=>'q.id'],'row_url'=>fn($r)=>route('quotations.show',['id'=>$r['quotation_id']]),
        'filters'=>['quotation_id'=>['label'=>'Quotation ID','type'=>'text','where'=>fn($v)=>['q.id=?',[(int)$v]]]]]],
 'search' => ['lead'=>['label'=>'Leads','icon'=>'briefcase','rebuild'=>[LeadRepository::class,'searchRows'],'visibility'=>[LeadRepository::class,'searchVisibility']], 'quotation'=>['label'=>'Quotations','icon'=>'file-invoice','rebuild'=>[QuotationRepository::class,'searchRows'],'visibility'=>[QuotationRepository::class,'searchVisibility']]],
 'imports' => [
    'leads'=>['label'=>'Leads','icon'=>'briefcase','description'=>'Client enquiries, sales owners and estimator assignments. Import users and clients first.','permission'=>'leads.import','entry_route'=>'leads.index','columns'=>CommercialImport::columns(),'validate'=>[CommercialImport::class,'validate'],'save'=>[CommercialImport::class,'save']],
    'quotation_items'=>['label'=>'Quotation items','icon'=>'file-invoice','description'=>'Items for an existing editable draft quotation and revision. Pricing basis area, length, perimeter or piece calculates the billed quantity from pieces and sizes; manual (or blank) uses the quantity column. Totals are calculated.','permission'=>'quotations.import','entry_route'=>'quotations.index','columns'=>CommercialImport::itemColumns(),'validate'=>[CommercialImport::class,'validateItem'],'save'=>[CommercialImport::class,'saveItem']]],
 'settings'=>['quotations.reminder_days'=>['group'=>'alarms','type'=>'list','label'=>'Quotation expiry reminder days','default'=>[7,3,1,0],'help'=>'Whole days before expiry, 0–365. Empty disables reminders.'], 'numbering.lead'=>['group'=>'numbering','type'=>'string','label'=>'Lead codes','default'=>'L-{seq:4}'],'numbering.quotation'=>['group'=>'numbering','type'=>'string','label'=>'Quotation numbers','default'=>'Q-{yyyy}-{seq:4}']],
 'approval_types'=>['quotation'=>['label'=>'Quotation','steps'=>[['permission'=>'quotations.approve','label'=>'Commercial approval']],
    'on_approve'=>fn($a)=>QuotationRepository::decide($a,'approved'),'on_reject'=>fn($a)=>QuotationRepository::decide($a,'rejected'),'on_cancel'=>fn($a)=>QuotationRepository::decide($a,'draft')]],
 'alarms'=>['quotation_expiring'=>['label'=>'Quotation expiring','check'=>[QuotationRepository::class,'alarmItems']]],
 'cron'=>['quotations:expire'=>['every'=>60,'label'=>'Expire sent quotations past validity','run'=>fn()=>QuotationRepository::expireDue() . ' expired']],
'deadlines'=>['lead_estimation'=>['rows'=>[LeadRepository::class,'deadlineRows']],'quotation_validity'=>['rows'=>[QuotationRepository::class,'deadlineRows']]],
];
