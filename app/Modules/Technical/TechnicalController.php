<?php
declare(strict_types=1);
namespace App\Modules\Technical;
use App\Core\{Controller, HttpException};
final class TechnicalController extends Controller
{
    /** Keep old bookmarks working without an extra navigation hub. */
    public function index(): void
    {
        foreach ([
            'technical.visits.view' => 'technical.visits.index',
            'technical.submittals.view' => 'technical.submittals.index',
            'technical.mto.view' => 'mto.index',
            'technical.work_orders.view' => 'work_orders.index',
        ] as $permission => $route) {
            if (can($permission)) {
                $this->redirect(route($route));
            }
        }
        throw new HttpException(403, 'You cannot open Technical office.');
    }
    private function reason(): string { return $this->validate(['reason'=>'required|string|min:' . (int)setting('justification.min_length',15) . '|max:1000'])['reason']; }
    public function visits(): void { $this->view('technical::visits',['title'=>t('Site visits')]); }
    public function submittals(): void { $this->view('technical::submittals',['title'=>t('Submittals')]); }
    public function createVisit(): void { $this->visitForm(['project_id'=>(int)($_GET['project_id'] ?? 0)]); }
    public function editVisit(int $id): void { $this->visitForm(VisitRepository::editable($id) ?? throw new HttpException(409,'Visit cannot be edited.')); }
    private function visitForm(array $r): void { $f=VisitRepository::fields(true,(int)($r['project_id'] ?? 0)); if (!empty($r['id'])) { unset($f['project_id']); if (!isset($f['visited_by']['options'][$r['visited_by']])) { $f['visited_by']['options'][$r['visited_by']]='Recorded visitor'; } } $this->view('technical::visit_form',['title'=>t(empty($r['id']) ? 'New site visit' : 'Edit site visit'),'record'=>$r,'fields'=>$f]); }
    public function storeVisit(): void { $id=VisitRepository::save($_POST); $this->redirect(route('technical.visits.show',['id'=>$id])); }
    public function updateVisit(int $id): void { VisitRepository::save($_POST,$id,$this->reason()); $this->redirect(route('technical.visits.show',['id'=>$id])); }
    public function visit(int $id): void { $r=VisitRepository::find($id) ?? throw new HttpException(404,'Visit not found.'); $fields=VisitRepository::fields(true,(int)$r['project_id']); $this->view('technical::visit',['title'=>t('Site visit') . ' #' . $id,'record'=>$r,'fields'=>$fields,'measurements'=>VisitRepository::measurements($id),'canEdit'=>VisitRepository::editable($id)!==null,'canDelete'=>VisitRepository::find($id,VisitRepository::PREFIX . 'delete')!==null]); }
    public function deleteVisit(int $id): void { VisitRepository::delete($id,$this->reason()); $this->redirect(route('technical.visits.index')); }
    public function createMeasurement(int $id): void { $this->measurementForm($id,[]); }
    public function editMeasurement(int $id, int $measurement): void { $this->measurementForm($id,VisitRepository::measurement($id,$measurement) ?? throw new HttpException(404,'Measurement not found.')); }
    private function measurementForm(int $id, array $r): void { $v=VisitRepository::editable($id) ?? throw new HttpException(409,'Visit cannot be edited.'); $fields=VisitRepository::measurementFields(true,(int)$v['project_id']); if (!empty($r['project_item_id']) && !isset($fields['project_item_id']['options'][$r['project_item_id']])) { $fields['project_item_id']['options'][$r['project_item_id']]='Restricted output item'; } $this->view('technical::measurement_form',['title'=>t($r ? 'Edit measurement' : 'Record measurement'),'visit'=>$v,'record'=>$r,'fields'=>$fields]); }
    public function storeMeasurement(int $id): void { VisitRepository::saveMeasurement($id,$_POST); $this->redirect(route('technical.visits.show',['id'=>$id])); }
    public function updateMeasurement(int $id, int $measurement): void { VisitRepository::saveMeasurement($id,$_POST,$measurement,$this->reason()); $this->redirect(route('technical.visits.show',['id'=>$id])); }
    public function deleteMeasurement(int $id, int $measurement): void { VisitRepository::deleteMeasurement($id,$measurement,$this->reason()); $this->redirect(route('technical.visits.show',['id'=>$id])); }
    public function createSubmittal(): void { $this->submittalForm(['project_id'=>(int)($_GET['project_id'] ?? 0)]); }
    public function editSubmittal(int $id): void { $this->submittalForm(SubmittalRepository::editable($id) ?? throw new HttpException(409,'Submittal cannot be edited.')); }
    private function submittalForm(array $r): void { $f=SubmittalRepository::fields(true); if (!empty($r['id'])) { unset($f['project_id'],$f['type']); } $this->view('technical::submittal_form',['title'=>t(empty($r['id']) ? 'New submittal' : 'Edit submittal'),'record'=>$r,'fields'=>$f]); }
    public function storeSubmittal(): void { $id=SubmittalRepository::save($_POST); $this->redirect(route('technical.submittals.show',['id'=>$id])); }
    public function updateSubmittal(int $id): void { $r=SubmittalRepository::find($id,SubmittalRepository::PREFIX . 'edit') ?? throw new HttpException(404,'Submittal not found.'); $input=$_POST; $input['project_id']=$r['project_id']; $input['type']=$r['type']; SubmittalRepository::save($input,$id,$this->reason()); $this->redirect(route('technical.submittals.show',['id'=>$id])); }
    public function submittal(int $id): void { $r=SubmittalRepository::find($id) ?? throw new HttpException(404,'Submittal not found.'); $this->view('technical::submittal',['title'=>$r['number'] . ' · Rev ' . $r['revision'],'record'=>$r,'fields'=>SubmittalRepository::fields(true),'history'=>SubmittalRepository::history($id),'responseFields'=>SubmittalRepository::responseFields(),'canEdit'=>SubmittalRepository::editable($id)!==null,'canSubmit'=>SubmittalRepository::find($id,SubmittalRepository::PREFIX . 'submit')!==null,'canRespond'=>SubmittalRepository::responseEditable($id),'canRevise'=>SubmittalRepository::find($id,SubmittalRepository::PREFIX . 'revise')!==null,'canDelete'=>SubmittalRepository::find($id,SubmittalRepository::PREFIX . 'delete')!==null]); }
    public function deleteSubmittal(int $id): void { SubmittalRepository::delete($id,$this->reason()); $this->redirect(route('technical.submittals.index')); }
    public function review(int $id): void { $a=SubmittalRepository::review($id); $this->redirect(route('approvals.show',['id'=>$a])); }
    public function send(int $id): void { SubmittalRepository::send($id,$this->reason()); $this->redirect(route('technical.submittals.show',['id'=>$id])); }
    public function reopen(int $id): void { SubmittalRepository::reopen($id,$this->reason()); $this->redirect(route('technical.submittals.show',['id'=>$id])); }
    public function respond(int $id): void { $a=SubmittalRepository::respond($id,$_POST,(string)($_POST['late_reason'] ?? '')); $this->redirect($a ? route('approvals.show',['id'=>$a]) : route('technical.submittals.show',['id'=>$id])); }
    public function revise(int $id): void { $new=SubmittalRepository::revise($id,$this->reason()); $this->redirect(route('technical.submittals.show',['id'=>$new])); }
}
