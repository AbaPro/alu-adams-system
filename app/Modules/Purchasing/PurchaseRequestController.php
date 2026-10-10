<?php
declare(strict_types=1);
namespace App\Modules\Purchasing;
use App\Core\{Controller,HttpException};
use App\Modules\Inventory\StockRepository;
final class PurchaseRequestController extends Controller
{
 private function reason(): string { return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason']; }
 public function index(): void { $this->view('purchasing::index',['title'=>t('Purchase requests')]); }
 public function create(): void { $this->view('purchasing::form',['title'=>t('New purchase request'),'record'=>[],'fields'=>PurchaseRequestRepository::fields(true)]); }
 public function store(): void { $id=PurchaseRequestRepository::create($_POST); $this->redirect(route('purchase_requests.show',['id'=>$id])); }
 public function edit(int $id): void { $r=PurchaseRequestRepository::editable($id) ?? throw new HttpException(409,'Request locked.'); $f=PurchaseRequestRepository::fields();unset($f['mto_id']);$this->view('purchasing::form',['title'=>t('Edit purchase request'),'record'=>$r,'fields'=>$f]); }
 public function update(int $id): void { PurchaseRequestRepository::update($id,$_POST,$this->reason());$this->redirect(route('purchase_requests.show',['id'=>$id])); }
 public function show(int $id): void { $r=PurchaseRequestRepository::find($id) ?? throw new HttpException(404,'Request not found.');$access=[];foreach(['edit','check','submit','cancel','delete'] as $verb)$access[$verb]=PurchaseRequestRepository::find($id,PurchaseRequestRepository::PREFIX.$verb)!==null;$this->view('purchasing::show',['title'=>$r['number'],'record'=>$r,'lines'=>PurchaseRequestRepository::lines($id),'access'=>$access]); }
 public function editLine(int $id,int $line): void { $r=PurchaseRequestRepository::editable($id) ?? throw new HttpException(409,'Request locked.');$l=PurchaseRequestRepository::line($id,$line);$this->view('purchasing::line_form',['title'=>t('Edit requested material'),'record'=>$l,'request'=>$r,'fields'=>PurchaseRequestRepository::lineFields($r,$l)]); }
 public function updateLine(int $id,int $line): void { PurchaseRequestRepository::updateLine($id,$line,$_POST,$this->reason());$this->redirect(route('purchase_requests.show',['id'=>$id])); }
 public function stockForm(int $id): void { $r=PurchaseRequestRepository::find($id,PurchaseRequestRepository::PREFIX.'check') ?? throw new HttpException(404,'Request not found.');if(!in_array($r['status'],['draft','checked'],true))throw new HttpException(409,'Request locked.');$w=(int)($_GET['warehouse_id']??$r['warehouse_id']??0);$this->view('purchasing::stock',['title'=>t('Check warehouse stock'),'record'=>$r,'warehouses'=>StockRepository::warehouses(),'warehouse_id'=>$w,'lines'=>$w?PurchaseRequestRepository::stockPreview($id,$w):[]]); }
 public function stock(int $id): void { PurchaseRequestRepository::checkStock($id,(int)($_POST['warehouse_id']??0),is_array($_POST['coverage']??null)?$_POST['coverage']:[],$this->reason());$this->redirect(route('purchase_requests.show',['id'=>$id])); }
 public function submit(int $id): void { $a=PurchaseRequestRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a])); }
 public function cancel(int $id): void { PurchaseRequestRepository::cancel($id,$this->reason());$this->redirect(route('purchase_requests.show',['id'=>$id])); }
 public function delete(int $id): void { PurchaseRequestRepository::delete($id,$this->reason());$this->redirect(route('purchase_requests.index')); }
}
