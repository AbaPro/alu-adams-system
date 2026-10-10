<?php
declare(strict_types=1);
namespace App\Modules\Orders;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class PurchaseOrderController extends Controller
{
 private function reason(): string {return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason'];}
 private function orderBack(int $id): void {$this->redirect(route('purchase_orders.show',['id'=>$id]));}
 public function index(): void {$this->view('orders::index',['title'=>t('Purchase orders')]);}
 public function assignPickup(int $id): void {CollectionRepository::create($id,(int)($_POST['representative_id']??0),(string)($_POST['reference']??''),(string)($_POST['notes']??''),$this->reason());$this->orderBack($id);}
 public function collectPickup(int $id,int $collection): void {$r=CollectionRepository::find($collection,true)??throw new HttpException(404,'Pickup unavailable.');if((int)$r['po_id']!==$id)throw new HttpException(404,'Pickup unavailable.');CollectionRepository::collect($collection,$this->reason());$this->orderBack($id);}
 public function deletePickup(int $id,int $collection): void {$r=CollectionRepository::find($collection,true)??throw new HttpException(404,'Pickup unavailable.');if((int)$r['po_id']!==$id)throw new HttpException(404,'Pickup unavailable.');CollectionRepository::delete($collection,$this->reason());$this->orderBack($id);}
 public function create(): void {$this->view('orders::form',['title'=>t('New purchase order'),'record'=>['rfq_source'=>(int)($_GET['rfq_id']??0)],'fields'=>PurchaseOrderRepository::fields(true)]);}
 public function store(): void {$this->orderBack(PurchaseOrderRepository::create($_POST));}
 public function edit(int $id): void {if(!PurchaseOrderRepository::editable($id))throw new HttpException(409,'Order locked.');$f=PurchaseOrderRepository::fields(true);unset($f['rfq_source']);$this->view('orders::form',['title'=>t('Edit purchase order'),'record'=>PurchaseOrderRepository::find($id),'fields'=>$f]);}
 public function update(int $id): void {PurchaseOrderRepository::update($id,$_POST,$this->reason());$this->orderBack($id);}
 public function show(int $id): void {$r=PurchaseOrderRepository::find($id)??throw new HttpException(404,'Order not found.');$access=[];foreach(['edit','submit','cancel','delete','export'] as $v)$access[$v]=PurchaseOrderRepository::find($id,PurchaseOrderRepository::PREFIX.$v)!==null;$this->view('orders::show',['title'=>$r['number'],'record'=>$r,'lines'=>PurchaseOrderRepository::lines($id),'access'=>$access]);}
 public function submit(int $id): void {$a=PurchaseOrderRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function cancel(int $id): void {PurchaseOrderRepository::cancel($id,$this->reason());$this->orderBack($id);}
 public function delete(int $id): void {PurchaseOrderRepository::delete($id,$this->reason());$this->redirect(route('purchase_orders.index'));}
 public function pdf(int $id): void {$r=PurchaseOrderRepository::find($id)??throw new HttpException(404,'Order not found.');if(!PurchaseOrderRepository::find($id,PurchaseOrderRepository::PREFIX.'export'))throw new HttpException(403,'Order export outside your scope.');$pdf=Pdf::make('A4');$pdf->WriteHTML(View::partial('orders::pdf',['record'=>$r,'lines'=>PurchaseOrderRepository::lines($id)]));Audit::log('purchase_order',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="purchase-order-'.$id.'.pdf"');echo $pdf->Output('','S');}
}
