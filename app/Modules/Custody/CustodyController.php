<?php
declare(strict_types=1);
namespace App\Modules\Custody;
use App\Core\{Controller,HttpException,Audit,Pdf,View};
final class CustodyController extends Controller
{
    public function index(): void {$this->view('custody::index',['title'=>t('Employee advances')]);}
    public function settlements(): void {$this->view('custody::index',['title'=>t('Advance settlements'),'settlementList'=>true]);}
    public function create(): void {$r=[];if(!empty($_GET['replenish'])){$old=CustodyRepository::find((int)$_GET['replenish'],'create')??throw new HttpException(404,'Advance outside your scope.');$r=array_intersect_key($old,array_flip(['user_id','party_id','account_id','project_id','budget_line_id']));$r['purpose']='Replenishment of '.$old['number'];}$this->form($r,false);}
    private function form(array $r,bool $edit): void
    {
        $fields=CustodyRepository::fields($edit?'edit':'create');
        if($edit)foreach(['user_id','party_id','funding_cheque_id','funding_income_account_id','account_id','project_id','budget_line_id'] as $key){$v=$r[$key];$fields[$key]['options']=$v?[$v=>$fields[$key]['options'][$v]??t('Linked record')]:[];}
        $this->view('finance::form',['title'=>t($edit?'Edit advance draft':'New employee advance'),'record'=>$r,'fields'=>$fields,'action'=>route('custodies.'.($edit?'update':'store'),$edit?['id'=>$r['id']]:[]),'button'=>t('Save draft'),'changeReason'=>$edit,'context'=>t('Record cash entrusted to an employee. Attach signed handover evidence, then request approval. Project advances reserve their approved budget line; expense receipts and cash returns settle the advance later.')]);
    }
    public function store(): void {$id=CustodyRepository::save($_POST);$this->redirect(route('custodies.show',['id'=>$id]));}
    public function edit(int $id): void {if(!CustodyRepository::editable($id))throw new HttpException(409,'Advance locked.');$this->form(CustodyRepository::find($id),true);}
    public function update(int $id): void {CustodyRepository::save($_POST,$id,(string)($_POST['reason']??''));$this->redirect(route('custodies.show',['id'=>$id]));}
    public function show(int $id): void
    {
        $r=CustodyRepository::find($id)??throw new HttpException(404,'Advance unavailable.');$access=[];
        foreach(['edit','submit','delete','export','settle'] as $verb)$access[$verb]=CustodyRepository::find($id,$verb)!==null;
        $this->view('custody::show',['title'=>$r['number'],'record'=>$r,'access'=>$access,'settlements'=>CustodyRepository::settlements($id)]);
    }
    public function submit(int $id): void {$ap=CustodyRepository::submit($id);$this->redirect(route('approvals.show',['id'=>$ap]));}
    public function delete(int $id): void {CustodyRepository::delete($id,(string)($_POST['reason']??''));$this->redirect(route('custodies.index'));}
    public function createSettlement(int $id): void
    {
        $r=CustodyRepository::find($id,'settle')??throw new HttpException(404,'Advance unavailable.');
        if(!in_array($r['status'],['open','partially_settled'],true))throw new HttpException(409,'Advance is not open for settlement.');
        $this->settlementForm($r,[],false);
    }
    private function settlementForm(array $r,array $s,bool $edit): void
    {
        $fields=CustodyRepository::settlementFields();foreach(['expense_category'=>['expense'],'department_id'=>['expense'],'gl_account_id'=>['expense','loan','salary'],'target_user_id'=>['transfer'],'target_party_id'=>['transfer'],'vendor_bill_id'=>['vendor']] as $field=>$kinds)$fields[$field]['when']=['kind'=>$kinds];if($edit)$fields['kind']['options']=[$s['kind']=>$fields['kind']['options'][$s['kind']]];
        $this->view('finance::form',['title'=>t($edit?'Edit settlement draft':'New advance settlement').' · '.$r['number'],'record'=>$s,'fields'=>$fields,'action'=>route('custodies.settlements.'.($edit?'update':'store'),['id'=>$r['id']]+($edit?['child'=>$s['id']]:[])),'button'=>t('Save draft'),'changeReason'=>$edit,'context'=>t('Expense receipts record costs without moving cash again. Cash returns credit the original safe after approval. Attach receipts or a signed return receipt. Posted and pending settlements share the advance remainder.').' '.t('Outstanding amount').': '.CustodyRepository::remaining($r).' '.$r['currency']]);
    }
    public function storeSettlement(int $id): void {$s=CustodyRepository::saveSettlement($id,$_POST);$this->redirect(route('custodies.settlements.show',['id'=>$id,'child'=>$s]));}
    public function editSettlement(int $id,int $child): void
    {
        $r=CustodyRepository::find($id,'settle')??throw new HttpException(404,'Advance unavailable.');$s=CustodyRepository::settlement($id,$child,'settle')??throw new HttpException(404,'Settlement unavailable.');
        if($s['status']!=='draft')throw new HttpException(409,'Settlement locked.');$this->settlementForm($r,$s,true);
    }
    public function updateSettlement(int $id,int $child): void {CustodyRepository::saveSettlement($id,$_POST,$child,(string)($_POST['reason']??''));$this->redirect(route('custodies.settlements.show',['id'=>$id,'child'=>$child]));}
    public function showSettlement(int $id,int $child): void
    {
        $r=CustodyRepository::find($id)??throw new HttpException(404,'Advance unavailable.');$s=CustodyRepository::settlement($id,$child)??throw new HttpException(404,'Settlement unavailable.');$access=[];
        foreach(['settle','settle_submit','settle_reverse','export'] as $verb)$access[$verb]=CustodyRepository::settlement($id,$child,$verb)!==null;
        $this->view('custody::settlement',['title'=>$s['number'],'record'=>$r,'settlement'=>$s,'access'=>$access]);
    }
    public function submitSettlement(int $id,int $child): void {$ap=CustodyRepository::submitSettlement($id,$child);$this->redirect(route('approvals.show',['id'=>$ap]));}
    public function reverseSettlement(int $id,int $child): void {$ap=CustodyRepository::reverseSettlement($id,$child,(string)($_POST['reason']??''));$this->redirect(route('approvals.show',['id'=>$ap]));}
    public function deleteSettlement(int $id,int $child): void {CustodyRepository::delete($id,(string)($_POST['reason']??''),$child);$this->redirect(route('custodies.show',['id'=>$id]));}
    public function pdf(int $id): void {$this->document($id);}
    public function settlementPdf(int $id,int $child): void {$this->document($id,$child);}
    private function document(int $id,?int $child=null): void
    {
        $r=CustodyRepository::find($id)??throw new HttpException(404,'Advance unavailable.');CustodyRepository::find($id,'export')??throw new HttpException(403,'Export outside your scope.');
        $s=$child?(CustodyRepository::settlement($id,$child)??throw new HttpException(404,'Settlement unavailable.')):null;
        $pdf=Pdf::make();$pdf->WriteHTML(View::partial('custody::pdf',['record'=>$r,'settlement'=>$s]));Audit::log($child?'custody_settlement':'custody',$child??$id,'export',null,['format'=>'pdf']);
        header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.($s?$s['number']:$r['number']).'.pdf"');echo $pdf->Output('','S');
    }
}
