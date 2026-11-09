<?php
declare(strict_types=1);
namespace App\Modules\Projects;
use App\Core\{DB,Permission};
/**
 * Phase 7.8: one place answering "how much can we still ask the client for, what did we collect, and how far
 * are supply and installation". Read-only; figures come from the approved records of each module.
 * Money needs company-wide (all scope) progress billing and invoice access; partial scopes see progress only.
 */
final class ProjectSummaryRepository
{
 public const SUPPLIED=['received_on_site','installed','handed_over'];
 public const INSTALLED=['installed','handed_over'];
 public const PRODUCED=['ready','shipped','received_on_site','installed','handed_over'];
 public static function moneyAllowed(): bool {return Permission::scope('finance.ipcs.view')==='all' && Permission::scope('finance.invoices.view')==='all';}
 public static function progress(int $projectId): array {
  $r=DB::one("SELECT COUNT(*) AS total,SUM(u.status IN('".implode("','",self::PRODUCED)."')) AS produced,SUM(u.status IN('".implode("','",self::SUPPLIED)."')) AS supplied,SUM(u.status IN('".implode("','",self::INSTALLED)."')) AS installed,SUM(u.status='handed_over') AS handed_over FROM project_item_units u JOIN project_items i ON i.id=u.project_item_id WHERE i.project_id=? AND i.deleted_at IS NULL AND u.deleted_at IS NULL",[$projectId]);
  $total=(int)$r['total'];$pct=fn($n)=>$total?bcdiv(bcmul((string)(int)$n,'100',4),(string)$total,1):'0.0';
  return ['total'=>$total,'produced'=>(int)$r['produced'],'supplied'=>(int)$r['supplied'],'installed'=>(int)$r['installed'],'handed_over'=>(int)$r['handed_over'],'produced_pct'=>$pct($r['produced']),'supplied_pct'=>$pct($r['supplied']),'installed_pct'=>$pct($r['installed']),'handed_pct'=>$pct($r['handed_over'])];
 }
 public static function money(int $projectId): ?array {
  $c=DB::one("SELECT number,value,original_value,currency,retention_pct,advance_payment_pct,status FROM contracts WHERE project_id=? AND deleted_at IS NULL AND status<>'cancelled' ORDER BY id DESC LIMIT 1",[$projectId]);if(!$c)return null;
  $ipc=DB::one("SELECT COALESCE(MAX(gross_amount),0) AS certified,COALESCE(SUM(retention),0) AS retention,COALESCE(SUM(advance_recovery),0) AS advance FROM progress_billings WHERE project_id=? AND status='certified' AND deleted_at IS NULL",[$projectId]);
  $pending=DB::value("SELECT COALESCE(MAX(gross_amount),0) FROM progress_billings WHERE project_id=? AND status IN('pending','ready','submitted') AND deleted_at IS NULL",[$projectId]);
  $inv=DB::one("SELECT COALESCE(SUM(total),0) AS invoiced,COALESCE(SUM(collected_amount),0) AS collected FROM client_invoices WHERE project_id=? AND status IN('approved','partially_paid','paid') AND deleted_at IS NULL",[$projectId]);
  $lg=DB::value("SELECT COALESCE(SUM(amount),0) FROM letters_of_guarantee WHERE project_id=? AND status='active' AND deleted_at IS NULL",[$projectId]);
  $f=fn($v)=>bcadd((string)$v,'0',2);$value=$f($c['value']);$certified=$f($ipc['certified']);
  return ['contract'=>$c['number'],'currency'=>$c['currency'],'value'=>$value,'original_value'=>$f($c['original_value']??$c['value']),'certified'=>$certified,'certified_pct'=>bccomp($value,'0',2)?bcdiv(bcmul($certified,'100',4),$value,1):'0.0','in_review'=>$f($pending),'remaining'=>bcsub($value,$certified,2),'retention'=>$f($ipc['retention']),'advance_recovered'=>$f($ipc['advance']),'invoiced'=>$f($inv['invoiced']),'collected'=>$f($inv['collected']),'outstanding'=>bcsub($f($inv['invoiced']),$f($inv['collected']),2),'guarantees'=>$f($lg)];
 }
}
