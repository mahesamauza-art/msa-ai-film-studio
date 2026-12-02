<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\View;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            Http::redirect('/');
        }
        try {
            $hasAdmin = (int) Database::value('SELECT COUNT(*) FROM users') > 0;
        } catch (\PDOException $e) {
            $hasAdmin = false; // tabel belum ada: arahkan ke instalasi
        }
        View::render('auth/login', ['title' => 'Masuk', 'hasAdmin' => $hasAdmin], 'auth');
    }

    public function login(): void
    {
        $username = Http::input('username');
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            Flash::set('error', 'Isi username dan password.');
            Http::redirect('/login');
        }
        $error = Auth::attempt($username, $password);
        if ($error !== null) {
            Flash::old(['username' => $username]);
            Flash::set('error', $error);
            Http::redirect('/login');
        }
        Http::redirect('/');
    }

    public function logout(): void
    {
        Auth::logout();
        session_start();
        Flash::set('success', 'Anda telah keluar.');
        Http::redirect('/login');
    }
}
