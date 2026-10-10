<?php
declare(strict_types=1);
namespace App\Modules\Commercial;
use App\Core\{Audit, Controller, Flash, HttpException, Pdf, Request, View};
final class QuotationController extends Controller
{
    public function index(): void { $this->view('commercial::quotation_index', ['title' => t('Quotations')]); }
    private function find(int $id, string $permission = 'quotations.view'): array { return QuotationRepository::find($id, $permission) ?? throw new HttpException(404, 'Quotation not found.'); }
    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('commercial::quotation_show', ['title' => $record['number'] . ' · R' . $record['revision'], 'record' => $record, 'items' => QuotationRepository::items($id), 'canEdit' => QuotationRepository::editable($id) !== null,
            'canSend' => QuotationRepository::find($id, 'quotations.send') !== null]);
    }
    public function create(int $id): void
    {
        $lead = LeadRepository::find($id) ?? throw new HttpException(404, 'Lead not found.');
        $this->form([], $lead);
    }
    public function store(int $id): void
    {
        $new = QuotationRepository::create($id, $this->validated(null, $id));
        $this->redirect(route('quotations.show', ['id' => $new]));
    }
    public function edit(int $id): void
    {
        $record = QuotationRepository::editable($id) ?? throw new HttpException(409, 'Quotation is not an editable draft.');
        $this->form($record, null);
    }
    public function update(int $id): void
    {
        QuotationRepository::update($id, $this->validated($id), $this->validate(['reason' => 'nullable|string|max:500'])['reason']);
        $this->redirect(route('quotations.show', ['id' => $id]));
    }
    private function validated(?int $id = null, ?int $lead = null): array
    {
        [$data, $errors] = QuotationRepository::validate($_POST);
        if ($errors) { $this->invalid($errors, $id ? route('quotations.edit', ['id' => $id]) : route('quotations.create', ['id' => $lead])); }
        return $data;
    }
    private function invalid(array $errors, string $url): never
    {
        if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
        Flash::withInput($_POST, $errors); $this->redirect($url);
    }
    private function form(array $record, ?array $lead): void
    {
        $fields = QuotationRepository::fields(); $fields['vat_rate']['default'] = setting('finance.vat_rate', 14);
        $this->view('commercial::quotation_form', ['title' => t(empty($record['id']) ? 'New quotation' : 'Edit quotation'), 'record' => $record, 'lead' => $lead, 'fields' => $fields]);
    }
    public function createItem(int $id): void { $this->itemForm($id, []); }
    public function editItem(int $id, int $link): void { $this->itemForm($id, QuotationRepository::item($id, $link) ?? throw new HttpException(404, 'Item not found.')); }
    private function itemForm(int $id, array $record): void
    {
        $parent = QuotationRepository::editable($id) ?? throw new HttpException(409, 'Quotation is not an editable draft.');
        $fields = QuotationRepository::itemFields(true);
        if (!empty($record['product_id']) && !isset($fields['product_id']['options'][$record['product_id']])) { $fields['product_id']['options'][$record['product_id']] = 'Restricted'; }
        $this->view('commercial::item_form', ['title' => t(empty($record['id']) ? 'Add quotation item' : 'Edit quotation item'), 'parent' => $parent, 'record' => $record, 'fields' => $fields]);
    }
    public function storeItem(int $id): void { $this->saveItem($id); }
    public function updateItem(int $id, int $link): void { $this->saveItem($id, $link); }
    private function saveItem(int $id, ?int $link = null): void
    {
        $before = $link ? QuotationRepository::item($id, $link) : null;
        if ($link && !$before) { throw new HttpException(404, 'Item not found.'); }
        [, $errors] = QuotationRepository::validateItem($_POST, $before);
        if ($errors) { $this->invalid($errors, route($link ? 'quotations.items.edit' : 'quotations.items.create', ['id' => $id] + ($link ? ['link' => $link] : []))); }
        QuotationRepository::saveItem($id, $_POST, $link, $this->validate(['reason' => 'nullable|string|max:500'])['reason']);
        $this->redirect(route('quotations.show', ['id' => $id]));
    }
    public function deleteItem(int $id, int $link): void
    {
        QuotationRepository::deleteItem($id, $link, $this->reason('_reason'));
        $this->redirect(route('quotations.show', ['id' => $id]));
    }
    private function reason(string $key = 'reason'): string { return $this->validate([$key => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])[$key]; }
    public function submit(int $id): void { $approval = QuotationRepository::submit($id); $this->redirect(route('approvals.show', ['id' => $approval])); }
    public function send(int $id): void { QuotationRepository::send($id); $this->redirect(route('quotations.show', ['id' => $id])); }
    public function decide(int $id): void
    {
        $data = $this->validate(['decision' => 'required|string|in:accepted,rejected']);
        QuotationRepository::customerDecision($id, $data['decision'], $this->reason()); $this->redirect(route('quotations.show', ['id' => $id]));
    }
    public function revise(int $id): void { $new = QuotationRepository::revise($id, $this->reason('revision_reason')); $this->redirect(route('quotations.show', ['id' => $new])); }
    public function pdf(int $id): void
    {
        $record = $this->find($id);
        if (!QuotationRepository::find($id, 'quotations.export')) { throw new HttpException(404, 'Quotation not found.'); }
        $client = $record['client_id'] ? \App\Modules\Clients\ClientRepository::find($record['client_id']) : null;
        $pdf = Pdf::make(); $pdf->WriteHTML(View::partial('commercial::quotation_pdf', ['record' => $record, 'items' => QuotationRepository::items($id), 'clientName' => $client['name'] ?? ($record['client_id'] ? t('Restricted') : $record['client_snapshot'])]));
        Audit::log('quotation', $id, 'export', null, ['format' => 'pdf', 'revision' => $record['revision']]);
        header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="quotation-' . $id . '-r' . $record['revision'] . '.pdf"'); echo $pdf->Output('', 'S');
    }
}
