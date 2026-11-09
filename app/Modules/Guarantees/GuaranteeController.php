<?php
declare(strict_types=1);
namespace App\Modules\Guarantees;
use App\Core\{Controller,HttpException};
final class GuaranteeController extends Controller
{
 public function index(): void {$this->view('guarantees::index',['title'=>t('Letters of guarantee')]);}
 public function create(): void {$this->view('guarantees::form',['title'=>t('New letter of guarantee'),'record'=>['project_id'=>(int)($_GET['project_id']??0)?:null],'fields'=>GuaranteeRepository::fields(),'action'=>route('guarantees.store'),'button'=>t('Save draft')]);}
 public function store(): void {$id=GuaranteeRepository::save($_POST);$this->redirect(route('guarantees.show',['id'=>$id]));}
 public function show(int $id): void {$r=GuaranteeRepository::find($id)??throw new HttpException(404,'Guarantee unavailable.');$access=[];foreach(['edit','submit','delete','amend'] as $v)$access[$v]=GuaranteeRepository::find($id,'finance.guarantees.'.$v)!==null;$this->view('guarantees::show',['title'=>$r['number'],'record'=>$r,'changes'=>GuaranteeRepository::changes($id),'access'=>$access,'changeFields'=>GuaranteeRepository::changeFields()]);}
 public function edit(int $id): void {if(!GuaranteeRepository::editable($id))throw new HttpException(409,'Only drafts can be edited.');$this->view('guarantees::form',['title'=>t('Edit letter of guarantee'),'record'=>GuaranteeRepository::find($id),'fields'=>GuaranteeRepository::fields(),'action'=>route('guarantees.update',['id'=>$id]),'button'=>t('Save draft'),'changeReason'=>true]);}
 public function update(int $id): void {GuaranteeRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('guarantees.show',['id'=>$id]));}
 public function delete(int $id): void {GuaranteeRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('guarantees.index'));}
 public function submit(int $id): void {$a=GuaranteeRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function change(int $id): void {$a=GuaranteeRepository::requestChange($id,$_POST);$this->redirect(route('approvals.show',['id'=>$a]));}
}
