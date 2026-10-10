<?php
declare(strict_types=1);
namespace App\Modules\Stages;
use App\Core\{Controller, HttpException};
use App\Modules\Projects\ProjectRepository;
final class StageController extends Controller
{
    public function index(): void { $this->view('stages::index',['title'=>t('Stage plans')]); }
    private function reason(): string { return $this->validate(['reason'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:1000'])['reason']; }
    public function create(): void { $this->form(['project_id'=>(int)($_GET['project_id'] ?? 0)]); }
    public function edit(int $id): void { $this->form(StageRepository::editable($id) ?? throw new HttpException(409,'Only planned stages can be edited.')); }
    private function form(array $s): void
    {
        $project=(int)($s['project_id'] ?? 0); $f=StageRepository::fields(true,$project ?: null);
        if (!empty($s['id'])) { unset($f['project_id'],$f['stage_key']); }
        $this->view('stages::form',['title'=>t(empty($s['id']) ? 'Plan project stage' : 'Edit stage plan'),'record'=>$s,'fields'=>$f]);
    }
    public function store(): void { $id=StageRepository::save($_POST); $this->redirect(route('stages.show',['id'=>$id])); }
    public function update(int $id): void
    {
        $s=StageRepository::find($id,StageRepository::PREFIX . 'plan') ?? throw new HttpException(404,'Stage not found.');
        $input=$_POST; $input['project_id']=$s['project_id']; $input['stage_key']=$s['stage_key']; StageRepository::save($input,$id,$this->reason()); $this->redirect(route('stages.show',['id'=>$id]));
    }
    public function show(int $id): void { $s=StageRepository::find($id) ?? throw new HttpException(404,'Stage not found.'); $this->view('stages::show',['title'=>StageRepository::label($s),'record'=>$s,'owner'=>StageRepository::ownerName($s),'canEdit'=>StageRepository::editable($id)!==null,'canComplete'=>StageRepository::find($id,StageRepository::PREFIX . 'complete')!==null,'canLate'=>StageRepository::find($id,StageRepository::PREFIX . 'complete_late')!==null]); }
    public function destroy(int $id): void { StageRepository::delete($id,$this->reason()); $this->redirect(route('stages.index')); }
    public function start(int $id): void { StageRepository::start($id); $this->redirect(route('stages.show',['id'=>$id])); }
    public function complete(int $id): void { $a=StageRepository::complete($id,(string)($_POST['completion_reason'] ?? '')); $this->redirect($a ? route('approvals.show',['id'=>$a]) : route('stages.show',['id'=>$id])); }
}
