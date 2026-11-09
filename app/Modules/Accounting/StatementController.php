<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
final class StatementController extends Controller
{
 public function index(): void {$this->view('accounting::reports',['title'=>t('Financial statements')]);}
 public function show(string $kind): void
 {
  $report=ReportRepository::report($kind,$_GET);$format=(string)($_GET['format']??'');
  if($format===''){$this->view('accounting::report',['title'=>t($report['title']),'report'=>$report,'accounts'=>GlAccountRepository::options(),'projects'=>JournalRepository::projectOptions(),'departments'=>JournalRepository::departmentOptions()]);return;}
  if(!can('gl.reports.export'))throw new HttpException(403,'You cannot export financial statements.');
  if(!in_array($format,['csv','xlsx','pdf'],true))throw new HttpException(400,'Unknown export format.');
  Audit::log('export',null,'export',null,['report'=>$kind,'format'=>$format,'params'=>$report['params']]);
  $name=$kind.'-'.$report['params']['to'].'.'.$format;$headers=array_map('t',array_values($report['columns']));
  $rows=array_map(fn($r)=>array_map(fn($k)=>(string)($r[$k]??''),array_keys($report['columns'])),$report['rows']);
  if($format==='csv'){header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="'.$name.'"');$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$headers);foreach($rows as $r)fputcsv($out,$r);fclose($out);exit;}
  if($format==='xlsx'){$w=new XlsxWriter();$w->openToBrowser($name);$w->addRow(Row::fromValues($headers,(new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('2B2B2B')));foreach($report['rows'] as $i=>$r){$values=[];foreach(array_keys($report['columns']) as $k){$v=$r[$k]??'';$values[]=in_array($k,$report['money'],true) && $v!==''?(float)$v:(string)$v;}$w->addRow(Row::fromValues($values,!empty($r['_style'])?(new Style())->setFontBold():null));}$w->close();exit;}
  $pdf=Pdf::make(count($headers)>5?'A4-L':'A4');$pdf->SetTitle(t($report['title']));$pdf->WriteHTML(View::partial('accounting::report_pdf',['report'=>$report]));$pdf->Output($name,'D');exit;
 }
}
