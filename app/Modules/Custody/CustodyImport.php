<?php
declare(strict_types=1);
namespace App\Modules\Custody;
use App\Core\HttpException;
final class CustodyImport
{
    public static function columns(bool $child=false): array
    {
        $labels=$child?['custody_id'=>'Advance record number','kind'=>'Settlement type (expense/return)','date'=>'Settlement document date','amount'=>'Amount','expense_category'=>'Expense category (optional for return)','description'=>'Expense or cash return details']:['user_id'=>'Employee record number','account_id'=>'Safe record number','amount'=>'Advance amount','given_at'=>'Advance document date','settle_by'=>'Settlement due date','project_id'=>'Project record number (optional)','budget_line_id'=>'Budget line record number (optional without project)','purpose'=>'Purpose of advance'];
        $out=[];foreach($labels as $key=>$label)$out[$key]=['label'=>$label,'required'=>!str_contains($label,'optional'),'aliases'=>[$key]];return $out;
    }
    public static function validate(array $row,bool $child=false): array
    {
        try{if($child){$id=(int)($row['custody_id']??0);unset($row['custody_id']);CustodyRepository::previewSettlement($id,$row);}else CustodyRepository::preview($row);return [];}catch(HttpException $e){return ['document'=>$e->getMessage()];}
    }
    public static function save(array $row,bool $child=false): int
    {
        if($child){$id=(int)($row['custody_id']??0);unset($row['custody_id']);CustodyRepository::previewSettlement($id,$row);return CustodyRepository::saveSettlement($id,$row);}
        CustodyRepository::preview($row);return CustodyRepository::save($row);
    }
}
