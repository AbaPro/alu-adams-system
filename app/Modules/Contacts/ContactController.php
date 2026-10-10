<?php
declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Core\{Controller, Flash, HttpException, Request};

final class ContactController extends Controller
{
    public function index(): void
    {
        $this->view('contacts::index', ['title' => t('Contacts')]);
    }

    public function create(): void
    {
        $row = ['owner_type' => 'other'];
        $type = (string) ($_GET['owner_type'] ?? 'other');
        if (isset(ContactRepository::owners()[$type]) && can(ContactRepository::owners()[$type]['view'])) {
            $row = ['owner_type' => $type, 'owner_id' => (int) ($_GET['owner_id'] ?? 0)];
        }
        $this->form($row);
    }

    public function store(): void
    {
        $id = ContactRepository::save($this->validated());
        Flash::set('success', t('Contact created.'));
        $this->redirect(route('contacts.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('contacts::show', ['title' => $record['name'], 'record' => $record, 'fields' => ContactRepository::fields(), 'owners' => ContactRepository::owners(),]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id));
    }

    public function update(int $id): void
    {
        $this->find($id);
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ContactRepository::save($data, $id, $reason);
        Flash::set('success', t('Contact updated.'));
        $this->redirect(route('contacts.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id);
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        ContactRepository::delete($id, $reason);
        Flash::set('success', t('Contact deleted.'));
        $this->redirect(route('contacts.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        $type = (string) ($input['owner_type'] ?? 'other');
        if (isset(ContactRepository::owners()[$type]) && array_key_exists($type . '_owner_id', $input)) {
            $input['owner_id'] = $input[$type . '_owner_id'];
        }
        [$data, $errors] = ContactRepository::validate($input);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('contacts.edit', ['id' => $id]) : route('contacts.create'));
        }
        return $data;
    }

    private function find(int $id): array
    {
        return ContactRepository::find($id) ?? throw new HttpException(404, 'Contact not found.');
    }

    private function form(array $record): void
    {
        $ownerOptions = [];
        foreach (ContactRepository::owners() as $type => $owner) {
            if (can($owner['view'])) { $ownerOptions[$type] = ContactRepository::ownerOptions($type); }
        }
        $this->view('contacts::form', ['title' => t(empty($record['id']) ? 'New contact' : 'Edit contact'),
            'record' => $record, 'fields' => ContactRepository::fields(), 'ownerOptions' => $ownerOptions, 'owners' => ContactRepository::owners()]);
    }
}
