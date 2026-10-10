<?php
declare(strict_types=1);
namespace App\Modules\Dashboard;
use App\Core\{Approval, Auth, DB, Modules, Permission};
final class DashboardRepository
{
    public static function stats(): array
    {
        [$waiting,$p]=Approval::waitingForMeSql();
        return ['users'=>Permission::scope('users.view')==='all' ? (int)DB::value('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL AND is_active=1') : null,
            'roles'=>can('roles.view') ? (int)DB::value('SELECT COUNT(*) FROM roles WHERE deleted_at IS NULL') : null,
            'unread'=>(int)DB::value('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL',[Auth::id()]),
            'pending_approvals'=>(int)(can('approvals.view_all') ? DB::value("SELECT COUNT(*) FROM approvals WHERE status='pending'") : DB::value("SELECT COUNT(*) FROM approvals a WHERE a.status='pending' AND (a.requested_by=? OR ($waiting))",[Auth::id(),...$p]))];
    }
    public static function deadlines(): array
    {
        $rows=[];
        foreach (Modules::collect('deadlines') as $def) { foreach (($def['rows'])() as $r) { $rows[$r['key']]=$r; } }
        [$waiting,$p]=Approval::waitingForMeSql();
        foreach (DB::all("SELECT a.id,a.title,s.due_at FROM approvals a JOIN approval_steps s ON s.approval_id=a.id AND s.status='pending' WHERE ($waiting) AND s.due_at<=?",[...$p,date('Y-m-d 23:59:59',strtotime('+14 days'))]) as $a) {
            $rows['approval:' . $a['id']]=['key'=>'approval:' . $a['id'],'title'=>t('Approval due') . ': ' . $a['title'],'date'=>substr($a['due_at'],0,10),'status'=>t('Pending'),'url'=>route('approvals.show',['id'=>$a['id']])];
        }
        $rows=array_values($rows); usort($rows,fn($a,$b)=>[$a['date'],$a['title']]<=>[$b['date'],$b['title']]); return $rows;
    }
}
