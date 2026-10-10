<?php
declare(strict_types=1);
namespace App\Modules\WorkOrders;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
use App\Modules\Projects\ProjectRepository as P;
final class WorkOrderController extends Controller
{
 public function index(): void {$this->view('work_orders::index',['title'=>t('Work orders')]);}
 public function create(): void {$this->form(['project_id'=>(int)($_GET['project_id']??0),'date'=>date('Y-m-d'),'repeat_count'=>1,'order_type'=>'new','deliver_to'=>'factory']);}
 public function edit(int $id): void {$this->form(WorkOrderRepository::editable($id)??throw new HttpException(409,'Only current drafts can be edited.'));}
 private function form(array $r): void {$this->view('work_orders::form',['title'=>t(empty($r['id'])?'New work order':'Edit work order'),'record'=>$r,'fields'=>WorkOrderRepository::fields((int)$r['project_id']),'mtos'=>WorkOrderRepository::mtoOptions((int)$r['project_id'])]);}
 public function store(): void {$id=WorkOrderRepository::save($_POST);$this->redirect(route('work_orders.show',['id'=>$id]));}
 public function update(int $id): void {WorkOrderRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('work_orders.show',['id'=>$id]));}
 public function show(int $id): void {
  $r=WorkOrderRepository::find($id)??throw new HttpException(404,'Work order unavailable.');$access=[];foreach(['edit','submit','revise','delete','export'] as $v)$access[$v]=WorkOrderRepository::find($id,$v)!==null;
  $this->view('work_orders::show',['title'=>$r['number'].' · '.t('Rev').' '.$r['revision'],'record'=>$r,'project'=>P::find((int)$r['project_id']),'lines'=>WorkOrderRepository::lines($id),'mtos'=>WorkOrderRepository::mtos($id),'authorization'=>WorkOrderRepository::authorization($r),'access'=>$access,'editable'=>WorkOrderRepository::editable($id)!==null]);
 }
 public function createLine(int $id): void {$r=WorkOrderRepository::editable($id)??throw new HttpException(409,'Work order locked.');$this->view('receiving::form',['title'=>t('Add output to work order'),'record'=>[],'fields'=>['project_item_id'=>['label'=>'Project output item','rules'=>'required|int','options'=>WorkOrderRepository::outputOptions($r)],'qty_per_location'=>['label'=>'Quantity per location (whole pieces)','rules'=>'required|int','type'=>'number','min'=>1,'max'=>10000,'step'=>1],'notes'=>['label'=>'Output notes','rules'=>'nullable|string|max:1000','textarea'=>true]],'action'=>route('work_orders.lines.store',['id'=>$id]),'button'=>t('Add output'),'changeReason'=>false,'context'=>t('Total quantity = quantity per location × number of identical locations.').' '.$r['repeat_count'].' '.t('locations').'.']);}
 public function storeLine(int $id): void {WorkOrderRepository::saveLine($id,$_POST);$this->redirect(route('work_orders.show',['id'=>$id]));}
 public function removeLine(int $id,int $line): void {WorkOrderRepository::removeLine($id,$line,(string)($_POST['reason']??''));$this->redirect(route('work_orders.show',['id'=>$id]));}
 public function submit(int $id): void {$a=WorkOrderRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function revise(int $id): void {$new=WorkOrderRepository::revise($id,(string)($_POST['reason']??''));$this->redirect(route('work_orders.show',['id'=>$new]));}
 public function delete(int $id): void {WorkOrderRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('work_orders.index'));}
 private function paper(int $id,bool $output): void {
  $r=WorkOrderRepository::find($id,'export')??throw new HttpException(404,'Work order unavailable.');WorkOrderRepository::find($id)??throw new HttpException(404,'Work order outside view scope.');$type=$output?'work_order_output':'work_order';
  $pdf=Pdf::document($type,$r['number'],(string)$r['revision']);$pdf->WriteHTML(View::partial('work_orders::pdf',['record'=>$r,'output'=>$output,'project'=>P::find((int)$r['project_id']),'lines'=>WorkOrderRepository::lines($id),'mtos'=>WorkOrderRepository::mtos($id),'authorization'=>WorkOrderRepository::authorization($r)]));Audit::log('work_order',$id,'export',null,['format'=>'pdf','document'=>$type]);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$type.'-'.$id.'.pdf"');echo $pdf->Output('','S');
 }
 public function pdf(int $id): void {$this->paper($id,false);}
 public function outputPdf(int $id): void {$this->paper($id,true);}
}
