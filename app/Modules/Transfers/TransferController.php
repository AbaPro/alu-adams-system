<?php
declare(strict_types=1);
namespace App\Modules\Transfers;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
final class TransferController extends Controller
{
 public function index(): void {$this->view('transfers::list',['title'=>t('Transfers'),'kind'=>'transfers','list'=>'transfers']);}
 public function create(): void {$this->form([],false);}
 private function form(array $r,bool $edit): void {$f=TransferRepository::fields('finance.transfers.'.($edit?'edit':'create'));if($edit){$f['from_account_id']['options']=[$r['from_account_id']=>$r['from_code'].' · '.$r['currency']];$f['destination']['options']=[$r['destination']=>$r['destination']==='internal'?'Company account (same currency)':'Saved beneficiary'];if($r['to_account_id'])$f['to_account_id']['options']=[$r['to_account_id']=>$r['to_code'].' · '.$r['currency']];if($r['beneficiary_id'])$f['beneficiary_id']['options']=[$r['beneficiary_id']=>$r['beneficiary_name']];}$this->view('transfers::form',['title'=>t($edit?'Edit transfer draft':'New transfer'),'record'=>$r,'fields'=>$f,'beneficiaries'=>BeneficiaryRepository::options(),'action'=>route($edit?'transfers.update':'transfers.store',$edit?['id'=>$r['id']]:[]),'changeReason'=>$edit]);}
 public function store(): void {$id=TransferRepository::save($_POST);$this->redirect(route('transfers.show',['id'=>$id]));}
 public function edit(int $id): void {if(!TransferRepository::editable($id))throw new HttpException(409,'Transfer locked.');$this->form(TransferRepository::find($id),true);}
 public function update(int $id): void {TransferRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('transfers.show',['id'=>$id]));}
 public function show(int $id): void {$r=TransferRepository::find($id)??throw new HttpException(404,'Transfer unavailable.');$access=[];foreach(['edit','submit','delete','export'] as $v)$access[$v]=TransferRepository::find($id,'finance.transfers.'.$v)!==null;$this->view('transfers::transfer',['title'=>$r['number'],'record'=>$r,'access'=>$access]);}
 public function submit(int $id): void {$a=TransferRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function delete(int $id): void {TransferRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('transfers.index'));}
 public function pdf(int $id): void {$r=TransferRepository::find($id)??throw new HttpException(404,'Transfer unavailable.');TransferRepository::find($id,'finance.transfers.export')??throw new HttpException(403,'Transfer export outside your scope.');$pdf=Pdf::make('A4');$pdf->WriteHTML(View::partial('transfers::pdf',['record'=>$r]));Audit::log('transfer',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="transfer-order-'.$id.'.pdf"');echo $pdf->Output('','S');}
}
