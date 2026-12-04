<?php
declare(strict_types=1);

// Diagnosa cepat untuk dikirim ke pengembang. Tidak menampilkan API key.
// Pemakaian: php bin/diagnose.php
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Env;
use App\Models\Setting;
use App\Services\AIport;
use App\Services\Gemini;

echo "== MSA AI FILM STUDIO v" . APP_VERSION . " ==\n";
echo 'Waktu server : ' . date('Y-m-d H:i:s') . "\n";
echo 'Cron terakhir: ' . (Setting::get('aiport_poll_last') ?: 'belum pernah') . "\n";
echo 'AIport key   : ' . (AIport::configured() ? 'ada (…' . substr((string) Env::get('AIPORT_API_KEY'), -4) . ')' : 'TIDAK ADA') . "\n";
echo 'Model gambar : ' . AIport::imageModel() . ' ' . AIport::imageResolution() . "\n";
echo 'Gemini gambar: ' . (Gemini::imageModel() ?: '-') . "\n";
if (AIport::configured()) {
    try {
        echo 'Saldo AIport : Rp ' . number_format(AIport::balance()['balance'], 0, ',', '.') . "\n";
    } catch (Throwable $e) {
        echo 'Saldo AIport : GAGAL — ' . $e->getMessage() . "\n";
    }
}
echo "\n== 12 job AI terakhir ==\n";
foreach (Database::all('SELECT id, kind, provider, model, status, remote_job_id, credits_used, error, created_at FROM ai_jobs ORDER BY id DESC LIMIT 12') as $j) {
    printf("#%d %s %s %s | %s | kirim:%s | biaya:%s | %s\n   %s\n", $j['id'], $j['created_at'], $j['provider'], $j['kind'], $j['status'],
        $j['remote_job_id'] ? 'ya' : 'BELUM', $j['credits_used'] ?? '-', $j['model'], $j['error'] ? 'galat: ' . mb_substr($j['error'], 0, 220) : '');
}
echo "\n== 15 baris log terakhir ==\n";
$log = APP_ROOT . '/storage/logs/app.log';
if (is_file($log)) {
    $lines = array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -15);
    foreach ($lines as $l) {
        echo preg_replace('/(sk[-_][A-Za-z0-9]{4})[A-Za-z0-9_\-]{8,}/', '$1…', $l) . "\n";
    }
} else {
    echo "(log kosong)\n";
}
