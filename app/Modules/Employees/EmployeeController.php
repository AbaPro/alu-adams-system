<?php
declare(strict_types=1);
namespace App\Modules\Employees;
use App\Core\{Audit,Controller,HttpException,Pdf,View};
use App\Modules\Employees\EmployeeRepository as R;
final class EmployeeController extends Controller
{
    public function index(): void {$this->view('employees::index',['title'=>t('Employees')]);}
    private function record(int $id,string $verb='view'): array {return R::find($id,$verb)??throw new HttpException(404,'Employee unavailable.');}
    private function form(?array $r=null): void {$this->view('receiving::form',['title'=>t($r?'Edit employee':'New employee'),'fields'=>R::formFields(),'record'=>$r??[],'changeReason'=>true,'button'=>t('Save employee'),'action'=>$r?route('employees.update',['id'=>$r['id']]):route('employees.store')]);}
    public function create(): void {$this->form();}
    public function store(): void {$id=R::save($_POST,(string)($_POST['reason']??''));$this->redirect(route('employees.show',['id'=>$id]));}
    public function show(int $id): void {$this->view('employees::show',['title'=>t('Employee').' · '.$this->record($id)['name'],'record'=>$this->record($id),'contracts'=>R::contracts($id)]);}
    public function edit(int $id): void {$this->form($this->record($id,'edit'));}
    public function update(int $id): void {R::save($_POST,(string)($_POST['reason']??''),$id);$this->redirect(route('employees.show',['id'=>$id]));}
    public function delete(int $id): void {R::delete($id,(string)($_POST['reason']??''));$this->redirect(route('employees.index'));}
    private function contractForm(int $eid,?array $c=null): void {
        if(!R::salaryAccess())throw new HttpException(403,'Salary permission required.');$r=$this->record($eid,'hr.contracts.'.($c?'edit':'create'));
        $this->view('receiving::form',['title'=>t($c?'Edit employment contract':'New employment contract'),'context'=>$r['code'].' · '.$r['name'],'fields'=>R::contractFields(),'record'=>$c??['currency'=>'EGP','type'=>'fixed_term'],'changeReason'=>true,'button'=>t('Save draft'),'action'=>$c?route('employees.contract.update',['id'=>$c['id']]):route('employees.contracts.store',['id'=>$eid])]);
    }
    public function createContract(int $id): void {$this->contractForm($id);}
    public function storeContract(int $id): void {$c=R::saveContract($id,$_POST,(string)($_POST['reason']??''));$this->redirect(route('employees.contract',['id'=>$c]));}
    public function contract(int $id): void {$c=R::contract($id)??throw new HttpException(404,'Contract unavailable.');$this->view('employees::contract',['title'=>$c['number'],'record'=>$c]);}
    public function editContract(int $id): void {$c=R::contract($id,'edit')??throw new HttpException(404,'Contract unavailable.');if($c['status']!=='draft')throw new HttpException(409,'Signed terms are immutable.');$this->contractForm((int)$c['employee_id'],$c);}
    public function updateContract(int $id): void {$c=R::contract($id,'edit')??throw new HttpException(404,'Contract unavailable.');R::saveContract((int)$c['employee_id'],$_POST,(string)($_POST['reason']??''),$id);$this->redirect(route('employees.contract',['id'=>$id]));}
    public function sign(int $id): void {R::sign($id,(string)($_POST['signed_date']??''),(string)($_POST['reason']??''));$this->redirect(route('employees.contract',['id'=>$id]));}
    public function deleteContract(int $id): void {$c=R::contract($id,'delete')??throw new HttpException(404,'Contract unavailable.');R::deleteContract($id,(string)($_POST['reason']??''));$this->redirect(route('employees.show',['id'=>$c['employee_id']]));}
    public function pdf(int $id): void {if(!R::salaryAccess())throw new HttpException(403,'Salary permission required for contract papers.');$c=R::contract($id,'export')??throw new HttpException(404,'Contract unavailable.');$pdf=Pdf::document('employment_contract',$c['number']);$pdf->WriteHTML(View::partial('employees::pdf',['record'=>$c]));Audit::log('employee_contract',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');echo $pdf->Output('','S');}

    public function exitIndex(): void {$this->view('employees::exits',['title'=>t('Resignations and clearance')]);}
    private function exitRecord(int $id,string $verb='view'): array {return ClearanceRepository::find($id,$verb)??throw new HttpException(404,'Resignation unavailable.');}
    private function exitForm(int $eid,?array $c=null): void {$r=$this->record($eid,'hr.resignations.'.($c?'edit':'create'));$this->view('receiving::form',['title'=>t($c?'Edit resignation':'New resignation'),'context'=>$r['code'].' · '.$r['name'],'fields'=>ClearanceRepository::fields(),'record'=>$c??[],'changeReason'=>true,'button'=>t('Save draft'),'action'=>$c?route('employees.exit.update',['id'=>$c['id']]):route('employees.exit.store',['id'=>$eid])]);}
    public function exitCreate(int $id): void {$this->exitForm($id);}
    public function exitStore(int $id): void {$x=ClearanceRepository::save($id,$_POST,(string)($_POST['reason']??''));$this->redirect(route('employees.exit',['id'=>$x]));}
    public function exitShow(int $id): void {$c=$this->exitRecord($id);$this->view('employees::exit',['title'=>$c['number'],'record'=>$c,'checks'=>ClearanceRepository::checks($c)]);}
    public function exitEdit(int $id): void {$c=$this->exitRecord($id,'edit');if($c['status']!=='draft')throw new HttpException(409,'Only drafts can change.');$this->exitForm((int)$c['employee_id'],$c);}
    public function exitUpdate(int $id): void {$c=$this->exitRecord($id,'edit');ClearanceRepository::save((int)$c['employee_id'],$_POST,(string)($_POST['reason']??''),$id);$this->redirect(route('employees.exit',['id'=>$id]));}
    public function exitFinance(int $id): void {ClearanceRepository::attest($id,$_POST,(string)($_POST['reason']??''));$this->redirect(route('employees.exit',['id'=>$id]));}
    public function exitSubmit(int $id): void {ClearanceRepository::submit($id,(string)($_POST['reason']??''));$this->redirect(route('employees.exit',['id'=>$id]));}
    public function exitWithdraw(int $id): void {ClearanceRepository::cancel($id,(string)($_POST['reason']??''));$this->redirect(route('employees.exit',['id'=>$id]));}
    public function exitDelete(int $id): void {ClearanceRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('employees.exits'));}
    public function exitPdf(int $id): void {if(!ClearanceRepository::documents())throw new HttpException(403,'Document access required.');$c=$this->exitRecord($id,'export');$pdf=Pdf::document('resignation',$c['number']);$pdf->WriteHTML(View::partial('employees::exit_pdf',['record'=>$c]));Audit::log('resignation',$id,'export',null,['format'=>'pdf']);header('Content-Type: application/pdf');echo $pdf->Output('','S');}
}
