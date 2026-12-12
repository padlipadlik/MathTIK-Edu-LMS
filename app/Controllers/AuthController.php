<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\App;
use App\Core\Controller;

class AuthController extends Controller
{
    public function showLogin(): void
    {
        $this->view('auth/login', [
            'title'     => 'Login - MathTIK Edu LMS',
            'csrfToken' => App::session()->csrfToken(),
            'error'     => App::session()->getFlash('error'),
            'success'   => App::session()->getFlash('success'),
        ], null);
    }

    public function login(): void
    {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password   = (string) ($_POST['password'] ?? '');

        if (App::auth()->attempt($identifier, $password)) {
            $this->redirect('/');
        }

        App::session()->flash('error', 'Username/email atau password tidak sesuai.');
        $this->redirect('/login');
    }

    public function logout(): void
    {
        App::auth()->logout();
        $this->redirect('/login');
    }
}
