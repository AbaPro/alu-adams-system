<?php
declare(strict_types=1);

namespace App\Modules\Lookups;

use App\Core\{Controller, Flash, HttpException};

final class LookupController extends Controller
{
    public function index(): void
    {
        $this->view('lookups::index', ['title' => t('Lookups'), 'definitions' => LookupDefinition::all()]);
    }

    public function listing(string $type): void
    {
        $def = LookupDefinition::get($type);
        $this->view('lookups::list', ['title' => t($def['label']), 'type' => $type, 'definition' => $def]);
    }

    public function create(string $type): void
    {
        $this->form($type, []);
    }

    public function store(string $type): void
    {
        $data = $this->validated($type);
        $id = LookupRepository::save($type, $data);
        Flash::set('success', t('Lookup created.'));
        $this->redirect(route('lookups.show', ['type' => $type, 'id' => $id]));
    }

    public function show(string $type, int $id): void
    {
        $row = $this->find($type, $id);
        $this->view('lookups::show', ['title' => $row['name'], 'type' => $type, 'record' => $row,
            'definition' => LookupDefinition::get($type), 'options' => $this->options($type, $id)]);
    }

    public function edit(string $type, int $id): void
    {
        $this->form($type, $this->find($type, $id));
    }

    public function update(string $type, int $id): void
    {
        $this->find($type, $id);
        $data = $this->validated($type, $id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        LookupRepository::save($type, $data, $id, $reason);
        Flash::set('success', t('Lookup updated.'));
        $this->redirect(route('lookups.show', ['type' => $type, 'id' => $id]));
    }

    public function destroy(string $type, int $id): void
    {
        $this->find($type, $id);
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        LookupRepository::delete($type, $id, $reason);
        Flash::set('success', t('Lookup deleted.'));
        $this->redirect(route('lookups.list', ['type' => $type]));
    }

    private function validated(string $type, ?int $id = null): array
    {
        [$data, $errors] = LookupRepository::validate($type, $_POST, $id);
        if ($errors) {
            if (\App\Core\Request::isAjax()) {
                $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422);
            }
            Flash::withInput($_POST, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('lookups.edit', ['type' => $type, 'id' => $id]) : route('lookups.create', ['type' => $type]));
        }
        return $data;
    }

    private function find(string $type, int $id): array
    {
        return LookupRepository::find($type, $id) ?? throw new HttpException(404, 'Lookup record not found.');
    }

    private function options(string $type, ?int $id): array
    {
        $options = [];
        foreach (LookupDefinition::get($type)['fields'] as $key => $field) {
            if (isset($field['reference'])) {
                $options[$key] = LookupRepository::options($field['reference'], $field['reference'] === $type ? $id : null);
            }
        }
        return $options;
    }

    private function form(string $type, array $row): void
    {
        $def = LookupDefinition::get($type);
        $this->view('lookups::form', ['title' => t(empty($row['id']) ? 'New lookup' : 'Edit lookup'),
            'type' => $type, 'definition' => $def, 'record' => $row, 'options' => $this->options($type, $row['id'] ?? null)]);
    }
}
