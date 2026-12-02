<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_MINUTES = 15;

    private static ?array $user = null;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = $_SESSION['user_id'] ?? null;
        if (!$id) {
            return null;
        }
        $u = Database::one('SELECT id, username, display_name, email, role, is_active FROM users WHERE id = ?', [$id]);
        if (!$u || !(int) $u['is_active']) {
            unset($_SESSION['user_id']);
            return null;
        }
        return self::$user = $u;
    }

    public static function id(): ?int
    {
        return isset(self::user()['id']) ? (int) self::user()['id'] : null;
    }

    public static function isLockedOut(string $username): bool
    {
        $n = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts WHERE success = 0 AND attempted_at > (NOW() - INTERVAL ? MINUTE) AND (ip_address = ? OR username = ?)',
            [self::WINDOW_MINUTES, Http::ip(), $username]
        );
        return $n >= self::MAX_ATTEMPTS;
    }

    /** @return string|null pesan error, atau null jika berhasil */
    public static function attempt(string $username, string $password): ?string
    {
        if (self::isLockedOut($username)) {
            Audit::log('login_blocked', 'user', null, ['username' => $username]);
            return 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . self::WINDOW_MINUTES . ' menit.';
        }
        $u = Database::one('SELECT * FROM users WHERE username = ? AND is_active = 1', [$username]);
        $ok = $u && password_verify($password, $u['password_hash']);
        Database::insert('login_attempts', [
            'ip_address' => Http::ip(),
            'username' => substr($username, 0, 50),
            'success' => $ok ? 1 : 0,
        ]);
        if (!$ok) {
            // jalankan verify palsu agar waktu respons serupa
            if (!$u) {
                password_hash($password, PASSWORD_DEFAULT);
            }
            Audit::log('login_failed', 'user', $u ? (int) $u['id'] : null, ['username' => $username]);
            return 'Username atau password salah.';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $u['id'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        Database::update('users', ['last_login_at' => date('Y-m-d H:i:s')], 'id = ?', [$u['id']]);
        self::$user = null;
        Audit::log('login', 'user', (int) $u['id']);
        return null;
    }

    public static function logout(): void
    {
        Audit::log('logout', 'user', self::id());
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        self::$user = null;
    }
}
