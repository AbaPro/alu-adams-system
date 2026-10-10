<?php
declare(strict_types=1);

namespace App\Modules\Materials;

use App\Core\{Controller, Flash, HttpException, Request};

final class MaterialController extends Controller
{
    public function index(): void
    {
        $this->view('materials::index', ['title' => t('Materials')]);
    }

    public function create(): void
    {
        $this->form([]);
    }

    public function store(): void
    {
        $id = MaterialRepository::save($this->validated());
        Flash::set('success', t('Material created.'));
        $this->redirect(route('materials.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('materials::show', ['title' => $record['name'], 'record' => $record,
            'fields' => MaterialRepository::visibleFields(true), 'suppliers' => MaterialRepository::suppliers($id),
            'canEdit' => MaterialRepository::find($id, 'materials.edit') !== null,
            'canDelete' => MaterialRepository::find($id, 'materials.delete') !== null]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'materials.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'materials.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        MaterialRepository::save($data, $id, $reason);
        Flash::set('success', t('Material updated.'));
        $this->redirect(route('materials.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'materials.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        MaterialRepository::delete($id, $reason);
        Flash::set('success', t('Material deleted.'));
        $this->redirect(route('materials.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = MaterialRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('materials.edit', ['id' => $id]) : route('materials.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'materials.view'): array
    {
        return MaterialRepository::find($id, $permission) ?? throw new HttpException(404, 'Material not found.');
    }

    private function form(array $record): void
    {
        $this->view('materials::form', ['title' => t(empty($record['id']) ? 'New material' : 'Edit material'),
            'record' => $record, 'fields' => MaterialRepository::visibleFields(true)]);
    }

    public function createSupplier(int $id): void { $this->supplierForm($id, []); }
    public function editSupplier(int $id, int $link): void
    {
        $record = MaterialRepository::supplier($id, $link) ?? throw new HttpException(404, 'Supplier link not found.');
        $this->supplierForm($id, $record);
    }
    public function storeSupplier(int $id): void { $this->saveSupplier($id); }
    public function updateSupplier(int $id, int $link): void { $this->saveSupplier($id, $link); }
    private function saveSupplier(int $id, ?int $link = null): void
    {
        $this->find($id, 'materials.edit');
        if ($link && !MaterialRepository::supplier($id, $link)) { throw new HttpException(404, 'Supplier link not found.'); }
        [$data, $errors] = MaterialRepository::validateSupplier($_POST, $id, $link);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($_POST, $errors);
            $this->redirect($link ? route('materials.suppliers.edit', ['id' => $id, 'link' => $link]) : route('materials.suppliers.create', ['id' => $id]));
        }
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        MaterialRepository::saveSupplier($id, $data, $link, $reason);
        Flash::set('success', t('Supplier link saved.'));
        $this->redirect(route('materials.show', ['id' => $id]));
    }
    public function deleteSupplier(int $id, int $link): void
    {
        $reason = $this->validate(['_reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['_reason'];
        MaterialRepository::deleteSupplier($id, $link, $reason);
        Flash::set('success', t('Supplier link removed.'));
        $this->redirect(route('materials.show', ['id' => $id]));
    }
    private function supplierForm(int $id, array $record): void
    {
        $material = $this->find($id, 'materials.edit');
        $this->view('materials::supplier_form', ['title' => t(empty($record['id']) ? 'Add supplier' : 'Edit supplier'),
            'material' => $material, 'record' => $record, 'fields' => MaterialRepository::visibleSupplierFields(true)]);
    }
}
