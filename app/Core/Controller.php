<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected function view(string $view, array $data = [], ?string $layout = 'layouts/app'): void
    {
        echo View::render($view, $data, $layout);
    }

    protected function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    protected function redirect(string $url): never
    {
        redirect($url);
    }

    protected function back(): never
    {
        redirect($_SERVER['HTTP_REFERER'] ?? url('/'));
    }

    /**
     * Validate POST data; on failure, flash input + errors and go back.
     * @return array validated data (only the fields named in $rules)
     */
    protected function validate(array $rules, ?array $data = null, array $labels = []): array
    {
        $data ??= $_POST;
        [$clean, $errors] = Validator::make($data, $rules, $labels);
        if ($errors) {
            if (Request::isAjax()) {
                $this->json(['message' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
            }
            Flash::withInput($data, $errors);
            Flash::set('danger', 'Please fix the highlighted fields.');
            $this->back();
        }
        return $clean;
    }

    protected function authorize(string $permission): void
    {
        if (!can($permission)) {
            throw new HttpException(403, 'You do not have permission to do this.');
        }
    }
}
