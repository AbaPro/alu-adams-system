<?php
declare(strict_types=1);
namespace App\Modules\Technical;
use App\Core\HttpException;
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Outputs\OutputRepository;
final class TechnicalImport
{
    public static function columns(string $kind): array
    {
        $f=$kind==='visits' ? VisitRepository::fields() : SubmittalRepository::fields(); $c=[];
        foreach ($f as $k=>$v) { $c[$k]=['label'=>$v['label'],'required'=>str_contains($v['rules'],'required'),'aliases'=>[$k]]; }
        $c['project_id']['label']='Project code'; if ($kind==='visits') { $c['zone_id']['label']='Zone code'; $c['visited_by']['help']='Active project team username/email/name.'; $c['measurements_ok']['help']='Leave false. Add measurements and confirm them on the visit later.'; } return $c;
    }
    private static function input(array $r, string $kind): array
    {
        $r['project_id']=P::resolve(trim((string)($r['project_id'] ?? ''))) ?? throw new HttpException(422,'Accessible project code is required.');
        if ($kind==='visits') {
            $z=trim((string)($r['zone_id'] ?? '')); $r['zone_id']=$z==='' ? null : OutputRepository::resolveZone($r['project_id'],$z); if ($z!=='' && !$r['zone_id']) { throw new HttpException(422,'Zone does not belong to this project.'); }
            $r['visited_by']=P::resolveReference('users',trim((string)($r['visited_by'] ?? ''))) ?? throw new HttpException(422,'Active visitor is required.');
            if (!in_array(strtolower(trim((string)($r['measurements_ok'] ?? ''))),['','0','1','false','true','no','yes'],true)) { throw new HttpException(422,'Use true/false or yes/no for measurements confirmation.'); }
            $r['measurements_ok']=in_array(strtolower(trim((string)($r['measurements_ok'] ?? ''))),['1','true','yes'],true) ? 1 : 0;
        }
        foreach ([$kind==='visits' ? 'date' : 'response_due_at'] as $k) { if (isset($r[$k]) && is_numeric($r[$k])) { $r[$k]=\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$r[$k])->format('Y-m-d'); } } return $r;
    }
    public static function validate(array $r, array &$ctx, string $kind): array
    {
        try { $d=self::input($r,$kind); $repo=$kind==='visits' ? VisitRepository::class : SubmittalRepository::class; TechnicalRepository::canCreate($d['project_id'],$repo::PREFIX . 'create'); [, $errors]=$repo::validate($d); if ($kind==='visits' && $d['measurements_ok']) { $errors['measurements_ok']='Confirm only after recording measurements on the visit.'; } return $errors; } catch (HttpException $e) { return ['record'=>$e->getMessage()]; }
    }
    public static function save(array $r, array &$ctx, string $kind): int { $e=self::validate($r,$ctx,$kind); if ($e) { throw new HttpException(422,implode(' ',$e)); } $repo=$kind==='visits' ? VisitRepository::class : SubmittalRepository::class; return $repo::save(self::input($r,$kind)); }
}
