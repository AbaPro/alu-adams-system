<?php
declare(strict_types=1);

namespace App\Modules\Assets;

use App\Core\{Controller, Flash, HttpException, Request};

final class AssetController extends Controller
{
    public function index(): void
    {
        $this->view('assets::index', ['title' => t('Assets')]);
    }

    public function create(): void
    {
        $this->form([]);
    }

    public function store(): void
    {
        $id = AssetRepository::save($this->validated());
        Flash::set('success', t('Asset created.'));
        $this->redirect(route('assets.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('assets::show', ['title' => $record['name'], 'record' => $record,
            'fields' => AssetRepository::visibleFields(true), 'lines' => AssetRepository::maintenance($id),
            'canEdit' => AssetRepository::find($id, 'assets.edit') !== null,
            'canDelete' => AssetRepository::find($id, 'assets.delete') !== null]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'assets.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'assets.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        AssetRepository::save($data, $id, $reason);
        Flash::set('success', t('Asset updated.'));
        $this->redirect(route('assets.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'assets.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        AssetRepository::delete($id, $reason);
        Flash::set('success', t('Asset deleted.'));
        $this->redirect(route('assets.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = AssetRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('assets.edit', ['id' => $id]) : route('assets.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'assets.view'): array
    {
        return AssetRepository::find($id, $permission) ?? throw new HttpException(404, 'Asset not found.');
    }

    private function form(array $record): void
    {
        $this->view('assets::form', ['title' => t(empty($record['id']) ? 'New asset' : 'Edit asset'),
            'record' => $record, 'fields' => AssetRepository::visibleFields(true)]);
    }

    public function createMaintenance(int $id): void { $this->childForm($id, []); }
    public function editMaintenance(int $id, int $link): void
    {
        $record = AssetRepository::maintenanceLine($id, $link) ?? throw new HttpException(404, 'Record not found.');
        $this->childForm($id, $record);
    }
    public function storeMaintenance(int $id): void { $this->saveChild($id); }
    public function updateMaintenance(int $id, int $link): void { $this->saveChild($id, $link); }
    private function saveChild(int $id, ?int $link = null): void
    {
        $this->find($id, 'assets.edit');
        if ($link && !AssetRepository::maintenanceLine($id, $link)) { throw new HttpException(404, 'Record not found.'); }
        [$data, $errors] = AssetRepository::validateMaintenance($_POST);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($_POST, $errors);
            $this->redirect($link ? route('assets.maintenance.edit', ['id' => $id, 'link' => $link]) : route('assets.maintenance.create', ['id' => $id]));
        }
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        AssetRepository::saveMaintenance($id, $data, $link, $reason);
        Flash::set('success', t('Record saved.'));
        $this->redirect(route('assets.show', ['id' => $id]));
    }
    public function deleteMaintenance(int $id, int $link): void
    {
        $reason = $this->validate(['_reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['_reason'];
        AssetRepository::deleteMaintenance($id, $link, $reason);
        Flash::set('success', t('Record removed.'));
        $this->redirect(route('assets.show', ['id' => $id]));
    }
    private function childForm(int $id, array $record): void
    {
        $parent = $this->find($id, 'assets.edit');
        $this->view('assets::child_form', ['title' => t(empty($record['id']) ? 'Log maintenance' : 'Edit maintenance'),
            'parent' => $parent, 'record' => $record, 'fields' => AssetRepository::maintenanceFields(true)]);
    }
}
