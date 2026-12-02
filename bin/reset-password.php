<?php
declare(strict_types=1);

// Lupa password Owner:  php bin/reset-password.php <username>
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;

$username = $argv[1] ?? '';
$u = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
if (!$u) {
    fwrite(STDERR, "Pemakaian: php bin/reset-password.php <username>  (username tidak ditemukan)\n");
    exit(1);
}
echo 'Password baru (min. 10 karakter): ';
$p = trim((string) fgets(STDIN));
if (strlen($p) < 10) {
    fwrite(STDERR, "Terlalu pendek.\n");
    exit(1);
}
Database::update('users', ['password_hash' => password_hash($p, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
Database::query('DELETE FROM login_attempts WHERE username = ?', [$username]);
App\Core\Audit::log('password_changed', 'user', (int) $u['id'], ['via' => 'cli']);
echo "[OK] Password diganti.\n";
