<?php
declare(strict_types=1);
namespace App\Modules\Transfers;
use App\Core\{Controller,HttpException};
final class BeneficiaryController extends Controller
{
 public function index(): void {$this->view('transfers::list',['title'=>t('Beneficiaries'),'kind'=>'beneficiaries','list'=>'beneficiaries']);}
 public function create(): void {$this->view('finance::form',['title'=>t('New beneficiary'),'record'=>[],'fields'=>BeneficiaryRepository::fields(),'action'=>route('beneficiaries.store'),'button'=>t('Save beneficiary')]);}
 public function store(): void {$id=BeneficiaryRepository::save($_POST);$this->redirect(route('beneficiaries.show',['id'=>$id]));}
 public function edit(int $id): void {$r=BeneficiaryRepository::find($id,'finance.beneficiaries.edit')??throw new HttpException(404,'Beneficiary unavailable.');$this->view('finance::form',['title'=>t('Edit beneficiary'),'record'=>$r,'fields'=>BeneficiaryRepository::fields(),'action'=>route('beneficiaries.update',['id'=>$id]),'button'=>t('Save beneficiary'),'changeReason'=>true]);}
 public function update(int $id): void {BeneficiaryRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('beneficiaries.show',['id'=>$id]));}
 public function show(int $id): void {$r=BeneficiaryRepository::find($id)??throw new HttpException(404,'Beneficiary unavailable.');$access=[];foreach(['edit','delete'] as $v)$access[$v]=BeneficiaryRepository::find($id,'finance.beneficiaries.'.$v)!==null;$access['delete']=$access['delete'] && !BeneficiaryRepository::hasHistory($id);$this->view('transfers::beneficiary',['title'=>$r['name'],'record'=>$r,'access'=>$access]);}
 public function delete(int $id): void {BeneficiaryRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('beneficiaries.index'));}
}
