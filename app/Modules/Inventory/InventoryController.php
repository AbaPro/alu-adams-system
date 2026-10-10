<?php
declare(strict_types=1);
namespace App\Modules\Inventory;
use App\Core\{Controller,HttpException};
final class InventoryController extends Controller
{
 private function reason(): string {return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason'];}
 public function index(): void {$this->view('inventory::index',['title'=>t('Warehouse stock')]);}
 public function movements(): void {$this->view('inventory::list',['title'=>t('Stock movements'),'list'=>'stock_movements']);}
 public function reservations(): void {$this->view('inventory::list',['title'=>t('Stock reservations'),'list'=>'stock_reservations','actions'=>can('inventory.reserve')?'<a class="btn btn-primary" href="'.route('inventory.reservations.create').'">'.e(t('Reserve stock')).'</a>':'']);}
 public function createReservation(): void {$this->view('inventory::reservation_form',['title'=>t('Reserve stock'),'fields'=>ReservationRepository::fields()]);}
 public function storeReservation(): void {$id=ReservationRepository::set((int)($_POST['mto_item_id']??0),(int)($_POST['warehouse_id']??0),StockRepository::qty($_POST['qty']??''),$this->reason());$this->redirect(route('inventory.reservations.show',['id'=>$id]));}
 public function reservation(int $id): void {$r=ReservationRepository::find($id)??throw new HttpException(404,'Reservation not found.');$this->view('inventory::reservation',['title'=>t('Stock reservation').' #'.$id,'record'=>$r,'canRelease'=>ReservationRepository::find($id,'inventory.release')!==null && !\App\Modules\Purchasing\PurchaseRequestRepository::reservationLocked((int)$r['mto_item_id']),'purchaseLocked'=>\App\Modules\Purchasing\PurchaseRequestRepository::reservationLocked((int)$r['mto_item_id'])]);}
 public function release(int $id): void {ReservationRepository::release($id,$this->reason());$this->redirect(route('inventory.reservations.show',['id'=>$id]));}
 public function openings(): void {$this->view('inventory::list',['title'=>t('Opening stock counts'),'list'=>'stock_openings','actions'=>can('inventory.opening.create')?'<a class="btn btn-primary" href="'.route('inventory.openings.create').'">'.e(t('New opening count')).'</a>':'']);}
 public function createOpening(): void {$this->view('inventory::opening_form',['title'=>t('New opening count'),'record'=>[],'fields'=>OpeningRepository::fields()]);}
 public function editOpening(int $id): void {$r=OpeningRepository::editable($id)??throw new HttpException(409,'Opening count locked.');$fields=OpeningRepository::fields();unset($fields['warehouse_id']);$this->view('inventory::opening_form',['title'=>t('Edit opening count'),'record'=>$r,'fields'=>$fields]);}
 public function storeOpening(): void {$id=OpeningRepository::save($_POST);$this->redirect(route('inventory.openings.show',['id'=>$id]));}
 public function updateOpening(int $id): void {$r=OpeningRepository::find($id,'inventory.opening.edit')??throw new HttpException(404,'Opening not found.');$in=$_POST;$in['warehouse_id']=$r['warehouse_id'];OpeningRepository::save($in,$id,$this->reason());$this->redirect(route('inventory.openings.show',['id'=>$id]));}
 public function opening(int $id): void {$r=OpeningRepository::find($id)??throw new HttpException(404,'Opening count not found.');$this->view('inventory::opening',['title'=>$r['reference'],'record'=>$r,'lines'=>OpeningRepository::lines($id),'canEdit'=>OpeningRepository::editable($id)!==null]);}
 private function lineForm(int $id,array $r): void {OpeningRepository::editable($id)??throw new HttpException(409,'Opening count locked.');$this->view('inventory::line_form',['title'=>t($r?'Edit counted material':'Add counted material'),'opening_id'=>$id,'record'=>$r,'fields'=>OpeningRepository::lineFields()]);}
 public function createLine(int $id): void {$this->lineForm($id,[]);}
 public function editLine(int $id,int $line): void {$rows=OpeningRepository::lines($id);$r=array_values(array_filter($rows,fn($r)=>(int)$r['id']===$line))[0]??throw new HttpException(404,'Line not found.');$this->lineForm($id,$r);}
 public function storeLine(int $id): void {OpeningRepository::saveLine($id,$_POST);$this->redirect(route('inventory.openings.show',['id'=>$id]));}
 public function updateLine(int $id,int $line): void {OpeningRepository::saveLine($id,$_POST,$line,$this->reason());$this->redirect(route('inventory.openings.show',['id'=>$id]));}
 public function deleteLine(int $id,int $line): void {OpeningRepository::deleteLine($id,$line,$this->reason());$this->redirect(route('inventory.openings.show',['id'=>$id]));}
 public function submitOpening(int $id): void {$a=OpeningRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function deleteOpening(int $id): void {OpeningRepository::delete($id,$this->reason());$this->redirect(route('inventory.openings.index'));}
}
