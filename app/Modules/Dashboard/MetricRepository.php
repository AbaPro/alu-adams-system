<?php
declare(strict_types=1);
namespace App\Modules\Dashboard;
use App\Core\{DB,HttpException,ListQuery,Permission};
/** Read-only current counts. Source definitions remain authoritative for every permission and join. */
final class MetricRepository
{
 public const AREAS=['commercial'=>'Commercial','projects'=>'Projects','technical'=>'Technical office','warehouse'=>'Supply chain','production'=>'Production and site','finance'=>'Finance','hr'=>'HR'];
 // list, area, label, condition, owner map, source route, counting unit, definition
 public const METRICS=[
  'open_leads'=>['leads','commercial','Open leads',"r.status IN ('new','estimating','quoted')",'r.created_by','leads.index','Leads','New, estimating or quoted leads; won and lost excluded.'],
  'quotes_pending'=>['quotations','commercial','Quotations awaiting approval',"q.status='pending'",'q.created_by','quotations.index','Quotation revisions','Pending quotation revisions, including each separately recorded revision.'],
  'active_projects'=>['projects','projects','Active projects',"r.status='active'",'r.created_by','projects.index','Projects','Projects currently marked active.'],
  'wo_pending'=>['work_orders','technical','Work orders awaiting approval',"r.status='pending'",'r.created_by','work_orders.index','Work order revisions','Pending work-order revisions; no physical progress inferred.'],
  'pr_pending'=>['purchase_requests','warehouse','Purchase requests awaiting approval',"r.status='pending'",'r.created_by','purchase_requests.index','Purchase requests','Purchase requests currently awaiting approval.'],
  'po_approved'=>['purchase_orders','warehouse','Approved purchase orders',"r.status='approved'",'r.created_by','purchase_orders.index','Purchase orders','Approved order records; this count does not measure undelivered quantity.'],
  'production_open'=>['production_units','production','Unfinished discipline assignments',"r.status<>'ready'",'r.created_by','production.index','Unit and discipline assignments','Each unit/discipline assignment counts once; the same physical unit may appear in several disciplines.'],
  'delivery_open'=>['delivery_notes','production','Deliveries awaiting site receiving',"r.status IN ('dispatched','disputed')",'r.created_by','delivery.index','Delivery notes','Dispatched or disputed notes; partially received notes remain outstanding.'],
  'bills_overdue'=>['finance_report_payables','finance','Overdue vendor bills',"r.due_date<CURRENT_DATE",'r.created_by','finance.reports.index','Vendor bills','Positive current outstanding approved bills due before today; no currency amounts are combined.'],
  'invoices_overdue'=>['finance_report_receivables','finance','Overdue client invoices',"r.due_date<CURRENT_DATE",'r.created_by','finance.reports.index','Client invoices','Positive current outstanding approved invoices due before today.'],
  'custody_overdue'=>['finance_report_advances','finance','Overdue employee advances',"r.settle_by<CURRENT_DATE",'r.created_by','finance.reports.index','Employee advances','Open advances with positive current outstanding balance and settlement due before today.'],
  'employees_active'=>['employees','hr','Active employees',"r.status='active'",'r.user_id','employees.index','Employees','Active employment records, including employees without login accounts.'],
  'contracts_ending'=>['employee_contracts','hr','Employment contracts ending within 30 days',"r.status='active' AND c.status='signed' AND c.end_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE,INTERVAL 30 DAY)",'r.user_id','employees.index','Employment contracts','Signed fixed-term contracts for active employees ending today through 30 days; expired and indefinite periods excluded.'],
  'clearance_open'=>['resignations','hr','Incomplete employee clearance',"c.status<>'cleared'",'r.user_id','employees.exits','Resignations','All incomplete live resignations, including future and overdue last working days.'],
 ];
 public static function available(bool $export=false): array {
  $key='dashboard.kpis.'.($export?'export':'view');if(!can('dashboard.kpis.view')||!can($key))return [];$out=[];
  foreach(self::METRICS as $id=>$m){if(!self::sourceAllowed($id,$export))continue;$def=ListQuery::definition($m[0]);try{ListQuery::authorize($def,$export);}catch(HttpException $e){if($e->status===403)continue;throw $e;}$out[$id]=$m;}return $out;
 }
 private static function sourceAllowed(string $id,bool $export): bool {
  $kind=match($id){'bills_overdue'=>'bills','invoices_overdue'=>'invoices','custody_overdue'=>'custodies',default=>null};
  if(!$kind)return true;return can('finance.'.$kind.'.view')&&can('finance.view_balances')&&(!$export||can('finance.'.$kind.'.export'));
 }
 private static function reportScope(string $key,string $owner): array {
  // Unsupported department/assignment relationships conservatively fall back to the source owner.
  return Permission::scopeSql($key,['owner'=>$owner]);
 }
 public static function definition(bool $export=false): array {
  $parts=[];$params=[];foreach(self::available($export) as $id=>$m){
   [$list,$area,$title,$condition,$owner,$route,$unit,$help]=$m;$def=ListQuery::definition($list);[$q,$p]=ListQuery::baseWhere($def,$export);
   [$v,$vp]=self::reportScope('dashboard.kpis.view',$owner);$q="($q) AND ($condition) AND ($v)";$p=[...$p,...$vp];
   if($export){[$x,$xp]=self::reportScope('dashboard.kpis.export',$owner);$q.=" AND ($x)";$p=[...$p,...$xp];}
   $parts[]='SELECT ? AS metric_key,? AS area,? AS metric,(SELECT COUNT(DISTINCT '.$def['id'].') FROM '.$def['from'].' WHERE '.$q.') AS value,? AS unit,? AS definition';
   $params=[...$params,$id,$area,t($title),...$p,t($unit),t($help)];
  }
  $sql=$parts?implode(' UNION ALL ',$parts):"SELECT '' AS metric_key,'' AS area,'' AS metric,0 AS value,'' AS unit,'' AS definition WHERE 1=0";
  return ['key'=>'operational_kpis','title'=>t('Operational KPI report'),'permission'=>'dashboard.kpis.view','export_permission'=>'dashboard.kpis.export','from'=>'('.$sql.') k','id'=>'k.metric_key','where'=>'1=1','where_params'=>$params,'columns'=>[
   'area'=>['label'=>t('Area'),'sql'=>'k.area','map'=>array_map('t',self::AREAS)],'metric'=>['label'=>t('Indicator'),'sql'=>'k.metric'],'value'=>['label'=>t('Current count'),'sql'=>'k.value'],'unit'=>['label'=>t('Counting unit'),'sql'=>'k.unit'],'definition'=>['label'=>t('Definition'),'sql'=>'k.definition']],
   'default_sort'=>['area','asc'],'filters'=>['area'=>['label'=>t('Area'),'type'=>'select','sql'=>'k.area','options'=>self::AREAS]]];
 }
 public static function params(array $in): array {
  $area=$in['area']??'';if(!is_string($area)||($area!==''&&!isset(self::AREAS[$area])))throw new HttpException(422,'Choose a valid report area.');return ['f'=>['area'=>$area],'length'=>100];
 }
 public static function rows(array $in=[],bool $export=false): array {if(!can('dashboard.kpis.view')||($export&&!can('dashboard.kpis.export')))throw new HttpException(403,'KPI permission required.');$def=self::definition($export);$p=self::params($in);[$q,$params]=ListQuery::baseWhere($def);if($p['f']['area']!==''){$q.=' AND k.area=?';$params[]=$p['f']['area'];}return DB::all('SELECT k.* FROM '.$def['from'].' WHERE '.$q.' ORDER BY k.area,k.metric_key',$params);}
 public static function links(array $rows): array {$links=[];foreach($rows as $r){$m=self::METRICS[$r['metric_key']];$links[$r['metric_key']]=route($m[5]);}return $links;}
}
