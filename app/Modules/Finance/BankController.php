<?php
declare(strict_types=1);
namespace App\Modules\Finance;
use App\Core\{Controller,HttpException};
final class BankController extends Controller
{
 public function index(): void {$this->view('finance::list',['title'=>t('Banks'),'kind'=>'banks','list'=>'banks']);}
 public function create(): void {$this->view('finance::form',['title'=>t('New bank'),'record'=>[],'fields'=>BankRepository::fields(),'action'=>route('finance.banks.store'),'button'=>t('Save bank')]);}
 public function store(): void {$id=BankRepository::save($_POST);$this->redirect(route('finance.banks.show',['id'=>$id]));}
 public function edit(int $id): void {$r=BankRepository::find($id,'finance.banks.edit')??throw new HttpException(404,'Bank unavailable.');$this->view('finance::form',['title'=>t('Edit bank'),'record'=>$r,'fields'=>BankRepository::fields(),'action'=>route('finance.banks.update',['id'=>$id]),'button'=>t('Save bank'),'changeReason'=>true]);}
 public function update(int $id): void {BankRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('finance.banks.show',['id'=>$id]));}
 public function show(int $id): void {$r=BankRepository::find($id)??throw new HttpException(404,'Bank unavailable.');$this->view('finance::bank',['title'=>$r['name'],'record'=>$r,'edit'=>BankRepository::find($id,'finance.banks.edit')!==null,'delete'=>BankRepository::find($id,'finance.banks.delete')!==null]);}
 public function delete(int $id): void {BankRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('finance.banks.index'));}
}
