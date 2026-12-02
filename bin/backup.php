<?php
declare(strict_types=1);

// Backup database dari terminal / cron:  php bin/backup.php
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

$name = App\Core\Backup::create();
App\Core\Audit::log('backup_created', 'backup', null, ['file' => $name, 'via' => 'cli']);
echo "[OK] Backup dibuat: storage/backups/$name\n";
