<?php
declare(strict_types=1);
namespace App\Modules\SiteWorks;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class SiteWorkController extends Controller
{
 public function index(): void {$this->view('site_work::index',['title'=>t('Installation and handover')]);}
 private function form(?array $s=null): void {$this->view('receiving::form',['title'=>t($s?'Edit site draft':'New site record'),'record'=>$s??['project_id'=>(int)($_GET['project_id']??0),'kind'=>$_GET['kind']??'installation','handover_type'=>'partial','due_at'=>date('Y-m-d',strtotime('+7 days'))],'fields'=>SiteWorkRepository::fields(),'action'=>$s?route('site_work.update',['id'=>$s['id']]):route('site_work.store'),'button'=>t('Save draft'),'changeReason'=>true]);}
 public function create(): void {$this->form();}
 public function store(): void {$id=SiteWorkRepository::save($_POST,(string)($_POST['reason']??''));$this->redirect(route('site_work.show',['id'=>$id]));}
 public function edit(int $id): void {if(!SiteWorkRepository::editable($id))throw new HttpException(409,'Draft cannot be edited.');$this->form(SiteWorkRepository::find($id,'edit'));}
 public function update(int $id): void {SiteWorkRepository::save($_POST,(string)($_POST['reason']??''),$id);$this->redirect(route('site_work.show',['id'=>$id]));}
 public function show(int $id): void {$s=SiteWorkRepository::find($id)??throw new HttpException(404,'Site record unavailable.');$access=[];foreach(['edit','delete','record','export'] as $v)$access[$v]=SiteWorkRepository::find($id,$v)!==null;$this->view('site_work::show',['title'=>$s['number'],'record'=>$s,'items'=>SiteWorkRepository::items($id),'authorization'=>SiteWorkRepository::authorization($id),'editable'=>SiteWorkRepository::editable($id),'eligible'=>SiteWorkRepository::editable($id)?SiteWorkRepository::eligible($id):[],'access'=>$access]);}
 public function add(int $id): void {SiteWorkRepository::add($id,(array)($_POST['units']??[]),(string)($_POST['reason']??''));$this->redirect(route('site_work.show',['id'=>$id]));}
 public function remove(int $id,int $line): void {SiteWorkRepository::remove($id,$line,(string)($_POST['reason']??''));$this->redirect(route('site_work.show',['id'=>$id]));}
 public function start(int $id): void {SiteWorkRepository::start($id,(string)($_POST['reason']??''));$this->redirect(route('site_work.show',['id'=>$id]));}
 public function submit(int $id): void {$a=SiteWorkRepository::submit($id,(string)($_POST['inspector']??''),(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$a]));}
 public function delete(int $id): void {SiteWorkRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('site_work.index'));}
 public function pdf(int $id): void {$s=SiteWorkRepository::find($id,'export')??throw new HttpException(404,'Site record outside export scope.');$pdf=Pdf::document('site_work',$s['number']);$pdf->WriteHTML(View::partial('site_work::pdf',['record'=>$s,'items'=>SiteWorkRepository::items($id),'authorization'=>SiteWorkRepository::authorization($id)]));Audit::log('site_work_record',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_-]/','-',$s['number']).'.pdf"');echo $pdf->Output('','S');}
}
