<?php
declare(strict_types=1);

/**
 * Simpan API key ke .env dengan aman (tanpa mengedit file manual).
 *   php bin/set-key.php gemini
 *   php bin/set-key.php elevenlabs
 * - Key diketik/ditempel tersembunyi (tidak tampil di layar, tidak masuk riwayat terminal)
 * - Key dicek dulu ke penyedia (permintaan daftar model/akun, tanpa biaya generate)
 * - Hanya 4 karakter terakhir yang pernah ditampilkan
 */
if (PHP_SAPI !== 'cli') {
    exit('Jalankan dari terminal.');
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;

$providers = [
    'gemini' => ['GEMINI_API_KEY', 'Gemini', 'https://aistudio.google.com/apikey'],
    'elevenlabs' => ['ELEVENLABS_API_KEY', 'ElevenLabs', 'https://elevenlabs.io/app/settings/api-keys'],
    'aiport' => ['AIPORT_API_KEY', 'AIport', 'https://aiport.id/dashboard (menu API keys)'],
];
$which = strtolower($argv[1] ?? '');
if (!isset($providers[$which])) {
    fwrite(STDERR, "Pemakaian: php bin/set-key.php gemini | elevenlabs | aiport\n");
    exit(1);
}
[$envKey, $label, $link] = $providers[$which];
$envFile = APP_ROOT . '/.env';
if (!is_file($envFile) || !is_writable($envFile)) {
    fwrite(STDERR, "[STOP] File .env tidak bisa ditulis. Jalankan sebagai root (awali dengan sudo).\n");
    exit(1);
}

echo "Tempel $label API key lalu tekan Enter.\n";
echo "(Tulisan memang tidak muncul di layar — itu normal, demi keamanan.)\n";
echo "Key: ";
$tty = function_exists('posix_isatty') && posix_isatty(STDIN);
if ($tty) {
    shell_exec('stty -echo');
}
$key = trim((string) fgets(STDIN));
if ($tty) {
    shell_exec('stty echo');
}
echo "\n";

if ($key === '') {
    fwrite(STDERR, "[STOP] Key kosong. Tidak ada yang diubah.\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_\-.]{20,200}$/', $key)) {
    fwrite(STDERR, "[STOP] Format key tidak dikenali (ada spasi/karakter aneh?). Salin ulang dari $link\n");
    exit(1);
}
$tail = substr($key, -4);

// --- Cek key ke penyedia (tanpa biaya generate) ---
echo "Mengecek key ke $label ...\n";
$ch = curl_init();
if ($which === 'gemini') {
    curl_setopt_array($ch, [
        CURLOPT_URL => 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1',
        CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $key],
    ]);
} elseif ($which === 'aiport') {
    curl_setopt_array($ch, [
        CURLOPT_URL => rtrim(App\Core\Env::get('AIPORT_BASE_URL') ?: 'https://aiport.id/v1', '/') . '/balance',
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Accept: application/json'],
    ]);
} else {
    curl_setopt_array($ch, [
        CURLOPT_URL => 'https://api.elevenlabs.io/v1/user',
        CURLOPT_HTTPHEADER => ['xi-api-key: ' . $key],
    ]);
}
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10]);
$body = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

$status = 'ok';
if ($code === 200) {
    echo "[OK] Key valid (diterima $label).\n";
    if ($which === 'aiport') {
        $j = json_decode((string) $body, true);
        if (isset($j['balance'])) {
            echo '     Saldo AIport: Rp ' . number_format((int) $j['balance'], 0, ',', '.') . "\n";
        }
    }
} elseif (in_array($code, [400, 401, 403], true)) {
    $msg = '';
    $j = json_decode((string) $body, true);
    if (is_array($j)) {
        $msg = $j['error']['message'] ?? ($j['detail']['message'] ?? ($j['detail']['status'] ?? ''));
    }
    fwrite(STDERR, "[STOP] $label menolak key ini (HTTP $code). " . ($msg ? "Pesan: $msg\n" : "\n"));
    fwrite(STDERR, "Key TIDAK disimpan. Buat/salin ulang key di $link\n");
    exit(1);
} else {
    $status = 'unverified';
    echo "[!!] Key belum bisa dicek (" . ($err ?: "HTTP $code") . "). Key tetap disimpan; cek lagi nanti dari menu API Connections.\n";
}

// --- Tulis .env (backup dulu, lalu ganti/menambah satu baris saja) ---
$orig = file_get_contents($envFile);
$stat = stat($envFile);
$backup = APP_ROOT . '/storage/backups/env_' . date('Ymd_His') . '.bak';
file_put_contents($backup, $orig);
chmod($backup, 0600);

$line = $envKey . '=' . $key;
if (preg_match('/^' . preg_quote($envKey, '/') . '=.*$/m', $orig)) {
    $new = preg_replace('/^' . preg_quote($envKey, '/') . '=.*$/m', $line, $orig, 1);
} else {
    $new = rtrim($orig, "\n") . "\n" . $line . "\n";
}
$tmp = $envFile . '.tmp';
file_put_contents($tmp, $new);
chmod($tmp, $stat['mode'] & 0777);
if (function_exists('posix_getuid') && posix_getuid() === 0) {
    chown($tmp, $stat['uid']);
    chgrp($tmp, $stat['gid']);
}
rename($tmp, $envFile);

Audit::log('settings_updated', 'settings', null, ['api_key' => $envKey, 'tail' => $tail, 'check' => $status, 'via' => 'cli']);
echo "[OK] $label API key (berakhiran …$tail) disimpan di .env server.\n";
echo "     Key tidak pernah dikirim ke browser. Muat ulang Dashboard untuk melihat statusnya.\n";
