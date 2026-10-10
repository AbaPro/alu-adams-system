<?php
declare(strict_types=1);

namespace App\Modules\Projects;

use App\Core\{Controller, Flash, HttpException, Request};

final class ProjectController extends Controller
{
    public function index(): void
    {
        $this->view('projects::index', ['title' => t('Projects')]);
    }

    public function create(): void
    {
        $this->form([]);
    }

    public function store(): void
    {
        $id = ProjectRepository::save($this->validated());
        Flash::set('success', t('Project created.'));
        $this->redirect(route('projects.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('projects::show', ['title' => $record['name'], 'record' => $record,
            'fields' => ProjectRepository::detailFields($record), 'zones' => ProjectRepository::children($id, 'zones'), 'members' => ProjectRepository::children($id, 'members'),
            'canEdit' => ProjectRepository::find($id, 'projects.edit') !== null,
            'canDelete' => ProjectRepository::find($id, 'projects.delete') !== null]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'projects.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'projects.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ProjectRepository::save($data, $id, $reason);
        Flash::set('success', t('Project updated.'));
        $this->redirect(route('projects.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'projects.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        ProjectRepository::delete($id, $reason);
        Flash::set('success', t('Project deleted.'));
        $this->redirect(route('projects.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = ProjectRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('projects.edit', ['id' => $id]) : route('projects.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'projects.view'): array
    {
        return ProjectRepository::find($id, $permission) ?? throw new HttpException(404, 'Project not found.');
    }

    private function form(array $record): void
    {
        $this->view('projects::form', ['title' => t(empty($record['id']) ? 'New project' : 'Edit project'),
            'record' => $record, 'fields' => ProjectRepository::detailFields($record)]);
    }

    public function createChild(int $id, string $kind): void { $this->childForm($id, $kind, []); }
    public function editChild(int $id, string $kind, int $link): void
    {
        $record = ProjectRepository::child($id, $kind, $link) ?? throw new HttpException(404, 'Record not found.');
        $this->childForm($id, $kind, $record);
    }
    public function storeChild(int $id, string $kind): void { $this->saveChild($id, $kind); }
    public function updateChild(int $id, string $kind, int $link): void { $this->saveChild($id, $kind, $link); }
    private function saveChild(int $id, string $kind, ?int $link = null): void
    {
        $this->find($id, 'projects.edit');
        if ($link && !ProjectRepository::child($id, $kind, $link)) { throw new HttpException(404, 'Record not found.'); }
        [$data, $errors] = ProjectRepository::validateChild($id, $kind, $_POST, $link);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($_POST, $errors);
            $this->redirect(route($link ? 'projects.children.edit' : 'projects.children.create', ['id' => $id, 'kind' => $kind] + ($link ? ['link' => $link] : [])));
        }
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ProjectRepository::saveChild($id, $kind, $data, $link, $reason);
        Flash::set('success', t('Project record saved.'));
        $this->redirect(route('projects.show', ['id' => $id]));
    }
    public function deleteChild(int $id, string $kind, int $link): void
    {
        $reason = $this->validate(['_reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['_reason'];
        ProjectRepository::deleteChild($id, $kind, $link, $reason);
        Flash::set('success', t('Project record removed.'));
        $this->redirect(route('projects.show', ['id' => $id]));
    }
    private function childForm(int $id, string $kind, array $record): void
    {
        $parent = $this->find($id, 'projects.edit');
        $fields = ProjectRepository::childFields($kind, $id);
        if ($kind === 'zones' && !empty($record['id'])) { unset($fields['parent_id']['options'][$record['id']]); }
        $this->view('projects::child_form', ['title' => t($kind === 'zones' ? (empty($record['id']) ? 'Add zone' : 'Edit zone') : (empty($record['id']) ? 'Add team member' : 'Edit team member')),
            'parent' => $parent, 'record' => $record, 'kind' => $kind, 'fields' => $fields]);
    }
}
