<?php
declare(strict_types=1);
namespace App\Modules\Mto;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
final class MtoController extends Controller
{
 private function reason(): string {return $this->validate(['reason'=>'required|string|min:'.(int)setting('justification.min_length',15).'|max:1000'])['reason'];}
 public function index(): void {$this->view('mto::index',['title'=>t('Material takeoffs')]);}
 public function submittals(int $id): void {MtoPrerequisiteRepository::save($id,(array)($_POST['submittals']??[]),$this->reason());$this->redirect(route('mto.show',['id'=>$id]));}
 private function form(array $r): void {$f=MtoRepository::fields(true);$project=(int)($r['project_id']??0);$f['zone_id']['options']=\App\Modules\Outputs\OutputRepository::zones($project);if(!empty($r['id']))unset($f['project_id']);$this->view('mto::form',['title'=>t(empty($r['id'])?'New MTO':'Edit MTO'),'record'=>$r,'fields'=>$f]);}
 public function create(): void {$this->form(['project_id'=>(int)($_GET['project_id']??0)]);}
 public function edit(int $id): void {$this->form(MtoRepository::editable($id)??throw new HttpException(409,'MTO is locked.'));}
 public function store(): void {$id=MtoRepository::save($_POST);$this->redirect(route('mto.show',['id'=>$id]));}
 public function update(int $id): void {$r=MtoRepository::find($id,MtoRepository::PREFIX.'edit')??throw new HttpException(404,'MTO not found.');$in=$_POST;$in['project_id']=$r['project_id'];MtoRepository::save($in,$id,$this->reason());$this->redirect(route('mto.show',['id'=>$id]));}
 public function show(int $id): void {$r=MtoRepository::find($id)??throw new HttpException(404,'MTO not found.');$this->view('mto::show',['title'=>$r['number'].' · Rev '.$r['revision'],'record'=>MtoRepository::scrub($r),'lines'=>MtoRepository::lines($id),'history'=>MtoRepository::history($id),'canEdit'=>MtoRepository::editable($id)!==null,'canSubmit'=>MtoRepository::find($id,MtoRepository::PREFIX.'submit')!==null,'canRevise'=>MtoRepository::find($id,MtoRepository::PREFIX.'revise')!==null,'canDelete'=>MtoRepository::find($id,MtoRepository::PREFIX.'delete')!==null,'outputs'=>array_column(\App\Modules\Outputs\OutputRepository::forProject((int)$r['project_id']),'item_code','id')]);}
 private function lineForm(int $id,array $l): void {$r=MtoRepository::editable($id)??throw new HttpException(409,'MTO is locked.');$this->view('mto::line_form',['title'=>t($l?'Edit MTO line':'Add MTO line'),'mto'=>$r,'record'=>$l,'fields'=>MtoRepository::lineFields(true,(int)$r['project_id'])]);}
 public function showLine(int $id,int $line): void {$r=MtoRepository::find($id)??throw new HttpException(404,'MTO not found.');$l=MtoRepository::line($id,$line)??throw new HttpException(404,'Line not found.');$this->view('mto::line',['title'=>t('MTO line').' '.$l['line_no'],'mto'=>$r,'record'=>$l]);}
 public function createLine(int $id): void {$this->lineForm($id,[]);}
 public function editLine(int $id,int $line): void {$this->lineForm($id,MtoRepository::line($id,$line)??throw new HttpException(404,'Line not found.'));}
 public function storeLine(int $id): void {MtoRepository::saveLine($id,$_POST);$this->redirect(route('mto.show',['id'=>$id]));}
 public function updateLine(int $id,int $line): void {MtoRepository::saveLine($id,$_POST,$line,$this->reason());$this->redirect(route('mto.show',['id'=>$id]));}
 public function deleteLine(int $id,int $line): void {MtoRepository::deleteLine($id,$line,$this->reason());$this->redirect(route('mto.show',['id'=>$id]));}
 public function output(int $id): void {MtoRepository::fromOutput($id,(int)($_POST['output_id']??0),(string)($_POST['required_date']??''),$this->reason());$this->redirect(route('mto.show',['id'=>$id]));}
 public function submit(int $id): void {$a=MtoRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$a]));}
 public function revise(int $id): void {$new=MtoRepository::revise($id,$this->reason());$this->redirect(route('mto.show',['id'=>$new]));}
 public function delete(int $id): void {MtoRepository::delete($id,$this->reason());$this->redirect(route('mto.index'));}
 public function pdf(int $id): void {$r=MtoRepository::find($id)??throw new HttpException(404,'MTO not found.');if(!MtoRepository::find($id,MtoRepository::PREFIX.'export'))throw new HttpException(403,'Export unavailable.');$priced=!empty($_GET['priced']) && MtoRepository::prices();$project=\App\Modules\Projects\ProjectRepository::find((int)$r['project_id']);$manager=$project?\App\Core\DB::value('SELECT name FROM users WHERE id=?',[$project['project_manager_id']]):null;$pdf=Pdf::document('mto',$r['number'],(string)$r['revision'],'A4-L');$pdf->WriteHTML(View::partial('mto::pdf',['record'=>MtoRepository::scrub($r),'lines'=>MtoRepository::lines($id),'priced'=>$priced,'project'=>$project,'manager'=>$manager]));Audit::log('mto',$id,'export',null,['format'=>'pdf','priced'=>$priced]);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="mto-'.$id.'.pdf"');echo $pdf->Output('','S');}
}
