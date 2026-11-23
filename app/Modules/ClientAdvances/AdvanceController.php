<?php
declare(strict_types=1);
namespace App\Modules\ClientAdvances;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
use App\Modules\Receivables\ReceivableRepository as R;
final class AdvanceController extends Controller
{
 public function index(): void {$this->view('clientadvances::index',['title'=>t('Customer advances')]);}
 private function form(array $r=[]): void {$edit=(bool)$r;$this->view('finance::form',['title'=>t($edit?'Edit customer advance':'New customer advance'),'record'=>$r,'fields'=>AdvanceRepository::fields($edit?'edit':'create'),'action'=>route($edit?'client_advances.update':'client_advances.store',$edit?['id'=>$r['id']]:[]),'button'=>t('Save draft'),'changeReason'=>$edit,'context'=>t('Record money received before an invoice. Finance approval creates a customer advance balance. Applying it to an invoice later moves no additional cash.')]);}
 public function create(): void {$this->form();}
 public function edit(int $id): void {$r=AdvanceRepository::find($id,'edit')??throw new HttpException(404,'Advance unavailable.');if($r['status']!=='draft')throw new HttpException(409,'Only drafts can change.');$this->form($r);}
 public function store(): void {$id=AdvanceRepository::save($_POST);$this->redirect(route('client_advances.show',['id'=>$id]));}
 public function update(int $id): void {AdvanceRepository::save($_POST,$id);$this->redirect(route('client_advances.show',['id'=>$id]));}
 public function show(int $id): void {$r=AdvanceRepository::find($id)??throw new HttpException(404,'Advance unavailable.');$this->view('clientadvances::show',['title'=>$r['number'],'record'=>$r,'applications'=>AdvanceRepository::applications($id),'available'=>$r['status']==='posted'?AdvanceRepository::available($id):'0.00','invoices'=>R::options('invoices',['approved','partially_paid'])]);}
 public function submit(int $id): void {$ap=AdvanceRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function reverse(int $id): void {$ap=AdvanceRepository::submit($id,true,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function apply(int $id): void {$ap=AdvanceRepository::apply($id,(int)($_POST['invoice_id']??0),(string)($_POST['amount']??''),(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function reverseApplication(int $id): void {$ap=AdvanceRepository::reverseApplication($id,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function pdf(int $id): void {$r=AdvanceRepository::find($id,'export')??throw new HttpException(404,'Advance unavailable.');$pdf=Pdf::make();$pdf->WriteHTML(View::partial('clientadvances::details',['record'=>$r,'print'=>true,'available'=>$r['status']==='posted'?AdvanceRepository::available($id):'0.00']));Audit::log('customer_advance',$id,'export',null,['format'=>'pdf']);$pdf->Output('customer-advance-'.$id.'.pdf','D');}
}
