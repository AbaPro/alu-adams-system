<?php
declare(strict_types=1);
namespace App\Modules\Employees;
use App\Core\HttpException;
final class EmployeeImport
{
    public static function columns(): array {
        $labels=['code'=>'Employee code','name'=>'Employee name','user_id'=>'Linked login username','national_id'=>'National ID / passport','phone'=>'Phone','department_id'=>'Department name','position'=>'Position','hire_date'=>'Hire date','manager_user_id'=>'Reporting manager username','notes'=>'Employment notes','reason'=>'Reason'];$cols=[];
        foreach($labels as $k=>$label)$cols[$k]=['label'=>$label,'required'=>in_array($k,['code','name','hire_date','reason']),'aliases'=>[$k]];return $cols;
    }
    private static function input(array $row): array {
        // Reference resolution belongs in the repository; no SQL outside repositories.
        return EmployeeRepository::importInput($row);
    }
    public static function validate(array $row,array &$ctx): array {
        try{$in=self::input($row);[, $e]=EmployeeRepository::validate($in);\App\Modules\WorkOrders\WorkOrderRepository::reason((string)($row['reason']??''));}
        catch(HttpException $x){return ['record'=>$x->getMessage()];}
        foreach(['code','user_id'] as $key){$v=mb_strtolower((string)($in[$key]??''));if($v==='')continue;if(isset($ctx[$key][$v]))$e[$key]='Repeated employee code or login in the file.';$ctx[$key][$v]=true;}return $e;
    }
    public static function save(array $row,array &$ctx): int {$e=self::validate($row,$ctx);if($e)throw new HttpException(422,implode(' ',$e));return EmployeeRepository::save(self::input($row),(string)$row['reason']);}
}
