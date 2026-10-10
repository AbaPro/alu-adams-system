<?php
declare(strict_types=1);
namespace App\Modules\Finance;
use App\Core\{Controller,HttpException};
final class AdjustmentController extends Controller
{
 public function index(): void {$this->view('finance::list',['title'=>t('Balance adjustments'),'kind'=>'adjustments','list'=>'account_adjustments']);}
 public function create(): void {$this->view('finance::form',['title'=>t('New balance adjustment'),'record'=>['account_id'=>(int)($_GET['account_id']??0)],'fields'=>AdjustmentRepository::fields(),'action'=>route('finance.adjustments.store'),'button'=>t('Save adjustment draft')]);}
 public function store(): void {$id=AdjustmentRepository::save($_POST);$this->redirect(route('finance.adjustments.show',['id'=>$id]));}
 public function edit(int $id): void {if(!AdjustmentRepository::editable($id))throw new HttpException(409,'Adjustment locked.');$r=AdjustmentRepository::find($id);$f=AdjustmentRepository::fields();$f['account_id']['options']=[$r['account_id']=>$r['account_code'].' · '.$r['account'].' · '.$r['currency']];$this->view('finance::form',['title'=>t('Edit balance adjustment'),'record'=>$r,'fields'=>$f,'action'=>route('finance.adjustments.update',['id'=>$id]),'button'=>t('Save adjustment draft')]);}
 public function update(int $id): void {AdjustmentRepository::save($_POST,$id);$this->redirect(route('finance.adjustments.show',['id'=>$id]));}
 public function show(int $id): void {$r=AdjustmentRepository::find($id)??throw new HttpException(404,'Adjustment unavailable.');$access=[];foreach(['edit','submit','delete'] as $v)$access[$v]=AdjustmentRepository::find($id,'finance.adjustments.'.$v)!==null;$this->view('finance::adjustment',['title'=>$r['number'],'record'=>$r,'access'=>$access]);}
 public function submit(int $id): void {$a=AdjustmentRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function delete(int $id): void {AdjustmentRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('finance.adjustments.index'));}
}
