<?php
declare(strict_types=1);
namespace App\Modules\FinanceReports;
use App\Core\{Controller,HttpException,Flash};

final class ReportController extends Controller
{
    public function index(): void {$this->view('finance_reports::index',['title'=>t('Finance reports')]);}
    public function show(string $kind): void
    {
        $report=ReportRepository::REPORTS[$kind]??throw new HttpException(404,'Report unavailable.');
        if(!can($report[1]))throw new HttpException(403,'Access to the source records is required.');
        $this->view('finance_reports::report',['title'=>t($report[0]),'help'=>t($report[2]),'kind'=>$kind]);
    }
    public function repair(int $id): void
    {
        ReportRepository::repair($id,(string)($_POST['reason']??''));
        Flash::set('success',t('Account balance checked against the ledger.'));
        $this->redirect(route('finance.reports.show',['kind'=>'accounts']));
    }
}
