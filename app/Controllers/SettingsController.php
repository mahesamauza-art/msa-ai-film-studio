<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Backup;
use App\Core\Catalog;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\View;
use App\Models\Setting;

final class SettingsController
{
    public function index(): void
    {
        View::render('settings/index', [
            'title' => 'Settings',
            'settings' => [
                'default_aspect_ratio' => Setting::get('default_aspect_ratio', '16:9'),
                'default_language' => Setting::get('default_language', 'id'),
                'gemini_model_text' => Setting::get('gemini_model_text'),
                'gemini_model_image' => Setting::get('gemini_model_image'),
            ],
            'backups' => Backup::list(),
            'user' => Auth::user(),
        ]);
    }

    public function saveGeneral(): void
    {
        $ar = Http::input('default_aspect_ratio');
        $lang = Http::input('default_language');
        $mt = Http::input('gemini_model_text');
        $mi = Http::input('gemini_model_image');
        foreach ([$mt, $mi] as $m) {
            if ($m !== '' && !preg_match('/^[A-Za-z0-9.\-_]{1,80}$/', $m)) {
                Flash::set('error', 'Nama model hanya boleh huruf, angka, titik, strip, dan garis bawah.');
                Http::redirect('/settings');
            }
        }
        if (isset(Catalog::ASPECT_RATIOS[$ar])) {
            Setting::set('default_aspect_ratio', $ar);
        }
        if (isset(Catalog::LANGUAGES[$lang])) {
            Setting::set('default_language', $lang);
        }
        Setting::set('gemini_model_text', $mt);
        Setting::set('gemini_model_image', $mi);
        Audit::log('settings_updated', 'settings', null, compact('ar', 'lang', 'mt', 'mi'));
        Flash::set('success', 'Pengaturan disimpan.');
        Http::redirect('/settings');
    }

    public function changePassword(): void
    {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $hash = (string) Database::value('SELECT password_hash FROM users WHERE id = ?', [Auth::id()]);
        if (!password_verify($current, $hash)) {
            Flash::set('error', 'Password saat ini salah.');
        } elseif (strlen($new) < 10) {
            Flash::set('error', 'Password baru minimal 10 karakter.');
        } elseif ($new !== $confirm) {
            Flash::set('error', 'Konfirmasi password tidak sama.');
        } else {
            Database::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [Auth::id()]);
            session_regenerate_id(true);
            Audit::log('password_changed', 'user', Auth::id());
            Flash::set('success', 'Password berhasil diganti.');
        }
        Http::redirect('/settings');
    }

    public function createBackup(): void
    {
        $name = Backup::create();
        Audit::log('backup_created', 'backup', null, ['file' => $name]);
        Flash::set('success', "Backup database dibuat: $name");
        Http::redirect('/settings');
    }

    public function downloadBackup(string $name): void
    {
        $path = Backup::path($name);
        if ($path === null) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Backup tidak ditemukan']);
            return;
        }
        Audit::log('backup_downloaded', 'backup', null, ['file' => $name]);
        Storage::stream($path, 'application/octet-stream', $name);
    }
}
