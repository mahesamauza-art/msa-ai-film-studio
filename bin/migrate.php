<?php
declare(strict_types=1);

// Jalankan migrasi database yang belum dijalankan (aman diulang, tidak menghapus data).
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

$done = App\Core\Migrator::run();
echo $done ? '[OK] Migrasi dijalankan: ' . implode(', ', $done) . PHP_EOL : '[OK] Database sudah versi terbaru.' . PHP_EOL;
