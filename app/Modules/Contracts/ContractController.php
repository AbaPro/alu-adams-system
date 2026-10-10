<?php
declare(strict_types=1);
namespace App\Modules\Contracts;
use App\Core\{Audit, Controller, HttpException, Pdf, View};
use App\Modules\Commercial\QuotationRepository;
final class ContractController extends Controller
{
    public function index(): void { $this->view('contracts::index',['title'=>t('Contracts')]); }
    private function find(int $id, string $permission = 'contracts.view'): array { return ContractRepository::find($id,$permission) ?? throw new HttpException(404,'Contract not found.'); }
    public function show(int $id): void
    {
        $r=$this->find($id); $this->view('contracts::show',['title'=>$r['number'],'record'=>$r,'fields'=>ContractRepository::detailFields($r),'extensions'=>ContractRepository::extensions($id),
            'canEdit'=>ContractRepository::editable($id)!==null,'canSign'=>ContractRepository::find($id,'contracts.sign')!==null,'canExtend'=>ContractRepository::find($id,'contracts.extend')!==null]);
    }
    public function create(): void
    {
        $r=[];
        if (!empty($_GET['project_id'])) { $r['project_id']=(int)$_GET['project_id']; }
        if (!empty($_GET['quotation_id'])) { $q=QuotationRepository::find((int)$_GET['quotation_id']); if ($q && $q['status']==='accepted') { $r+=['quotation_id'=>$q['id'],'value'=>$q['total'],'vat_rate'=>$q['vat_rate']]; } }
        $this->form($r);
    }
    public function edit(int $id): void { $this->form(ContractRepository::editable($id) ?? throw new HttpException(409,'Contract is not an editable draft.')); }
    private function form(array $r): void { $f=ContractRepository::detailFields($r); $f['vat_rate']['default']=setting('finance.vat_rate',14); $this->view('contracts::form',['title'=>t(empty($r['id']) ? 'New contract' : 'Edit contract'),'record'=>$r,'fields'=>$f]); }
    public function store(): void { $id=ContractRepository::save($_POST); $this->redirect(route('contracts.show',['id'=>$id])); }
    public function update(int $id): void { ContractRepository::save($_POST,$id,$this->validate(['reason'=>'nullable|string|max:500'])['reason']); $this->redirect(route('contracts.show',['id'=>$id])); }
    public function destroy(int $id): void { ContractRepository::delete($id,$this->validate(['deletion_reason'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:500'])['deletion_reason']); $this->redirect(route('contracts.index')); }
    public function sign(int $id): void { ContractRepository::sign($id,$_POST); $this->redirect(route('contracts.show',['id'=>$id])); }
    public function createExtension(int $id): void { $this->extensionForm($this->find($id,'contracts.extend'),[]); }
    public function editExtension(int $id): void
    {
        $e=ContractRepository::extension($id,'contracts.extend') ?? throw new HttpException(404,'Extension not found.');
        if ($e['status']!=='draft') { throw new HttpException(409,'Only draft extensions can be edited.'); }
        $this->extensionForm($this->find((int)$e['contract_id'],'contracts.extend'),$e);
    }
    private function extensionForm(array $r, array $e): void
    {
        if ($r['status']!=='signed') { throw new HttpException(409,'Extensions require a signed contract.'); }
        $this->view('contracts::extension_form',['title'=>t(empty($e['id']) ? 'New extension' : 'Edit extension'),'contract'=>$r,'record'=>$e,'fields'=>ContractRepository::extensionFields()]);
    }
    public function storeExtension(int $id): void { $e=ContractRepository::saveExtension($id,$_POST); $this->redirect(route('contracts.extensions.show',['id'=>$e])); }
    public function updateExtension(int $id): void
    {
        $e=ContractRepository::extension($id,'contracts.extend') ?? throw new HttpException(404,'Extension not found.'); ContractRepository::saveExtension((int)$e['contract_id'],$_POST,$id); $this->redirect(route('contracts.extensions.show',['id'=>$id]));
    }
    public function showExtension(int $id): void
    {
        $e=ContractRepository::extension($id) ?? throw new HttpException(404,'Extension not found.'); $r=$this->find((int)$e['contract_id']);
        $this->view('contracts::extension_show',['title'=>t('Contract extension') . ' #' . $id,'record'=>$e,'contract'=>$r,'canEdit'=>ContractRepository::extensionEditable($id)]);
    }
    public function submitExtension(int $id): void { $a=ContractRepository::submitExtension($id); $this->redirect(route('approvals.show',['id'=>$a])); }
    public function pdf(int $id): void
    {
        $r=$this->find($id); $this->find($id,'contracts.export'); $pdf=Pdf::make();
        $pdf->WriteHTML(View::partial('contracts::pdf',['record'=>$r,'fields'=>ContractRepository::detailFields($r),'extensions'=>ContractRepository::extensions($id)]));
        Audit::log('contract',$id,'export',null,['format'=>'pdf']); header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="contract-' . $id . '.pdf"'); echo $pdf->Output('','S');
    }
}
