<?php
declare(strict_types=1);

namespace App\Modules\Commercial;

use App\Core\{Controller, Flash, HttpException, Request};

final class LeadController extends Controller
{
    public function index(): void
    {
        $this->view('commercial::lead_index', ['title' => t('Leads')]);
    }

    public function create(): void
    {
        $this->form(['sales_user_id' => \App\Core\Auth::id()]);
    }

    public function store(): void
    {
        $id = LeadRepository::save($this->validated());
        Flash::set('success', t('Lead created.'));
        $this->redirect(route('leads.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('commercial::lead_show', ['title' => $record['name'], 'record' => $record,
            'fields' => LeadRepository::detailFields($record), 'quotations' => QuotationRepository::forLead($id),
            'canEdit' => LeadRepository::find($id, 'leads.edit') !== null,
            'canDelete' => LeadRepository::find($id, 'leads.delete') !== null]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'leads.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'leads.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        LeadRepository::save($data, $id, $reason);
        Flash::set('success', t('Lead updated.'));
        $this->redirect(route('leads.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'leads.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        LeadRepository::delete($id, $reason);
        Flash::set('success', t('Lead deleted.'));
        $this->redirect(route('leads.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = LeadRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('leads.edit', ['id' => $id]) : route('leads.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'leads.view'): array
    {
        return LeadRepository::find($id, $permission) ?? throw new HttpException(404, 'Lead not found.');
    }

    private function form(array $record): void
    {
        $this->view('commercial::lead_form', ['title' => t(empty($record['id']) ? 'New lead' : 'Edit lead'),
            'record' => $record, 'fields' => LeadRepository::detailFields($record)]);
    }

    public function lost(int $id): void
    {
        $reason = $this->validate(['loss_reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['loss_reason'];
        LeadRepository::closeLost($id, $reason);
        Flash::set('success', t('Lead closed as lost.'));
        $this->redirect(route('leads.show', ['id' => $id]));
    }
}
