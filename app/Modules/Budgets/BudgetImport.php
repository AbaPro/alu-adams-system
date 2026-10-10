<?php
declare(strict_types=1);
namespace App\Modules\Budgets;
use App\Core\HttpException;
use App\Modules\Materials\MaterialRepository;
final class BudgetImport
{
    public static function columns(): array
    {
        $c=['project_code'=>['label'=>'Project code','required'=>true,'help'=>'Project with an existing editable draft budget.']];
        foreach (BudgetRepository::lineFields() as $k=>$f) { $c[$k]=['label'=>$f['label'],'required'=>str_contains($f['rules'],'required') && $k!=='warn_pct','aliases'=>[$k]]; }
        $c['material_id']['help']='Accessible active material code, or leave blank.'; $c['warn_pct']['help']='Empty uses budget.warn_pct.'; return $c;
    }
    private static function input(array $row): array
    {
        $id=BudgetRepository::resolveProjectBudget(trim((string)($row['project_code'] ?? '')));
        if (!$id || !BudgetRepository::editable($id)) { throw new HttpException(422,'Choose a project with an accessible draft budget.'); }
        $code=trim((string)($row['material_id'] ?? '')); $row['material_id']=$code!=='' ? MaterialRepository::resolve($code) : null;
        if ($code!=='' && !$row['material_id']) { throw new HttpException(422,'Material is missing or inaccessible.'); }
        foreach (['description','unit','category'] as $k) { if (isset($row[$k]) && is_scalar($row[$k])) { $row[$k]=(string)$row[$k]; } }
        if (($row['warn_pct'] ?? '')==='') { $row['warn_pct']=setting('budget.warn_pct',80); }
        return [$id,$row];
    }
    public static function validate(array $row, array &$ctx): array
    {
        try { [$id,$d]=self::input($row); BudgetRepository::validateLine($d); return []; } catch (HttpException $e) { return ['budget'=>$e->getMessage()]; }
    }
    public static function save(array $row, array &$ctx): int { [$id,$d]=self::input($row); return BudgetRepository::saveLine($id,$d); }
}
