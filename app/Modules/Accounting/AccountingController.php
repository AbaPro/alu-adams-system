<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Controller,Flash};
final class AccountingController extends Controller
{
 public function index(): void {$this->view('accounting::index',['title'=>t('Accounting'),'summary'=>ReportRepository::summary(),'lock'=>JournalRepository::lockDate()]);}
 public function lines(): void {$this->view('accounting::list',['title'=>t('General ledger'),'list'=>'gl_lines','help'=>t('Every posted journal line. Filter by account, period, project, department or partner type and export the result.')]);}
 public function exceptions(): void {$this->view('accounting::list',['title'=>t('Posting exceptions'),'list'=>'gl_exceptions','help'=>t('Approved documents that could not be journaled. Fix the posting map or the account, then post again; otherwise record them with a manual entry.')]);}
 public function sync(): void {$r=AutoPostingRepository::sync();Flash::set(isset($r['disabled'])?'warning':'success',isset($r['disabled'])?t('Automatic posting is turned off in Settings → Accounting.'):t('Automatic posting finished').': '.$r['posted'].' '.t('posted').', '.$r['failed'].' '.t('waiting'));$this->redirect(route('gl.index'));}
}
