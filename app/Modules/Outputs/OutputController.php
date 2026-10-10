<?php
declare(strict_types=1);
namespace App\Modules\Outputs;
use App\Core\{Controller, HttpException};
final class OutputController extends Controller
{
    public function index(): void { $this->view('outputs::index',['title'=>t('Project output items')]); }
    private function reason(): string { return $this->validate(['reason'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:1000'])['reason']; }
    public function create(): void { $this->form(['project_id'=>(int)($_GET['project_id'] ?? 0)]); }
    public function edit(int $id): void { $this->form(OutputRepository::editable($id) ?? throw new HttpException(409,'Only untracked output items on active projects can be edited.')); }
    private function form(array $r): void { $this->view('outputs::form',['title'=>t(empty($r['id']) ? 'New output item' : 'Edit output item'),'record'=>$r,'fields'=>OutputRepository::formFields($r)]); }
    public function store(): void { $id=OutputRepository::save($_POST); $this->redirect(route('outputs.show',['id'=>$id])); }
    public function update(int $id): void { OutputRepository::save($_POST,$id,$this->reason()); $this->redirect(route('outputs.show',['id'=>$id])); }
    public function show(int $id): void
    {
        $r=OutputRepository::find($id) ?? throw new HttpException(404,'Output item not found.'); $f=OutputRepository::formFields($r); unset($f['project_id']); $estimateError=null;
        try { $estimate=OutputRepository::estimate($r); } catch (HttpException $e) { $estimate=[]; $estimateError=$e->getMessage(); }
        $this->view('outputs::show',['title'=>OutputRepository::label($r),'record'=>$r,'fields'=>$f,'estimate'=>$estimate,'estimateError'=>$estimateError,'canEdit'=>OutputRepository::editable($id)!==null,'canDelete'=>OutputRepository::editable($id,OutputRepository::PREFIX . 'delete')!==null]);
    }
    public function destroy(int $id): void { OutputRepository::delete($id,$this->reason()); $this->redirect(route('outputs.index')); }
    public function unit(int $id): void { $u=OutputRepository::unit($id) ?? throw new HttpException(404,'Unit not found.'); $r=OutputRepository::find((int)$u['project_item_id']); $this->view('outputs::unit',['title'=>$u['unit_code'],'unit'=>$u,'record'=>$r]); }
    public function units(): void { $this->view('outputs::units',['title'=>t('Physical units')]); }
    public function estimates(): void { $this->view('outputs::estimates',['title'=>t('Material estimates')]); }
}
