<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Migrator;
use App\Core\View;

/**
 * Instalasi lewat browser (untuk VPS/hosting tanpa terminal).
 * - Hanya aktif selama belum ada akun admin.
 * - Wajib memasukkan KODE SETUP (INSTALL_CODE di .env, ditampilkan sekali oleh skrip VPS),
 *   sehingga orang lain tidak bisa mengklaim akun Owner lebih dulu.
 * - Setelah Owner dibuat, halaman ini tertutup permanen.
 */
final class InstallController
{
    public function show(): void
    {
        $this->guard();
        View::render('install/index', [
            'title' => 'Instalasi',
            'pending' => array_map('basename', Migrator::pending()),
            'codeConfigured' => Env::has('INSTALL_CODE'),
        ], 'auth');
    }

    public function store(): void
    {
        $this->guard();
        if (!Env::has('INSTALL_CODE')) {
            Flash::set('error', 'INSTALL_CODE belum diatur di .env.');
            Http::redirect('/install');
        }
        if (Auth::isLockedOut('_install')) {
            Flash::set('error', 'Terlalu banyak percobaan. Coba lagi dalam ' . Auth::WINDOW_MINUTES . ' menit.');
            Http::redirect('/install');
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['install_code'] ?? '')));
        $expected = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) Env::get('INSTALL_CODE')));
        $username = Http::input('username');
        $name = mb_substr(Http::input('display_name'), 0, 100);
        $pass = (string) ($_POST['password'] ?? '');
        $pass2 = (string) ($_POST['password_confirm'] ?? '');

        if (!hash_equals($expected, $code)) {
            Database::insert('login_attempts', ['ip_address' => Http::ip(), 'username' => '_install', 'success' => 0]);
            Audit::log('install_code_failed');
            $this->fail('Kode setup salah.', $username, $name);
        }
        if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username)) {
            $this->fail('Username 3–50 karakter: huruf, angka, titik, garis bawah.', $username, $name);
        }
        if (strlen($pass) < 10) {
            $this->fail('Password minimal 10 karakter.', $username, $name);
        }
        if ($pass !== $pass2) {
            $this->fail('Konfirmasi password tidak sama.', $username, $name);
        }

        Migrator::run();
        // Cek ulang di dalam transaksi agar dua permintaan bersamaan tidak membuat dua owner
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        if ((int) Database::value('SELECT COUNT(*) FROM users FOR UPDATE') > 0) {
            $pdo->rollBack();
            Http::redirect('/login');
        }
        $id = Database::insert('users', [
            'username' => $username,
            'display_name' => $name !== '' ? $name : $username,
            'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
            'role' => 'owner',
        ]);
        $pdo->commit();
        Audit::log('admin_created', 'user', $id, ['username' => $username, 'via' => 'web_installer']);

        Flash::set('success', 'Akun Owner dibuat. Halaman instalasi sudah ditutup. Silakan masuk.');
        Http::redirect('/login');
    }

    private function fail(string $msg, string $username, string $name): never
    {
        Flash::old(['username' => $username, 'display_name' => $name]);
        Flash::set('error', $msg);
        Http::redirect('/install');
    }

    /** Tutup installer jika admin sudah ada. */
    private function guard(): void
    {
        Migrator::run(); // aman diulang: hanya menjalankan migrasi yang belum ada
        if ((int) Database::value('SELECT COUNT(*) FROM users') > 0) {
            Http::redirect('/login');
        }
    }
}
