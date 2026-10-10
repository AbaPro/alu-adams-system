<?php
declare(strict_types=1);
namespace App\Modules\Receiving;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
use App\Modules\Inventory\StockRepository as S;
final class ReceivingController extends Controller
{
 private function reason(): string {return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason'];}
 public function index(): void {$this->view('receiving::list',['title'=>t('Goods receipts'),'list'=>'goods_receipts','kind'=>'receipt']);}
 public function create(): void {$this->view('receiving::form',['title'=>t('New goods receipt'),'record'=>['po_id'=>(int)($_GET['po_id']??0)],'fields'=>ReceiptRepository::fields(),'action'=>route('receipts.store'),'button'=>t('Save receipt draft')]);}
 public function store(): void {$id=ReceiptRepository::save($_POST);$this->redirect(route('receipts.show',['id'=>$id]));}
 public function edit(int $id): void {if(!ReceiptRepository::editable($id))throw new HttpException(409,'Receipt locked.');$this->view('receiving::form',['title'=>t('Edit goods receipt'),'record'=>ReceiptRepository::find($id),'fields'=>ReceiptRepository::fields(false),'action'=>route('receipts.update',['id'=>$id]),'button'=>t('Save receipt draft'),'changeReason'=>true]);}
 public function update(int $id): void {ReceiptRepository::save($_POST,$id,$this->reason());$this->redirect(route('receipts.show',['id'=>$id]));}
 public function show(int $id): void {$r=ReceiptRepository::find($id)??throw new HttpException(404,'Receipt unavailable.');$access=[];foreach(['edit','post','delete','export'] as $v)$access[$v]=ReceiptRepository::find($id,ReceiptRepository::PREFIX.$v)!==null;$this->view('receiving::receipt',['title'=>$r['number'],'record'=>$r,'lines'=>ReceiptRepository::lines($id),'access'=>$access]);}
 public function editLine(int $id,int $line): void {if(!ReceiptRepository::editable($id))throw new HttpException(409,'Receipt locked.');$l=array_values(array_filter(ReceiptRepository::lines($id),fn($l)=>(int)$l['id']===$line))[0]??throw new HttpException(404,'Line unavailable.');$this->view('receiving::form',['title'=>t('Record delivered material'),'record'=>$l,'fields'=>ReceiptRepository::lineFields(),'action'=>route('receipts.lines.update',['id'=>$id,'line'=>$line]),'button'=>t('Save delivered quantities'),'changeReason'=>true,'context'=>$l['description'].' · '.$l['unit'].' · '.t('Order remainder').': '.bcsub($l['ordered_qty'],$l['order_received_qty'],3)]);}
 public function updateLine(int $id,int $line): void {ReceiptRepository::saveLine($id,$line,$_POST,$this->reason());$this->redirect(route('receipts.show',['id'=>$id]));}
 public function post(int $id): void {ReceiptRepository::post($id);$this->redirect(route('receipts.show',['id'=>$id]));}
 public function delete(int $id): void {ReceiptRepository::delete($id,$this->reason());$this->redirect(route('receipts.index'));}
 public function pdf(int $id): void {$r=ReceiptRepository::find($id)??throw new HttpException(404,'Receipt unavailable.');if(!ReceiptRepository::find($id,ReceiptRepository::PREFIX.'export'))throw new HttpException(403,'Receipt outside export scope.');$pdf=Pdf::make('A4');$pdf->WriteHTML(View::partial('receiving::pdf',['record'=>$r,'lines'=>ReceiptRepository::lines($id)]));Audit::log('goods_receipt',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="goods-receipt-'.$id.'.pdf"');echo $pdf->Output('','S');}
 public function adjustments(): void {$this->view('receiving::list',['title'=>t('Stock corrections'),'list'=>'stock_adjustments','kind'=>'adjustment']);}
 public function createAdjustment(): void {$this->view('receiving::form',['title'=>t('New stock correction'),'record'=>[],'fields'=>AdjustmentRepository::fields(),'action'=>route('adjustments.store'),'button'=>t('Save count draft')]);}
 public function storeAdjustment(): void {$id=AdjustmentRepository::save($_POST);$this->redirect(route('adjustments.show',['id'=>$id]));}
 public function adjustment(int $id): void {$r=AdjustmentRepository::find($id)??throw new HttpException(404,'Count unavailable.');$access=[];foreach(['edit','submit','delete'] as $v)$access[$v]=AdjustmentRepository::find($id,AdjustmentRepository::PREFIX.$v)!==null;$this->view('receiving::adjustment',['title'=>$r['number'],'record'=>$r,'access'=>$access]);}
 public function editAdjustment(int $id): void {if(!AdjustmentRepository::editable($id))throw new HttpException(409,'Count locked.');$this->view('receiving::form',['title'=>t('Edit stock correction'),'record'=>AdjustmentRepository::find($id),'fields'=>self::fixedCountFields($id),'action'=>route('adjustments.update',['id'=>$id]),'button'=>t('Save count draft')]);}
 private static function fixedCountFields(int $id): array {$r=AdjustmentRepository::find($id)??throw new HttpException(404,'Count unavailable.');$f=AdjustmentRepository::fields();$f['warehouse_id']['options']=[$r['warehouse_id']=>$r['warehouse']];$f['material_id']['options']=[$r['material_id']=>$r['code'].' · '.$r['material']];return $f;}
 public function updateAdjustment(int $id): void {AdjustmentRepository::save($_POST,$id);$this->redirect(route('adjustments.show',['id'=>$id]));}
 public function submitAdjustment(int $id): void {$a=AdjustmentRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function deleteAdjustment(int $id): void {AdjustmentRepository::delete($id,$this->reason());$this->redirect(route('adjustments.index'));}
 public function reconciliation(): void {$this->view('receiving::reconciliation',['title'=>t('Stock reconciliation'),'rows'=>S::scopedReconciliation()]);}
 public function repair(int $id): void {S::repair($id,$this->reason());$this->redirect(route('inventory.reconciliation'));}
}
