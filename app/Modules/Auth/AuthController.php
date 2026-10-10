<?php
declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DB;
use App\Core\Flash;

final class AuthController extends Controller
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            $this->redirect(url('/'));
        }
        $this->view('auth::login', ['title' => 'Sign in'], 'layouts/guest');
    }

    public function login(): void
    {
        $login = trim((string) ($_POST['login'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($login === '' || $password === '') {
            Flash::withInput(['login' => $login]);
            Flash::set('danger', 'Enter your username and password.');
            $this->redirect(url('/login'));
        }

        $error = Auth::attempt($login, $password);
        if ($error) {
            Flash::withInput(['login' => $login]);
            Flash::set('danger', $error);
            $this->redirect(url('/login'));
        }

        $intended = $_SESSION['intended'] ?? null;
        unset($_SESSION['intended']);
        $this->redirect(is_string($intended) && str_starts_with($intended, '/') && !str_starts_with($intended, '//') ? $intended : url('/'));
    }

    public function logout(): void
    {
        Auth::logout();
        session_start();
        Flash::set('success', 'You have been logged out.');
        $this->redirect(url('/login'));
    }

    public function showPassword(): void
    {
        $this->view('auth::password', ['title' => 'Change password', 'forced' => (bool) user('must_change_password')]);
    }

    public function changePassword(): void
    {
        $min = (int) setting('security.password_min_length', 10);
        $data = $this->validate([
            'current_password' => 'required',
            'password' => "required|min:$min|confirmed",
        ], null, ['password' => 'New password']);

        $user = DB::one('SELECT id, password_hash FROM users WHERE id = ?', [Auth::id()]);
        if (!password_verify($data['current_password'], $user['password_hash'])) {
            Flash::withInput([], ['current_password' => 'Current password is incorrect.']);
            $this->redirect(url('/account/password'));
        }
        if (password_verify($data['password'], $user['password_hash'])) {
            Flash::withInput([], ['password' => 'Choose a password different from the current one.']);
            $this->redirect(url('/account/password'));
        }

        DB::update('users', [
            'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'password_changed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [Auth::id()]);
        Audit::log('user', Auth::id(), 'password_change');
        Flash::set('success', 'Your password was changed.');
        $this->redirect(url('/'));
    }
}
