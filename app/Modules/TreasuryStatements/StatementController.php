<?php
declare(strict_types=1);
namespace App\Modules\TreasuryStatements;
use App\Core\{Controller,HttpException,Pdf,View,Audit};
final class StatementController extends Controller
{
 public function index(): void {$this->view('treasurystatements::index',['title'=>t('Bank statements and cash counts')]);}
 public function create(): void {$this->view('finance::form',['title'=>t('New statement or cash count'),'fields'=>StatementRepository::fields(),'record'=>[],'action'=>route('treasury_statements.store'),'button'=>t('Save statement'),'context'=>t('Enter the bank statement or signed cash count balances. Add and match its movements before requesting independent Finance approval. No money is posted by reconciliation.')]);}
 public function edit(int $id): void {$r=StatementRepository::find($id,'edit')??throw new HttpException(404,'Statement unavailable.');if($r['status']!=='draft')throw new HttpException(409,'Only drafts can change.');$this->view('finance::form',['title'=>t('Edit statement or cash count'),'fields'=>StatementRepository::fields('edit'),'record'=>$r,'action'=>route('treasury_statements.update',['id'=>$id]),'button'=>t('Save statement'),'changeReason'=>true,'context'=>t('Correct the declared balances and reference. Remove movement lines before changing the account or period.')]);}
 public function update(int $id): void {StatementRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('treasury_statements.show',['id'=>$id]));}
 public function store(): void {$id=StatementRepository::save($_POST);$this->redirect(route('treasury_statements.show',['id'=>$id]));}
 public function show(int $id): void {$r=StatementRepository::find($id)??throw new HttpException(404,'Statement unavailable.');$this->view('treasurystatements::show',['title'=>$r['number'],'record'=>$r,'totals'=>StatementRepository::totals($r),'lines'=>StatementRepository::lines($id),'movements'=>StatementRepository::movements($r)]);}
 public function addLine(int $id): void {StatementRepository::addLine($id,$_POST);$this->redirect(route('treasury_statements.show',['id'=>$id]));}
 public function removeLine(int $id,int $line): void {StatementRepository::removeLine($id,$line,(string)($_POST['reason']??''));$this->redirect(route('treasury_statements.show',['id'=>$id]));}
 public function fill(int $id): void {StatementRepository::fillCash($id);$this->redirect(route('treasury_statements.show',['id'=>$id]));}
 public function submit(int $id): void {$ap=StatementRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function reopen(int $id): void {$ap=StatementRepository::submit($id,true,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function pdf(int $id): void {$r=StatementRepository::find($id,'export')??throw new HttpException(404,'Statement unavailable.');$pdf=Pdf::make('A4-L');$pdf->WriteHTML(View::partial('treasurystatements::details',['print'=>true,'record'=>$r,'totals'=>StatementRepository::totals($r),'lines'=>StatementRepository::lines($id)]));Audit::log('treasury_statement',$id,'export',null,['format'=>'pdf']);$pdf->Output('statement-'.$id.'.pdf','D');}
}
