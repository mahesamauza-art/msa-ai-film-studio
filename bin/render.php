<?php
declare(strict_types=1);

// Render film (dipanggil di latar belakang oleh Film Editor, atau oleh cron untuk render yang masih antre).
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\FilmRenderer;

set_time_limit(0);
$id = (int) ($argv[1] ?? 0);
if ($id > 0) {
    FilmRenderer::run($id);
}
