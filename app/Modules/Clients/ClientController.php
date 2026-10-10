<?php
declare(strict_types=1);

namespace App\Modules\Clients;

use App\Core\{Controller, Flash, HttpException, Request};

final class ClientController extends Controller
{
    public function index(): void
    {
        $this->view('clients::index', ['title' => t('Clients')]);
    }

    public function create(): void
    {
        $parent = (int) ($_GET['parent_client_id'] ?? 0);
        $this->form($parent ? ['parent_client_id' => $parent] : []);
    }

    public function store(): void
    {
        $id = ClientRepository::save($this->validated());
        Flash::set('success', t('Client created.'));
        $this->redirect(route('clients.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('clients::show', ['title' => $record['name'], 'record' => $record,
            'fields' => ClientRepository::fields(), 'parent' => $record['parent_client_id'] ? ClientRepository::find((int) $record['parent_client_id']) : null,
            'children' => ClientRepository::children($id), 'hasTotal' => count(ClientRepository::family($id)) > 1,
            'contacts' => can('contacts.view') ? \App\Modules\Contacts\ContactRepository::forOwner('client', $id) : [],
            'canEdit' => ClientRepository::find($id, 'clients.edit') !== null,
            'canDelete' => ClientRepository::find($id, 'clients.delete') !== null]);
    }

    public function total(int $id): void
    {
        $record = $this->find($id);
        $family = ClientRepository::family($id);
        if (count($family) < 2) { $this->redirect(route('clients.show', ['id' => $id])); return; }
        $this->view('clients::total', ['title' => $record['name'], 'record' => $record,
            'family' => $family, 'contacts' => ClientRepository::familyContacts($family)]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'clients.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'clients.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ClientRepository::save($data, $id, $reason);
        Flash::set('success', t('Client updated.'));
        $this->redirect(route('clients.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'clients.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        ClientRepository::delete($id, $reason);
        Flash::set('success', t('Client deleted.'));
        $this->redirect(route('clients.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = ClientRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('clients.edit', ['id' => $id]) : route('clients.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'clients.view'): array
    {
        return ClientRepository::find($id, $permission) ?? throw new HttpException(404, 'Client not found.');
    }

    private function form(array $record): void
    {
        $options = ClientRepository::options($record['id'] ?? null);
        if (!empty($record['id']) && !empty($record['parent_client_id']) && !isset($options[$record['parent_client_id']])) {
            $options[$record['parent_client_id']] = t('Restricted parent (keep existing relationship)');
        }
        $this->view('clients::form', ['title' => t(empty($record['id']) ? 'New client' : 'Edit client'),
            'record' => $record, 'fields' => ClientRepository::fields(), 'parentOptions' => $options]);
    }
}
