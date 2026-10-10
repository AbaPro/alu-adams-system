<?php
declare(strict_types=1);
namespace App\Modules\Technical;
use App\Core\{Auth, DB, HttpException, Permission};
use App\Modules\Projects\ProjectRepository as P;
final class TechnicalRepository
{
    /** Caller holds the project lock; inspect authority without exposing contract values. */
    public static function requireSignedContract(int $project): void
    {
        if (!DB::one("SELECT id FROM contracts WHERE project_id=? AND status='signed' AND deleted_at IS NULL FOR UPDATE",[$project])) {
            throw new HttpException(409,'Record the signed project contract before releasing technical work.');
        }
    }
    public static function scope(string $permission, string $alias = 'r'): array
    {
        if (Permission::scope($permission)==='assigned') { [$q,$p]=P::scope($permission,'tp'); return ["EXISTS(SELECT 1 FROM projects tp WHERE tp.id=$alias.project_id AND tp.deleted_at IS NULL AND ($q))",$p]; }
        return Permission::scopeSql($permission,['owner'=>"$alias.created_by"]);
    }
    public static function project(int $id, bool $active = true): array
    {
        $p=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL FOR UPDATE',[$id]) ?? throw new HttpException(404,'Project not found.');
        if ($active && $p['status']!=='active') { throw new HttpException(409,'Technical changes require an active project.'); } return $p;
    }
    public static function canCreate(int $project, string $permission): void
    {
        if (!can($permission)) { throw new HttpException(403,'You cannot create this technical record.'); }
        $visible=P::find($project);
        if (!$visible || !P::find($project,$permission)) { throw new HttpException(404,'Project is outside your creation scope.'); }
        if ($visible['status']!=='active') { throw new HttpException(409,'Technical creation requires an active project.'); }
    }
    public static function projectNameSql(): string
    {
        [$q,$p]=P::scope('projects.view','tp'); foreach ($p as $v) { $q=preg_replace('/\?/',(string)(int)$v,$q,1); }
        return "(SELECT CONCAT(tp.code,' · ',tp.name) FROM projects tp WHERE tp.id=r.project_id AND tp.deleted_at IS NULL AND ($q))";
    }
    public static function members(int $project): array
    {
        return array_column(DB::all('SELECT u.id,u.name FROM users u JOIN projects p ON p.id=? WHERE u.is_active=1 AND u.deleted_at IS NULL AND p.deleted_at IS NULL AND (u.id=p.project_manager_id OR u.id=p.operation_manager_id OR EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id=u.id AND pm.deleted_at IS NULL)) ORDER BY u.name',[$project]),'name','id');
    }
    public static function referenceGuard(string $table, int $id, array $except = []): void
    {
        foreach (DB::all('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',[$table]) as $fk) {
            if (in_array($fk['TABLE_NAME'],$except,true)) { continue; }
            $target=str_replace('`','``',$fk['TABLE_NAME']); $column=str_replace('`','``',$fk['COLUMN_NAME']);
            if (DB::value("SELECT 1 FROM `$target` WHERE `$column`=? LIMIT 1 FOR UPDATE",[$id])) { throw new HttpException(409,'Linked business records lock this record.'); }
        }
    }
    public static function projectOptions(string $table, string $permission): array
    {
        if (!in_array($table,['site_visits','submittals'],true)) { throw new \InvalidArgumentException('Unknown technical table.'); }
        [$q,$p]=self::scope($permission); $name=self::projectNameSql(); return array_column(DB::all("SELECT DISTINCT r.project_id AS id,COALESCE(($name),'Restricted project') AS label FROM `$table` r JOIN projects p ON p.id=r.project_id WHERE r.deleted_at IS NULL AND p.deleted_at IS NULL AND ($q) ORDER BY label",$p),'label','id');
    }
    public static function recipients(array $r, string $permission, bool $submittal = true): array
    {
        $ids=$submittal ? [$r['created_by']] : [$r['visited_by'],$r['created_by']];
        $project=DB::one('SELECT * FROM projects WHERE id=? AND deleted_at IS NULL',[$r['project_id']]); if (!$project) { return []; }
        $engineers=DB::all("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='technical_office' AND u.is_active=1 AND u.deleted_at IS NULL AND EXISTS(SELECT 1 FROM project_members pm WHERE pm.project_id=? AND pm.user_id=u.id AND pm.deleted_at IS NULL)",[$r['project_id']]);
        $ids=array_unique([...$ids,...array_column($engineers,'id'),$project['project_manager_id'],$project['operation_manager_id']]); $to=[];
        foreach ($ids as $uid) {
            $u=DB::one('SELECT u.id,r.is_super,rp.scope AS role_scope,up.effect,up.scope AS override_scope FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN permissions pe ON pe.`key`=? LEFT JOIN role_permissions rp ON rp.permission_id=pe.id AND rp.role_id=r.id LEFT JOIN user_permissions up ON up.permission_id=pe.id AND up.user_id=u.id AND (up.expires_at IS NULL OR up.expires_at>NOW()) WHERE u.id=? AND u.is_active=1 AND u.deleted_at IS NULL',[$permission,$uid]);
            if (!$u || (!$u['is_super'] && $u['effect']==='deny')) { continue; } $scope=$u['effect']==='grant' ? ($u['override_scope'] ?: ($u['role_scope'] ?? 'all')) : $u['role_scope'];
            $assigned=in_array((int)$uid,[(int)$project['created_by'],(int)$project['project_manager_id'],(int)$project['operation_manager_id']],true) || DB::value('SELECT id FROM project_members WHERE project_id=? AND user_id=? AND deleted_at IS NULL',[$r['project_id'],$uid]);
            if ($u['is_super'] || $scope==='all' || ($scope==='assigned' && $assigned) || (in_array($scope,['own','department'],true) && (int)$r['created_by']===(int)$uid)) { $to[]=(int)$uid; }
        } sort($to); return $to;
    }
}
