<?php
declare(strict_types=1);

namespace App\Modules\Vendors;

use App\Core\{Controller, Flash, HttpException, Request};

final class VendorController extends Controller
{
    public function index(): void
    {
        $this->view('vendors::index', ['title' => t('Vendors')]);
    }

    public function create(): void
    {
        $this->form([]);
    }

    public function store(): void
    {
        $id = VendorRepository::save($this->validated());
        Flash::set('success', t('Vendor created.'));
        $this->redirect(route('vendors.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('vendors::show', ['title' => $record['name'], 'record' => $record, 'fields' => VendorRepository::fields(), 'contacts' => can('contacts.view') ? \App\Modules\Contacts\ContactRepository::forOwner('vendor', $id) : [],]);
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
        VendorRepository::save($data, $id, $reason);
        Flash::set('success', t('Vendor updated.'));
        $this->redirect(route('vendors.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id);
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        VendorRepository::delete($id, $reason);
        Flash::set('success', t('Vendor deleted.'));
        $this->redirect(route('vendors.index'));
    }

    public function approval(int $id): void
    {
        $this->find($id);
        $data = $this->validate(['approved' => 'required|in:0,1', 'reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500']);
        VendorRepository::setApproved($id, (bool) $data['approved'], $data['reason']);
        Flash::set('success', t('Supplier approval updated.'));
        $this->redirect(route('vendors.show', ['id' => $id]));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = VendorRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('vendors.edit', ['id' => $id]) : route('vendors.create'));
        }
        return $data;
    }

    private function find(int $id): array
    {
        return VendorRepository::find($id) ?? throw new HttpException(404, 'Vendor not found.');
    }

    private function form(array $record): void
    {
        $this->view('vendors::form', ['title' => t(empty($record['id']) ? 'New vendor' : 'Edit vendor'),
            'record' => $record, 'fields' => VendorRepository::fields()]);
    }
}
