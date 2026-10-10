<?php
declare(strict_types=1);
namespace App\Modules\Stages;
use App\Core\{HttpException, Validator};
use App\Modules\Projects\ProjectRepository;
final class StageImport
{
    public static function columns(): array
    {
        $c=[]; foreach (StageRepository::fields() as $k=>$f) { $c[$k]=['label'=>$f['label'],'required'=>str_contains($f['rules'],'required'),'aliases'=>[$k]]; }
        $c['project_id']['label']='Project code'; $c['owner_user_id']['help']='Active project member username/email/name.'; $c['stage_key']['help']='Stage key: ' . implode(', ',array_keys(ProjectRepository::STAGES)); return $c;
    }
    private static function input(array $row): array
    {
        $p=ProjectRepository::resolve(trim((string)($row['project_id'] ?? ''))); $u=ProjectRepository::resolveReference('users',trim((string)($row['owner_user_id'] ?? '')));
        if (!$p || !$u) { throw new HttpException(422,'Accessible project and active stage owner are required.'); }
        $row['project_id']=$p; $row['owner_user_id']=$u;
        foreach (['planned_start','due_at'] as $k) { if (isset($row[$k]) && is_numeric($row[$k])) { $row[$k]=\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$row[$k])->format('Y-m-d'); } }
        return $row;
    }
    public static function validate(array $row, array &$ctx): array
    {
        try {
            $d=self::input($row); [$clean,$errors]=Validator::make($d,array_map(fn($f)=>$f['rules'],StageRepository::fields()));
            if (($d['due_at'] ?? '')<($d['planned_start'] ?? '')) { $errors['due_at']='Due date cannot precede start.'; }
            if (!isset(StageRepository::owners($d['project_id'])[$d['owner_user_id']])) { $errors['owner_user_id']='Choose an active member of this project.'; }
            if (!ProjectRepository::find($d['project_id'],StageRepository::PREFIX . 'plan')) { $errors['project_id']='Project is outside planning scope.'; }
            $key=$d['project_id'] . ':' . ($d['stage_key'] ?? ''); if (isset($ctx['stages'][$key])) { $errors['stage_key']='Stage repeated in this file.'; } $ctx['stages'][$key]=true;
            foreach (StageRepository::forProject($d['project_id']) as $s) { if ($s['stage_key']===($d['stage_key'] ?? null)) { $errors['stage_key']='Stage already has a plan.'; } }
            return $errors;
        } catch (HttpException $e) { return ['stage'=>$e->getMessage()]; }
    }
    public static function save(array $row, array &$ctx): int { $errors=self::validate($row,$ctx); if ($errors) { throw new HttpException(422,implode(' ',$errors)); } return StageRepository::save(self::input($row)); }
}
