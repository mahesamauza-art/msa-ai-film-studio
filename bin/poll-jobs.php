<?php
declare(strict_types=1);

// Dijalankan cron tiap menit: cek job AIport yang belum selesai, unduh & pasang hasilnya.
// Aman berjalan bersamaan dengan polling dari browser (kunci per job).
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Models\Setting;
use App\Services\AIport;
use App\Services\AiProduction;

Setting::set('aiport_poll_last', date('Y-m-d H:i:s'));
$jobs = Database::all("SELECT * FROM ai_jobs WHERE (provider = 'gemini' OR " . (AIport::configured() ? "provider = 'aiport'" : '0') . ") AND status IN ('pending','processing','done') AND created_at >= (NOW() - INTERVAL 2 DAY) ORDER BY id LIMIT 20");
foreach ($jobs as $job) {
    $after = AiProduction::refresh($job);
    if (in_array('-v', $argv, true)) {
        echo "#{$job['id']} {$job['kind']} {$job['status']} -> {$after['status']}" . ($after['error'] ? " ({$after['error']})" : '') . PHP_EOL;
    }
}

// Render film yang masih antre (bila tidak bisa dimulai langsung dari halaman)
foreach (Database::all("SELECT id FROM renders WHERE status = 'queued' AND created_at <= (NOW() - INTERVAL 1 MINUTE) ORDER BY id LIMIT 1") as $r) {
    App\Services\FilmRenderer::run((int) $r['id']);
}
