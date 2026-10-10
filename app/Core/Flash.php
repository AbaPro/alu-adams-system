<?php
declare(strict_types=1);

namespace App\Core;

/** One-request session messages, old input and validation errors. */
final class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['_flash']['messages'][] = ['type' => $type, 'message' => $message];
    }

    public static function messages(): array
    {
        $messages = $_SESSION['_flash']['messages'] ?? [];
        unset($_SESSION['_flash']['messages']);
        return $messages;
    }

    public static function withInput(array $input, array $errors = []): void
    {
        unset($input['_token'], $input['password'], $input['password_confirmation'], $input['current_password']);
        $_SESSION['_flash']['old'] = $input;
        $_SESSION['_flash']['errors'] = $errors;
    }

    /** Called once per request: moves old input/errors out of the session so they live for one page only. */
    public static function pull(): void
    {
        $GLOBALS['_old'] = $_SESSION['_flash']['old'] ?? [];
        $GLOBALS['_errors'] = $_SESSION['_flash']['errors'] ?? [];
        unset($_SESSION['_flash']['old'], $_SESSION['_flash']['errors']);
    }
}
