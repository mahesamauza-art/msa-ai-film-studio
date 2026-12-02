<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\Logger;

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '0.4.9-aiport');

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('MSA AI FILM STUDIO membutuhkan PHP 8.1 atau lebih baru. Versi Anda: ' . PHP_VERSION);
}

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require APP_ROOT . '/app/helpers.php';

Env::load(APP_ROOT . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'Asia/Jakarta'));

$debug = Env::bool('APP_DEBUG');
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);

set_exception_handler(function (Throwable $e) use ($debug): void {
    Logger::error(get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'ERROR: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    $msg = $debug ? e($e->getMessage()) . '<br><small>' . e($e->getFile()) . ':' . $e->getLine() . '</small>' : 'Terjadi kesalahan pada server. Detail dicatat di storage/logs/app.log.';
    if ($e instanceof PDOException && !$debug) {
        $msg = 'Tidak dapat terhubung ke database. Periksa pengaturan DB di file .env.';
    }
    echo '<!doctype html><meta charset="utf-8"><title>Error</title><body style="background:#0b1120;color:#e2e8f0;font-family:system-ui;padding:40px"><h1 style="color:#60a5fa">MSA AI FILM STUDIO</h1><p>' . $msg . '</p></body>';
});

if (PHP_SAPI !== 'cli') {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name(Env::get('SESSION_NAME', 'msa_film_session'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}
