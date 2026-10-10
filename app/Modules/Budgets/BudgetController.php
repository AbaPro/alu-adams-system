<?php
declare(strict_types=1);
namespace App\Modules\Budgets;
use App\Core\{Audit, Controller, HttpException, Pdf, View};
final class BudgetController extends Controller
{
    public function index(): void { $this->view('budgets::index',['title'=>t('Project budgets')]); }
    private function find(int $id, string $permission = ''): array { return BudgetRepository::find($id,$permission) ?? throw new HttpException(404,'Budget not found.'); }
    private function reason(string $key = 'reason'): string { return $this->validate([$key=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:500'])[$key]; }
    public function create(): void { $this->view('budgets::form',['title'=>t('New project budget'),'record'=>['project_id'=>(int)($_GET['project_id'] ?? 0)],'fields'=>BudgetRepository::fields(true)]); }
    public function store(): void { $id=BudgetRepository::create($_POST); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function edit(int $id): void
    {
        $r=BudgetRepository::editable($id) ?? throw new HttpException(409,'Budget is not an editable draft.');
        $this->view('budgets::form',['title'=>t('Edit budget notes'),'record'=>$r,'fields'=>['notes'=>BudgetRepository::fields()['notes']]]);
    }
    public function update(int $id): void { BudgetRepository::update($id,$_POST,$this->reason()); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function show(int $id): void
    {
        $r=$this->find($id); $this->view('budgets::show',['title'=>t('Project budget') . ' #' . $id,'record'=>$r,'lines'=>BudgetRepository::lines($id),'totals'=>BudgetRepository::totals($id),'extensions'=>BudgetRepository::extensions($id),'consumption'=>BudgetRepository::consumption($id),'canEdit'=>BudgetRepository::editable($id)!==null,'canExtend'=>BudgetRepository::find($id,BudgetRepository::PREFIX . 'request_extension')!==null]);
    }
    public function destroy(int $id): void { BudgetRepository::delete($id,$this->reason('deletion_reason')); $this->redirect(route('budgets.index')); }
    public function submit(int $id): void { $a=BudgetRepository::submit($id); $this->redirect(route('approvals.show',['id'=>$a])); }
    public function reopen(int $id): void { BudgetRepository::reopen($id,$this->reason('reopen_reason')); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function createLine(int $id): void { $this->lineForm($id,[]); }
    public function editLine(int $id, int $link): void
    {
        $l=BudgetRepository::line($link,BudgetRepository::PREFIX . 'edit') ?? throw new HttpException(404,'Line not found.'); if ((int)$l['budget_id']!==$id) { throw new HttpException(404,'Line not found.'); } $this->lineForm($id,$l);
    }
    private function lineForm(int $id, array $l): void
    {
        $b=BudgetRepository::editable($id) ?? throw new HttpException(409,'Budget is not an editable draft.'); $f=BudgetRepository::lineFields(true);
        if (!empty($l['material_id']) && !isset($f['material_id']['options'][$l['material_id']])) { $f['material_id']['options'][$l['material_id']]='Restricted'; }
        if (!empty($l['category']) && !isset($f['category']['options'][$l['category']])) { $f['category']['options'][$l['category']]=$l['category']; }
        $this->view('budgets::line_form',['title'=>t(empty($l['id']) ? 'Add budget line' : 'Edit budget line'),'budget'=>$b,'record'=>$l,'fields'=>$f]);
    }
    public function storeLine(int $id): void { BudgetRepository::saveLine($id,$_POST); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function updateLine(int $id, int $link): void { BudgetRepository::saveLine($id,$_POST,$link,$this->reason()); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function deleteLine(int $id, int $link): void { BudgetRepository::deleteLine($id,$link,$this->reason('_reason')); $this->redirect(route('budgets.show',['id'=>$id])); }
    public function createExtension(int $id): void { $l=BudgetRepository::line($id,BudgetRepository::PREFIX . 'request_extension') ?? throw new HttpException(404,'Line not found.'); $this->extensionForm($l,[]); }
    public function editExtension(int $id): void
    {
        $e=BudgetRepository::extension($id,BudgetRepository::PREFIX . 'request_extension') ?? throw new HttpException(404,'Extension not found.'); if ($e['status']!=='draft') { throw new HttpException(409,'Only draft proposals can be edited.'); }
        $this->extensionForm(BudgetRepository::line((int)$e['budget_line_id'],BudgetRepository::PREFIX . 'request_extension'),$e);
    }
    private function extensionForm(array $l, array $e): void
    {
        $b=$this->find((int)$l['budget_id'],BudgetRepository::PREFIX . 'request_extension'); if ($b['status']!=='approved') { throw new HttpException(409,'Extensions require an approved budget.'); }
        $this->view('budgets::extension_form',['title'=>t(empty($e['id']) ? 'Request budget extension' : 'Edit budget extension'),'budget'=>$b,'line'=>$l,'limits'=>BudgetRepository::limits($l),'record'=>$e,'fields'=>BudgetRepository::extensionFields()]);
    }
    public function storeExtension(int $id): void { $e=BudgetRepository::saveExtension($id,$_POST); $this->redirect(route('budgets.extensions.show',['id'=>$e])); }
    public function updateExtension(int $id): void { $e=BudgetRepository::extension($id,BudgetRepository::PREFIX . 'request_extension') ?? throw new HttpException(404,'Extension not found.'); BudgetRepository::saveExtension((int)$e['budget_line_id'],$_POST,$id); $this->redirect(route('budgets.extensions.show',['id'=>$id])); }
    public function showExtension(int $id): void
    {
        $e=BudgetRepository::extension($id) ?? throw new HttpException(404,'Extension not found.'); $l=BudgetRepository::line((int)$e['budget_line_id']); $b=$this->find((int)$l['budget_id']);
        $this->view('budgets::extension_show',['title'=>t('Budget extension') . ' #' . $id,'record'=>$e,'line'=>$l,'budget'=>$b,'canEdit'=>BudgetRepository::extensionEditable($id)]);
    }
    public function submitExtension(int $id): void { $a=BudgetRepository::submitExtension($id); $this->redirect(route('approvals.show',['id'=>$a])); }
    public function pdf(int $id): void
    {
        $r=$this->find($id); $this->find($id,BudgetRepository::PREFIX . 'export'); $pdf=Pdf::make(); $pdf->WriteHTML(View::partial('budgets::pdf',['record'=>$r,'lines'=>BudgetRepository::lines($id),'totals'=>BudgetRepository::totals($id)]));
        Audit::log('project_budget',$id,'export',null,['format'=>'pdf']); header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="budget-' . $id . '.pdf"'); echo $pdf->Output('','S');
    }
}
