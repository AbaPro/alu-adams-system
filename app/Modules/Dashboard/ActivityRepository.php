<?php
declare(strict_types=1);
namespace App\Modules\Dashboard;
use App\Core\{DB,Permission};
/** Cross-module accountability metadata; never select JSON, justifications, IP or paper content. */
final class ActivityRepository
{
 public static function scope(string $verb='view_all'): array {
  [$q,$p]=Permission::scopeSql('hr.activity.view_all',['owner'=>'a.user_id','department'=>'u.department_id']);
  if($verb!=='view_all'){[$x,$xp]=Permission::scopeSql('hr.activity.'.$verb,['owner'=>'a.user_id','department'=>'u.department_id']);$q="($q) AND ($x)";$p=[...$p,...$xp];}return [$q,$p];
 }
 public static function actors(): array {[$q,$p]=self::scope();return array_column(DB::all("SELECT DISTINCT a.user_id,COALESCE(u.name,'Former user') AS name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE a.user_id IS NOT NULL AND ($q) ORDER BY name",$p),'name','user_id');}
 public static function actions(): array {[$q,$p]=self::scope();$values=array_column(DB::all('SELECT DISTINCT a.action FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE '.$q.' ORDER BY a.action',$p),'action');return array_combine($values,array_map(fn($v)=>t(ucfirst(str_replace('_',' ',$v))),$values))?:[];}
 public static function entities(): array {[$q,$p]=self::scope();$values=array_column(DB::all('SELECT DISTINCT a.entity_type FROM audit_log a LEFT JOIN users u ON u.id=a.user_id WHERE '.$q.' ORDER BY a.entity_type',$p),'entity_type');return array_combine($values,array_map(fn($v)=>t(ucfirst(str_replace('_',' ',$v))),$values))?:[];}
 public static function definition(): array {return ['title'=>'People activity','permission'=>'hr.activity.view_all','export_permission'=>'hr.activity.export','from'=>'audit_log a LEFT JOIN users u ON u.id=a.user_id','id'=>'a.id','where'=>fn()=>self::scope(),'export_scope'=>fn()=>self::scope('export'),'default_sort'=>['when','desc'],'columns'=>[
  'when'=>['label'=>'When','sql'=>'a.created_at','type'=>'datetime'],'actor'=>['label'=>'Person','sql'=>"COALESCE(u.name,'System / former user')",'searchable'=>true],'action'=>['label'=>'Action','sql'=>'a.action','searchable'=>true],'entity'=>['label'=>'Record type','sql'=>'a.entity_type','searchable'=>true],'record'=>['label'=>'Record ID','sql'=>'a.entity_id']],
  'filters'=>['actor'=>['label'=>'Person','type'=>'select','sql'=>'a.user_id','options'=>fn()=>self::actors()],'action'=>['label'=>'Action','type'=>'select','sql'=>'a.action','options'=>fn()=>self::actions()],'entity'=>['label'=>'Record type','type'=>'select','sql'=>'a.entity_type','options'=>fn()=>self::entities()],'when'=>['label'=>'Activity date','type'=>'date_range','sql'=>'a.created_at']]];}
}
