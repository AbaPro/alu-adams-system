<?php
declare(strict_types=1);
namespace App\Modules\Indents;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class IndentController extends Controller
{
 public function index(): void {$this->view('indents::index',['title'=>t('Factory and site indents')]);}
 public function create(): void {$wo=(int)($_GET['work_order_id']??0);$w=$wo?\App\Modules\WorkOrders\WorkOrderRepository::find($wo):null;$this->view('indents::form',['title'=>t('New material indent'),'record'=>['work_order_id'=>$wo,'date'=>date('Y-m-d'),'required_date'=>$w['expected_start']??$w['expected_delivery']??null,'location_ref'=>$w['location_ref']??''],'fields'=>IndentRepository::fields($wo)]);}
 public function store(): void {$id=IndentRepository::save($_POST);$this->redirect(route('indents.show',['id'=>$id]));}
 public function edit(int $id): void {IndentRepository::editable($id)||throw new HttpException(409,'Indent locked.');$this->view('indents::form',['title'=>t('Edit indent'),'record'=>IndentRepository::find($id),'fields'=>IndentRepository::fields(0,false)]);}
 public function update(int $id): void {IndentRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('indents.show',['id'=>$id]));}
 public function show(int $id): void {$r=IndentRepository::find($id)??throw new HttpException(404,'Indent unavailable.');$access=[];foreach(['edit','submit','cancel','delete','export'] as $v)$access[$v]=IndentRepository::find($id,$v)!==null;$this->view('indents::show',['title'=>$r['number'],'record'=>$r,'lines'=>IndentRepository::lines($id),'access'=>$access,'vouchers'=>can('inventory.issues.view')?IndentRepository::vouchers($id):[],'authorization'=>IndentRepository::authorization($r)]);}
 public function editLine(int $id,int $line): void {IndentRepository::editable($id)||throw new HttpException(409,'Indent locked.');$l=array_values(array_filter(IndentRepository::lines($id),fn($l)=>(int)$l['id']===$line))[0]??throw new HttpException(404,'Line unavailable.');$this->view('receiving::form',['title'=>t('Edit indent material quantity'),'record'=>$l,'fields'=>IndentRepository::lineFields(),'context'=>$l['item_code'].' · '.$l['description'].' · '.$l['unit'],'action'=>route('indents.lines.update',['id'=>$id,'line'=>$line]),'button'=>t('Save requested quantity'),'changeReason'=>true]);}
 public function updateLine(int $id,int $line): void {IndentRepository::saveLine($id,$line,$_POST,(string)($_POST['reason']??''));$this->redirect(route('indents.show',['id'=>$id]));}
 public function submit(int $id): void {$a=IndentRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function delete(int $id): void {IndentRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('indents.index'));}
 public function cancel(int $id): void {IndentRepository::cancel($id,(string)($_POST['reason']??''));$this->redirect(route('indents.show',['id'=>$id]));}
 public function pdf(int $id): void {$r=IndentRepository::find($id,'export')??throw new HttpException(404,'Indent outside export scope.');IndentRepository::find($id)??throw new HttpException(404,'Indent outside view scope.');$pdf=Pdf::document('indent',$r['number'],(string)$r['revision'],'A4-L');$pdf->WriteHTML(View::partial('indents::pdf',['record'=>$r,'lines'=>IndentRepository::lines($id),'authorization'=>IndentRepository::authorization($r)]));Audit::log('material_indent',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="indent-'.$id.'.pdf"');echo $pdf->Output('','S');}
}
