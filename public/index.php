<?php
declare(strict_types=1);

// Saat memakai server bawaan PHP (php -S), biarkan file statis dilayani langsung.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file) && !str_ends_with($file, '.php')) {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Http;

if (!is_file(APP_ROOT . '/.env')) {
    http_response_code(500);
    exit('File .env belum ada. Jalankan install.bat (Windows) atau salin .env.example menjadi .env lalu jalankan: php bin/install.php');
}

Http::securityHeaders();

$router = require APP_ROOT . '/app/routes.php';
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', Http::path());
