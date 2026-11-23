<?php
declare(strict_types=1);
namespace App\Modules\Receivables;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
abstract class ReceivableController extends Controller
{
 protected const KIND='';
 public function index(): void {$this->view('receivables::index',['title'=>t(ReceivableRepository::TITLES[static::KIND]),'kind'=>static::KIND]);}
 public function create(): void
 {
  $r=[];$kind=static::KIND;
  if($kind==='invoices' && !empty($_GET['ipc'])){$i=ReceivableRepository::find('ipcs',(int)$_GET['ipc'])??throw new HttpException(404,'IPC unavailable.');$r=['project_id'=>$i['project_id'],'progress_billing_id'=>$i['id'],'currency'=>$i['currency'],'subtotal'=>$i['this_amount'],'vat_rate'=>$i['vat_rate'],'description'=>'Invoice for '.$i['number']];}
  if($kind==='receipts' && !empty($_GET['invoice'])){$i=ReceivableRepository::find('invoices',(int)$_GET['invoice'])??throw new HttpException(404,'Invoice unavailable.');$r=['client_invoice_id'=>$i['id'],'amount'=>bcsub($i['total'],$i['collected_amount'],2),'description'=>'Collection for '.$i['number']];}
  if(!$r && !empty($_GET['project']))$r['project_id']=(int)$_GET['project'];$this->form($r,false);
 }
 private function form(array $r,bool $edit): void
 {
  $kind=static::KIND;$f=ReceivableRepository::fields($kind,$edit?'edit':'create');
  if($edit)foreach($kind==='receipts'?['client_invoice_id','account_id','method','cheque_id']:($kind==='ipcs'?['project_id','currency']:['project_id','progress_billing_id','currency']) as $key){if(isset($f[$key]['options'])){$v=$r[$key];$f[$key]['options']=$v?[$v=>$f[$key]['options'][$v]??(ReceivableRepository::references($kind,$r)[$key]['label']??t('Linked record'))]:[];}else $f[$key]['readonly']=true;}
  $this->view('receivables::form',['title'=>t(($edit?'Edit ':'New ').match($kind){'ipcs'=>'IPC draft','invoices'=>'client invoice draft','receipts'=>'collection draft'}),'record'=>$r,'fields'=>$f,'action'=>route('receivables.'.$kind.'.'.($edit?'update':'store'),$edit?['id'=>$r['id']]:[]),'button'=>t('Save draft'),'changeReason'=>$edit,'kind'=>$kind,'context'=>t(match($kind){'ipcs'=>'Enter cumulative work before VAT. The signed contract supplies VAT and retention. The last certified IPC determines previous work. For priced BOQ billing, load the project and enter cumulative milestone percentages; the work value and contract deductions are calculated. Advance recovery is an explicit deduction for this period, bounded by the contractual allowance. Attach papers and request internal approval before recording client submission.','invoices'=>'A certified IPC copies its period work, VAT, retention and advance recovery into the invoice. Otherwise enter a standalone subtotal and VAT. Keep one billing basis per project. Approval records an amount due without moving cash.','receipts'=>'Cash credits a safe and bank receipts credit a bank account after Finance approval. A whole cleared received cheque reuses its existing bank credit. Attach evidence and use a unique reference. Pending collections reserve the invoice remainder.'})]);
 }
 public function store(): void {$id=ReceivableRepository::save(static::KIND,$_POST);$this->redirect(route('receivables.'.static::KIND.'.show',['id'=>$id]));}
 public function edit(int $id): void {if(!ReceivableRepository::editable(static::KIND,$id))throw new HttpException(409,'Document locked.');$this->form(ReceivableRepository::find(static::KIND,$id),true);}
 public function update(int $id): void {ReceivableRepository::save(static::KIND,$_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('receivables.'.static::KIND.'.show',['id'=>$id]));}
 public function show(int $id): void {$kind=static::KIND;$r=ReceivableRepository::find($kind,$id)??throw new HttpException(404,'Document unavailable.');$access=[];foreach(['edit','submit','delete','export','send','certify','reverse'] as $v)$access[$v]=ReceivableRepository::find($kind,$id,$v)!==null;$access['invoice_create']=$kind==='ipcs' && can(ReceivableRepository::key('invoices','create')) && !ReceivableRepository::hasInvoice($id);$this->view('receivables::show',['title'=>$r['number'],'kind'=>$kind,'record'=>$r,'access'=>$access,'related'=>ReceivableRepository::related($kind,$r),'budget'=>$kind==='ipcs'?\App\Modules\Budgets\BudgetRepository::forProject((int)$r['project_id']):null]);}
 public function submit(int $id): void {$ap=ReceivableRepository::submit(static::KIND,$id);$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function delete(int $id): void {ReceivableRepository::delete(static::KIND,$id,(string)($_POST['reason']??''));$this->redirect(route('receivables.'.static::KIND.'.index'));}
 public function send(int $id): void {ReceivableRepository::send($id);$this->redirect(route('receivables.ipcs.show',['id'=>$id]));}
 public function certify(int $id): void {ReceivableRepository::clientDecision($id,(string)($_POST['decision']??''),(string)($_POST['date']??''),(string)($_POST['reason']??''));$this->redirect(route('receivables.ipcs.show',['id'=>$id]));}
 public function reverse(int $id): void {$ap=ReceivableRepository::reverse($id,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
 public function pdf(int $id): void {$kind=static::KIND;$r=ReceivableRepository::find($kind,$id)??throw new HttpException(404,'Document unavailable.');ReceivableRepository::find($kind,$id,'export')??throw new HttpException(403,'Export outside your scope.');$pdf=Pdf::make($kind==='ipcs'?'A4-L':'A4');$pdf->WriteHTML(View::partial('receivables::pdf',['kind'=>$kind,'record'=>$r]));Audit::log(ReceivableRepository::ENTITIES[$kind],$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$r['number'].'.pdf"');echo $pdf->Output('','S');}
}
