<?php
declare(strict_types=1);
namespace App\Modules\Outputs;
use App\Core\{HttpException};
use App\Modules\Projects\ProjectRepository as P;
use App\Modules\Products\ProductRepository;
final class OutputImport
{
    public static function columns(): array
    {
        $c=[]; foreach (OutputRepository::fields() as $k=>$f) { $c[$k]=['label'=>$f['label'],'required'=>str_contains($f['rules'],'required'),'aliases'=>[$k],'help'=>$f['help'] ?? '']; }
        $c['project_id']['label']='Project code'; $c['zone_id']['label']='Zone code'; $c['product_id']['label']='Product code'; $c['finish_id']['label']='Finish code'; return $c;
    }
    private static function input(array $r): array
    {
        $r['project_id']=P::resolve(trim((string)($r['project_id'] ?? ''))) ?? throw new HttpException(422,'Accessible project code is required.');
        $zone=trim((string)($r['zone_id'] ?? '')); $r['zone_id']=null;
        if ($zone!=='') { $r['zone_id']=OutputRepository::resolveZone($r['project_id'],$zone) ?? throw new HttpException(422,'Zone must belong to this project.'); }
        $r['product_id']=ProductRepository::resolve(trim((string)($r['product_id'] ?? ''))) ?? throw new HttpException(422,'Accessible product code is required.');
        $finish=trim((string)($r['finish_id'] ?? '')); $r['finish_id']=$finish==='' ? null : ProductRepository::resolveReference('finishes',$finish);
        if ($finish!=='' && !$r['finish_id']) { throw new HttpException(422,'Unknown finish.'); } return $r;
    }
    public static function validate(array $r, array &$ctx): array
    {
        try { $d=self::input($r); [, $errors]=OutputRepository::validate($d);
            if (!P::find($d['project_id'],OutputRepository::PREFIX . 'create') || !can(OutputRepository::PREFIX . 'create')) { $errors['project_id']='Project is outside output creation scope.'; }
            $key=$d['project_id'] . ':' . ($d['zone_id'] ?? 0) . ':' . mb_strtolower(trim((string)($d['item_code'] ?? ''))); if (isset($ctx['outputs'][$key])) { $errors['item_code']='Output repeated in this file.'; } $ctx['outputs'][$key]=true; return $errors;
        } catch (HttpException $e) { return ['output'=>$e->getMessage()]; }
    }
    public static function save(array $r, array &$ctx): int { $errors=self::validate($r,$ctx); if ($errors) { throw new HttpException(422,implode(' ',$errors)); } return OutputRepository::save(self::input($r)); }
}
