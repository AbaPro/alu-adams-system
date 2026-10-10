<?php
declare(strict_types=1);
namespace App\Modules\Delivery;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class DeliveryController extends Controller
{
 public function index(): void {$this->view('delivery::index',['title'=>t('Delivery notes')]);}
 public function create(): void {$this->view('receiving::form',['title'=>t('New delivery note'),'record'=>['work_order_id'=>(int)($_GET['work_order_id']??0),'date'=>date('Y-m-d'),'expected_at'=>date('Y-m-d\T12:00',strtotime('+1 day'))],'fields'=>DeliveryRepository::fields(),'action'=>route('delivery.store'),'button'=>t('Create draft delivery'),'changeReason'=>true]);}
 public function store(): void {$id=DeliveryRepository::create($_POST,(string)($_POST['reason']??''));$this->redirect(route('delivery.show',['id'=>$id]));}
 public function show(int $id): void {$r=DeliveryRepository::find($id)??throw new HttpException(404,'Delivery note unavailable.');$access=[];foreach(['edit','submit','delete','receive','export'] as $v)$access[$v]=DeliveryRepository::find($id,$v)!==null;$this->view('delivery::show',['title'=>$r['number'],'record'=>$r,'items'=>DeliveryRepository::items($id),'reports'=>DeliveryRepository::reports($id),'authorization'=>DeliveryRepository::authorization($id),'access'=>$access,'eligible'=>$r['status']==='draft'&&$access['edit']?DeliveryRepository::eligible($id):[]]);}
 public function add(int $id): void {DeliveryRepository::add($id,(array)($_POST['units']??[]),(string)($_POST['reason']??''));$this->redirect(route('delivery.show',['id'=>$id]));}
 public function remove(int $id,int $line): void {DeliveryRepository::remove($id,$line,(string)($_POST['reason']??''));$this->redirect(route('delivery.show',['id'=>$id]));}
 public function delete(int $id): void {DeliveryRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('delivery.index'));}
 public function submit(int $id): void {$a=DeliveryRepository::submit($id,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$a]));}
 public function receiveForm(int $id): void {$r=DeliveryRepository::find($id,'receive')??throw new HttpException(404,'Delivery unavailable.');$this->view('delivery::receive',['title'=>t('Record site receiving').' · '.$r['number'],'record'=>$r,'items'=>array_filter(DeliveryRepository::items($id),fn($l)=>$l['status']!=='received')]);}
 public function receive(int $id): void {$c=DeliveryRepository::createReceipt($id,(array)($_POST['units']??[]),(string)($_POST['outcome']??''),(string)($_POST['receiver_name']??''),(string)($_POST['notes']??''),(string)($_POST['reason']??''));$this->redirect(route('delivery.receipts.show',['id'=>$c]));}
 public function receipt(int $id): void {$c=DeliveryRepository::receipt($id)??throw new HttpException(404,'Site report unavailable.');$this->view('delivery::receipt',['title'=>$c['number'],'record'=>$c,'items'=>DeliveryRepository::receiptItems($id),'authorization'=>DeliveryRepository::authorization($id,true),'editable'=>DeliveryRepository::editable($id,true),'canExport'=>DeliveryRepository::receipt($id,'export')!==null]);}
 public function submitReceipt(int $id): void {$a=DeliveryRepository::submitReceipt($id,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$a]));}
 public function deleteReceipt(int $id): void {$c=DeliveryRepository::receipt($id)??throw new HttpException(404,'Report unavailable.');DeliveryRepository::deleteReceipt($id,(string)($_POST['reason']??''));$this->redirect(route('delivery.show',['id'=>$c['delivery_note_id']]));}
 public function pdf(int $id): void {$this->paper($id,false);}
 public function receiptPdf(int $id): void {$this->paper($id,true);}
 private function paper(int $id,bool $receipt): void {$r=($receipt?DeliveryRepository::receipt($id,'export'):DeliveryRepository::find($id,'export'))??throw new HttpException(404,'Document outside export scope.');$entity=$receipt?'delivery_receipt':'delivery_note';$pdf=Pdf::document($entity,$r['number']);$pdf->WriteHTML(View::partial('delivery::pdf',['record'=>$r,'items'=>$receipt?DeliveryRepository::receiptItems($id):DeliveryRepository::items($id),'authorization'=>DeliveryRepository::authorization($id,$receipt),'receipt'=>$receipt]));Audit::log($entity,$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_-]/','-',$r['number']).'.pdf"');echo $pdf->Output('','S');}
}
