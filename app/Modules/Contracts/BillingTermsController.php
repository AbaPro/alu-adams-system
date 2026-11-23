<?php
declare(strict_types=1);
namespace App\Modules\Contracts;
use App\Core\{Controller,HttpException};
use App\Modules\Receivables\PricedBillingRepository as B;
final class BillingTermsController extends Controller
{
 private function form(int $id,string $kind,?int $item=null): void {
  if(!in_array($kind,['boq','deductions'],true))throw new HttpException(404,'Billing terms unavailable.');
  $c=ContractRepository::editable($id)??throw new HttpException(409,'Billing terms can be edited only before signing.');$r=[];
  if($item){foreach($kind==='boq'?B::boq($id):B::rules($id) as $row)if((int)$row['id']===$item)$r=$row;if(!$r)throw new HttpException(404,'Contract item unavailable.');}
  $this->view('finance::form',['title'=>t(($item?'Edit ':'New ').($kind==='boq'?'priced BOQ item':'deduction rule')),'record'=>$r,'fields'=>$kind==='boq'?B::boqFields($id):B::ruleFields(),'action'=>route($item?'contracts.billing.update':'contracts.billing.store',['id'=>$id,'kind'=>$kind]+($item?['item'=>$item]:[])),'button'=>t('Save contract item'),'changeReason'=>(bool)$item,'context'=>t('These terms lock when the contract is signed. Milestone weights must total 100%. Deductions may use current work, the full contract before VAT or a fixed amount.')]);
 }
 public function create(int $id,string $kind): void {$this->form($id,$kind);}
 public function edit(int $id,string $kind,int $item): void {$this->form($id,$kind,$item);}
 public function store(int $id,string $kind): void {$this->save($id,$kind);}
 public function update(int $id,string $kind,int $item): void {$this->save($id,$kind,$item);}
 private function save(int $id,string $kind,?int $item=null): void {if(!in_array($kind,['boq','deductions'],true))throw new HttpException(404,'Billing terms unavailable.');B::saveItem($kind,$id,$_POST,$item);$this->redirect(route('contracts.show',['id'=>$id]));}
}
