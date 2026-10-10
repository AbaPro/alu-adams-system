<?php
declare(strict_types=1);

namespace App\Modules\Products;

use App\Core\{Controller, Flash, HttpException, Request};

final class ProductController extends Controller
{
    public function index(): void
    {
        $this->view('products::index', ['title' => t('Products')]);
    }

    public function create(): void
    {
        $this->form([]);
    }

    public function store(): void
    {
        $id = ProductRepository::save($this->validated());
        Flash::set('success', t('Product created.'));
        $this->redirect(route('products.show', ['id' => $id]));
    }

    public function show(int $id): void
    {
        $record = $this->find($id);
        $this->view('products::show', ['title' => $record['name'], 'record' => $record,
            'fields' => ProductRepository::visibleFields(true), 'lines' => ProductRepository::bom($id),
            'canEdit' => ProductRepository::find($id, 'products.edit') !== null,
            'canDelete' => ProductRepository::find($id, 'products.delete') !== null]);
    }

    public function edit(int $id): void
    {
        $this->form($this->find($id, 'products.edit'));
    }

    public function update(int $id): void
    {
        $this->find($id, 'products.edit');
        $data = $this->validated($id);
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ProductRepository::save($data, $id, $reason);
        Flash::set('success', t('Product updated.'));
        $this->redirect(route('products.show', ['id' => $id]));
    }

    public function destroy(int $id): void
    {
        $this->find($id, 'products.delete');
        $reason = $this->validate(['reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['reason'];
        ProductRepository::delete($id, $reason);
        Flash::set('success', t('Product deleted.'));
        $this->redirect(route('products.index'));
    }

    private function validated(?int $id = null): array
    {
        $input = $_POST;
        [$data, $errors] = ProductRepository::validate($input, $id);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($input, $errors);
            Flash::set('danger', t('Please fix the highlighted fields.'));
            $this->redirect($id ? route('products.edit', ['id' => $id]) : route('products.create'));
        }
        return $data;
    }

    private function find(int $id, string $permission = 'products.view'): array
    {
        return ProductRepository::find($id, $permission) ?? throw new HttpException(404, 'Product not found.');
    }

    private function form(array $record): void
    {
        $this->view('products::form', ['title' => t(empty($record['id']) ? 'New product' : 'Edit product'),
            'record' => $record, 'fields' => ProductRepository::visibleFields(true)]);
    }

    public function createBom(int $id): void { $this->childForm($id, []); }
    public function editBom(int $id, int $link): void
    {
        $record = ProductRepository::bomLine($id, $link) ?? throw new HttpException(404, 'Record not found.');
        $this->childForm($id, $record);
    }
    public function storeBom(int $id): void { $this->saveChild($id); }
    public function updateBom(int $id, int $link): void { $this->saveChild($id, $link); }
    private function saveChild(int $id, ?int $link = null): void
    {
        $this->find($id, 'products.edit');
        if ($link && !ProductRepository::bomLine($id, $link)) { throw new HttpException(404, 'Record not found.'); }
        [$data, $errors] = ProductRepository::validateBom($_POST, $id, $link);
        if ($errors) {
            if (Request::isAjax()) { $this->json(['message' => t('Please fix the highlighted fields.'), 'errors' => $errors], 422); }
            Flash::withInput($_POST, $errors);
            $this->redirect($link ? route('products.bom.edit', ['id' => $id, 'link' => $link]) : route('products.bom.create', ['id' => $id]));
        }
        $reason = $this->validate(['reason' => 'nullable|string|max:500'])['reason'];
        ProductRepository::saveBom($id, $data, $link, $reason);
        Flash::set('success', t('Record saved.'));
        $this->redirect(route('products.show', ['id' => $id]));
    }
    public function deleteBom(int $id, int $link): void
    {
        $reason = $this->validate(['_reason' => 'required|string|min:' . (int) setting('justification.min_length', 15) . '|max:500'])['_reason'];
        ProductRepository::deleteBom($id, $link, $reason);
        Flash::set('success', t('Record removed.'));
        $this->redirect(route('products.show', ['id' => $id]));
    }
    private function childForm(int $id, array $record): void
    {
        $parent = $this->find($id, 'products.edit');
        $this->view('products::child_form', ['title' => t(empty($record['id']) ? 'Add BOM material' : 'Edit BOM material'),
            'parent' => $parent, 'record' => $record, 'fields' => ProductRepository::bomFields(true)]);
    }
}
