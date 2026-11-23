<?php
declare(strict_types=1);
namespace App\Modules\Accounting;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class JournalController extends Controller
{
 private function form(string $title,array $record,array $lines,string $action): void {$this->view('accounting::journal_form',['title'=>$title,'record'=>$record,'lines'=>$lines,'fields'=>JournalRepository::fields(),'action'=>$action,'accounts'=>GlAccountRepository::options(true),'partners'=>JournalRepository::partnerOptions(),'projects'=>JournalRepository::projectOptions(),'departments'=>JournalRepository::departmentOptions(),'analytics'=>FinanceSetupRepository::options('analytics')]);}
 /** Re-shows posted lines after a validation error so nothing typed is lost. */
 private function posted(): array {return array_values(array_filter((array)($_POST['lines']??[]),'is_array'));}
 public function create(): void {$this->form(t('New journal entry'),['journal'=>$_GET['journal']??'general'],[],route('gl.journals.store'));}
 public function store(): void {$id=JournalRepository::save($_POST,$this->posted());$this->redirect(route('gl.journals.show',['id'=>$id]));}
 public function show(int $id): void {$r=JournalRepository::find($id)??throw new HttpException(404,'Journal entry unavailable.');$this->view('accounting::journal',['title'=>$r['number'],'record'=>$r,'lines'=>JournalRepository::lines($id)]);}
 public function edit(int $id): void {if(!JournalRepository::editable($id))throw new HttpException(409,'Only manual drafts can be edited.');$r=JournalRepository::find($id);$lines=array_map(fn($l)=>$l+['partner'=>$l['partner_type']?$l['partner_type'].':'.$l['partner_id']:''],JournalRepository::lines($id));$this->form(t('Edit journal entry'),$r,$lines,route('gl.journals.update',['id'=>$id]));}
 public function update(int $id): void {JournalRepository::save($_POST,$this->posted(),$id);$this->redirect(route('gl.journals.show',['id'=>$id]));}
 public function delete(int $id): void {JournalRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('gl.index'));}
 public function submit(int $id): void {$a=JournalRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function reverse(int $id): void {$rid=JournalRepository::reverse($id,(string)($_POST['date']??''),(string)($_POST['reason']??''));$this->redirect(route('gl.journals.show',['id'=>$rid]));}
 public function pdf(int $id): void {$r=JournalRepository::find($id)??throw new HttpException(404,'Journal entry unavailable.');$pdf=Pdf::document('journal_entry',$r['number']);$pdf->WriteHTML(View::partial('accounting::journal_pdf',['record'=>$r,'lines'=>JournalRepository::lines($id)]));Audit::log('journal_entry',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_-]+/','-',$r['number']).'.pdf"');echo $pdf->Output('','S');}
}
