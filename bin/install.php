<?php
declare(strict_types=1);

/**
 * Instalasi awal / pembaruan aman.
 *   php bin/install.php
 * - Membuat .env dari .env.example bila belum ada (lalu berhenti agar Anda mengisinya)
 * - Membuat database jika belum ada (jika user DB punya izin)
 * - Menjalankan migrasi yang belum dijalankan (tidak menghapus data)
 * - Membuat akun Owner jika belum ada
 */

if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}

$root = dirname(__DIR__);
if (!is_file("$root/.env")) {
    copy("$root/.env.example", "$root/.env");
    echo "File .env dibuat dari .env.example.\n";
    echo "Buka .env, isi DB_USER / DB_PASS (dan API key bila sudah ada), lalu jalankan perintah ini lagi.\n";
    exit(0);
}

require "$root/app/bootstrap.php";

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;

// 1. Buat database bila belum ada
$dbName = Env::get('DB_NAME', 'msa_film');
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "DB_NAME hanya boleh huruf, angka, garis bawah.\n");
    exit(1);
}
try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=utf8mb4', Env::get('DB_HOST', '127.0.0.1'), Env::get('DB_PORT', '3306')),
        Env::get('DB_USER', 'root'),
        Env::get('DB_PASS', ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "[OK] Database `$dbName` siap.\n";
} catch (PDOException $e) {
    fwrite(STDERR, "[GAGAL] Tidak bisa terhubung ke MySQL/MariaDB: " . $e->getMessage() . "\n");
    fwrite(STDERR, "Pastikan MySQL/MariaDB berjalan dan DB_HOST/DB_USER/DB_PASS di .env benar.\n");
    exit(1);
}

// 2. Migrasi
$done = Migrator::run();
echo $done ? '[OK] Migrasi dijalankan: ' . implode(', ', $done) . "\n" : "[OK] Database sudah versi terbaru.\n";

// 3. Folder storage
foreach (['projects', 'backups', 'logs', 'tmp'] as $d) {
    if (!is_dir("$root/storage/$d")) {
        mkdir("$root/storage/$d", 0775, true);
    }
}
echo "[OK] Folder storage siap.\n";

// 4. Akun Owner
if ((int) Database::value('SELECT COUNT(*) FROM users') === 0) {
    echo "\nBuat akun Owner / Admin utama\n";
    $prompt = function (string $label, bool $hidden = false): string {
        echo $label;
        if ($hidden && DIRECTORY_SEPARATOR === '/' && function_exists('posix_isatty') && posix_isatty(STDIN)) {
            system('stty -echo');
            $v = trim((string) fgets(STDIN));
            system('stty echo');
            echo "\n";
            return $v;
        }
        return trim((string) fgets(STDIN));
    };
    do {
        $username = $prompt('Username (huruf/angka, 3-50): ');
    } while (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username));
    $name = $prompt('Nama tampilan: ') ?: $username;
    do {
        $pass = $prompt('Password (min. 10 karakter): ', true);
        $pass2 = $prompt('Ulangi password: ', true);
        if (strlen($pass) < 10) {
            echo "Password terlalu pendek.\n";
        } elseif ($pass !== $pass2) {
            echo "Password tidak sama.\n";
        }
    } while (strlen($pass) < 10 || $pass !== $pass2);

    $id = Database::insert('users', [
        'username' => $username,
        'display_name' => mb_substr($name, 0, 100),
        'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
        'role' => 'owner',
    ]);
    Audit::log('admin_created', 'user', $id, ['username' => $username]);
    echo "[OK] Akun Owner '$username' dibuat.\n";
} else {
    echo "[OK] Akun admin sudah ada (tidak diubah).\n";
}

echo "\nSelesai. Jalankan start.bat (Windows) atau: php -S 127.0.0.1:8080 -t public public/index.php\n";
