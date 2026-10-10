<?php
declare(strict_types=1);
namespace App\Modules\Mto;

use App\Core\{Audit,Auth,DB,HttpException};
use App\Modules\Technical\{SubmittalRepository as S,TechnicalRepository as T};

final class MtoPrerequisiteRepository
{
    public static function options(int $project): array
    {
        if (!can(S::PREFIX.'view')) return [];
        [$q,$p]=S::scope();
        return array_column(DB::all("SELECT r.id,CONCAT(s.number,' · Rev ',r.revision,' · ',r.title) AS label FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.project_id=? AND r.deleted_at IS NULL AND s.deleted_at IS NULL AND r.is_current=1 AND r.status IN('approved','approved_as_noted') AND ($q) ORDER BY s.number",[$project,...$p]),'label','id');
    }

    public static function links(int $mto): array
    {
        MtoRepository::find($mto)??throw new HttpException(404,'MTO not found.');
        $rows=DB::all('SELECT submittal_id FROM mto_submittals WHERE mto_id=? ORDER BY id',[$mto]);
        return array_map(function($row) {
            $s=can(S::PREFIX.'view')?S::find((int)$row['submittal_id']):null;
            return ['id'=>(int)$row['submittal_id'],'record'=>$s];
        },$rows);
    }

    public static function save(int $mto,array $ids,string $reason): void
    {
        MtoRepository::reason($reason);
        if(!can(S::PREFIX.'view')) throw new HttpException(403,'Submittal view access is required to change approval links.');
        DB::transaction(function()use($mto,$ids,$reason){
            $r=MtoRepository::find($mto,MtoRepository::PREFIX.'edit',true)??throw new HttpException(404,'MTO not found.');
            MtoRepository::draft($r);
            if(count($ids)>200) throw new HttpException(422,'Select at most 200 submittals.');
            $selected=[];
            foreach($ids as $id) {
                if ((!is_int($id)&&!is_string($id))||!ctype_digit((string)$id)||(int)$id<1) throw new HttpException(422,'Choose valid approved submittals.');
                $s=can(S::PREFIX.'view')?S::find((int)$id,'',true):null;
                if (!$s||(int)$s['project_id']!==(int)$r['project_id']||!$s['is_current']||!in_array($s['status'],['approved','approved_as_noted'],true)) {
                    throw new HttpException(422,'Choose accessible current approved submittals from this project.');
                }
                $selected[(int)$id]=(int)$id;
            }
            if(count($selected)>200) throw new HttpException(422,'Select at most 200 submittals.');
            $old=array_map('intval',array_column(DB::all('SELECT submittal_id FROM mto_submittals WHERE mto_id=? FOR UPDATE',[$mto]),'submittal_id'));
            foreach($old as $id) if(!S::find($id)) $selected[$id]=$id;
            DB::run('DELETE FROM mto_submittals WHERE mto_id=?',[$mto]);
            foreach($selected as $id) DB::insert('mto_submittals',['mto_id'=>$mto,'submittal_id'=>$id,'created_by'=>Auth::id()]);
            Audit::updated('mto',$mto,['submittal_ids'=>json_encode($old)],['submittal_ids'=>json_encode(array_values($selected))],$reason);
        });
    }

    /** Recheck current consultant authority at submission AND final approval, under the project lock. */
    public static function requireReady(array $r): void
    {
        T::requireSignedContract((int)$r['project_id']);
        $links=DB::all('SELECT submittal_id FROM mto_submittals WHERE mto_id=? ORDER BY submittal_id FOR UPDATE',[$r['id']]);
        $drawing=false;
        foreach($links as $link) {
            $s=DB::one('SELECT r.*,s.type,s.deleted_at AS series_deleted FROM submittals r JOIN submittal_series s ON s.id=r.series_id WHERE r.id=? FOR UPDATE',[$link['submittal_id']]);
            if (!$s||$s['deleted_at']||$s['series_deleted']||(int)$s['project_id']!==(int)$r['project_id']||!$s['is_current']||!in_array($s['status'],['approved','approved_as_noted'],true)) {
                throw new HttpException(409,'A linked submittal is no longer current and approved. Withdraw and update the MTO links.');
            }
            $drawing=$drawing||$s['type']==='shop_drawing';
        }
        if (!$drawing) throw new HttpException(422,'Link the current consultant-approved shop drawings and applicable submittals before MTO approval.');
    }

    public static function copy(int $source,int $target): void
    {
        foreach(DB::all('SELECT submittal_id FROM mto_submittals WHERE mto_id=? ORDER BY id FOR UPDATE',[$source]) as $r) {
            DB::insert('mto_submittals',['mto_id'=>$target,'submittal_id'=>$r['submittal_id'],'created_by'=>Auth::id()]);
        }
    }
}
