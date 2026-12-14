<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;
use App\Models\Setting;

/**
 * Klien AIport (https://aiport.id/docs) — endpoint resmi, hanya dipanggil dari server.
 * API key: AIPORT_API_KEY di .env, dikirim lewat header Authorization, tidak pernah dicatat.
 */
final class AIport
{
    /** Model yang didukung aplikasi + endpoint & tarif (IDR, dari aiport.id/pricing per 14 Des 2026 — estimasi). */
    public const IMAGE_MODELS = [
        'nano-banana-3-img2img' => ['Nano Banana 3 (dengan referensi)', 'img2img', ['1k' => 380, '2k' => 380, '4k' => 380]],
        'gpt-image-2-img2img' => ['GPT Image 2 (dengan referensi)', 'img2img', ['1k' => 380, '2k' => 380, '4k' => 380]],
        'gpt-image-2.5-flare-img2img' => ['GPT Image 2.5 Flare (dengan referensi)', 'img2img', ['1k' => 760, '2k' => 1140, '4k' => 1900]],
        'nano-banana-3' => ['Nano Banana 3 (tanpa referensi)', 'generate', ['1k' => 380, '2k' => 380, '4k' => 380]],
        'gpt-image-2' => ['GPT Image 2 (tanpa referensi)', 'generate', ['1k' => 380, '2k' => 380, '4k' => 380]],
    ];

    public const VIDEO_MODELS = [
        'minimax-h3-multimodal' => ['MiniMax H3 (hemat, gambar adegan sebagai referensi)', 'multimodal', ['480p' => 370, '720p' => 463, '1080p' => 925], ['16:9', '9:16']],
        'seedance-2.0-fast-img2video' => ['Seedance 2.0 Fast (gambar adegan = frame pertama, premium)', 'img2video', ['480p' => 1665, '720p' => 3145, '1080p' => 3885], ['16:9', '4:3', '1:1', '3:4', '9:16', '21:9']],
    ];

    public static function configured(): bool
    {
        return Env::has('AIPORT_API_KEY');
    }

    private static function base(): string
    {
        return rtrim(Env::get('AIPORT_BASE_URL') ?: 'https://aiport.id/v1', '/');
    }

    public static function imageModel(): string
    {
        $m = (string) Setting::get('aiport_image_model', 'nano-banana-3-img2img');
        // Nano Banana 2.1 sudah dihapus AIport (HTTP 404) — otomatis pakai penggantinya, Nano Banana 3
        $m = str_replace('nano-banana-2.1', 'nano-banana-3', $m);
        return isset(self::IMAGE_MODELS[$m]) ? $m : 'nano-banana-3-img2img';
    }

    public static function imageResolution(): string
    {
        $r = Setting::get('aiport_image_resolution', '1k');
        return in_array($r, ['1k', '2k', '4k'], true) ? $r : '1k';
    }

    public static function videoModel(): string
    {
        $m = Setting::get('aiport_video_model', 'minimax-h3-multimodal');
        return isset(self::VIDEO_MODELS[$m]) ? $m : 'minimax-h3-multimodal';
    }

    public static function videoResolution(): string
    {
        $r = Setting::get('aiport_video_resolution', '720p');
        return isset(self::VIDEO_MODELS[self::videoModel()][2][$r]) ? $r : '720p';
    }

    public static function imagePrice(?string $model = null, ?string $res = null): int
    {
        $model ??= self::imageModel();
        return self::IMAGE_MODELS[$model][2][$res ?? self::imageResolution()] ?? 0;
    }

    /** Durasi yang ditagih (4–15 dtk; MiniMax 1080p maks 10). */
    public static function videoSeconds(int $sceneSeconds, ?string $model = null, ?string $res = null): int
    {
        $model ??= self::videoModel();
        $res ??= self::videoResolution();
        $max = ($model === 'minimax-h3-multimodal' && $res === '1080p') ? 10 : 15;
        return max(4, min($max, $sceneSeconds));
    }

    public static function videoPrice(int $seconds, ?string $model = null, ?string $res = null): int
    {
        $model ??= self::videoModel();
        return (self::VIDEO_MODELS[$model][2][$res ?? self::videoResolution()] ?? 0) * $seconds;
    }

    // ------------------------------------------------------------------ API

    /** @return array{balance:int,currency:string} */
    public static function balance(): array
    {
        $r = self::call('GET', '/balance');
        return ['balance' => (int) ($r['balance'] ?? 0), 'currency' => (string) ($r['currency'] ?? 'IDR')];
    }

    /** Unggah gambar lokal → URL publik AIport (di-cache per isi file). */
    public static function uploadImage(string $path, string $mime): string
    {
        $hash = sha1_file($path);
        // URL unggahan AIport bisa kedaluwarsa → cache hanya dipakai 2 jam
        $cached = Database::value('SELECT url FROM aiport_uploads WHERE file_hash = ? AND created_at > (NOW() - INTERVAL 2 HOUR)', [$hash]);
        if ($cached) {
            return (string) $cached;
        }
        $send = self::shrink($path, $mime);
        try {
            $r = self::call('POST', '/image/upload', null, ['file' => new \CURLFile($send[0], $send[1], basename($send[0]))]);
        } finally {
            if ($send[0] !== $path) {
                @unlink($send[0]);
            }
        }
        $url = (string) ($r['url'] ?? '');
        if (!str_starts_with($url, 'https://')) {
            throw new AIportException('Unggah referensi ke AIport gagal (URL tidak valid).');
        }
        Database::query('REPLACE INTO aiport_uploads (file_hash, url, created_at) VALUES (?, ?, NOW())', [$hash, $url]);
        return $url;
    }

    /** Foto HP besar diperkecil (maks 1600 px, JPEG) agar unggah cepat. File asli tidak diubah. */
    private static function shrink(string $path, string $mime): array
    {
        if (filesize($path) < 1500000 || !function_exists('imagecreatefromstring')) {
            return [$path, $mime];
        }
        $im = @imagecreatefromstring((string) file_get_contents($path));
        if (!$im) {
            return [$path, $mime];
        }
        [$w, $h] = [imagesx($im), imagesy($im)];
        $scale = min(1, 1600 / max($w, $h));
        $out = imagecreatetruecolor(max(1, (int) ($w * $scale)), max(1, (int) ($h * $scale)));
        imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        $tmp = \App\Core\Storage::root() . '/tmp/up_' . bin2hex(random_bytes(6)) . '.jpg';
        imagejpeg($out, $tmp, 88);
        imagedestroy($im);
        imagedestroy($out);
        return [$tmp, 'image/jpeg'];
    }

    /** @return array{0:string,1:string} [job_id, model yang dipakai] */
    public static function submitImage(string $prompt, array $refUrls, string $ratio): array
    {
        $model = self::imageModel();
        $kind = self::IMAGE_MODELS[$model][1];
        // Adegan tanpa foto referensi: pakai versi "tanpa referensi" dari model yang sama (harga sama)
        $plain = str_replace('-img2img', '', $model);
        if ($kind === 'img2img' && !$refUrls && isset(self::IMAGE_MODELS[$plain]) && self::IMAGE_MODELS[$plain][2] === self::IMAGE_MODELS[$model][2]) {
            $model = $plain;
            $kind = 'generate';
        }
        $body = ['prompt' => $prompt, 'model' => $model, 'aspect_ratio' => $ratio, 'resolution' => self::imageResolution()];
        if ($kind === 'img2img') {
            if (!$refUrls) {
                throw new AIportException('Model ' . $model . ' butuh foto referensi. Pasang foto utama di karakter/lokasi/properti adegan ini, atau pilih model lain di API Connections.');
            }
            $body['images'] = array_values(array_slice($refUrls, 0, 6));
            $r = self::call('POST', '/image/img2img', $body);
        } else {
            $body['model'] = $model;
            $r = self::call('POST', '/image/generate', $body);
        }
        return [self::jobId($r), $model];
    }

    /** @return string job_id */
    public static function submitVideo(string $prompt, string $sceneImageUrl, array $extraRefUrls, int $seconds, string $ratio): string
    {
        $model = self::videoModel();
        [, $kind, , $ratios] = self::VIDEO_MODELS[$model];
        if (!in_array($ratio, $ratios, true)) {
            throw new AIportException("Model $model tidak mendukung rasio $ratio. Pilih model video lain di API Connections.");
        }
        $body = ['prompt' => $prompt, 'model' => $model, 'resolution' => self::videoResolution(), 'duration' => $seconds];
        if ($kind === 'multimodal') {
            $body['ratio'] = $ratio;
            $body['image_urls'] = array_values(array_slice(array_merge([$sceneImageUrl], $extraRefUrls), 0, 9));
            $r = self::call('POST', '/video/multimodal', $body);
        } else {
            $body['first_frame_url'] = $sceneImageUrl;
            $r = self::call('POST', '/video/img2video', $body);
        }
        return self::jobId($r);
    }

    /** @return array{status:string, result_url:?string, credits_used:?int, refunded:bool, error:?string} */
    public static function job(string $jobId): array
    {
        $r = self::call('GET', '/jobs/' . rawurlencode($jobId));
        return [
            'status' => (string) ($r['status'] ?? 'pending'),
            'result_url' => $r['result_url'] ?? (($r['result_urls'][0] ?? null)),
            'credits_used' => isset($r['credits_used']) ? (int) $r['credits_used'] : null,
            'refunded' => !empty($r['refunded']),
            'error' => isset($r['error_message']) ? mb_substr((string) $r['error_message'], 0, 400) : null,
        ];
    }

    /** Unduh hasil (https saja) ke $dest; validasi jenis file. @return string mime */
    public static function download(string $url, string $dest, array $allowedMimes, int $maxMb = 400): string
    {
        $localTest = str_starts_with(self::base(), 'http://127.0.0.1:') && str_starts_with($url, 'http://127.0.0.1:');
        if (!str_starts_with($url, 'https://') && !$localTest) {
            throw new AIportException('URL hasil tidak aman.');
        }
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $dest . '.part';
        $fh = fopen($tmp, 'wb');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => $localTest ? CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 240,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => fn($c, $dlTotal, $dl) => $dl > $maxMb * 1024 * 1024 ? 1 : 0,
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fh);
        if (!$ok || $code !== 200) {
            @unlink($tmp);
            throw new AIportException("Gagal mengunduh hasil dari AIport (HTTP $code).");
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        if (!in_array($mime, $allowedMimes, true)) {
            @unlink($tmp);
            throw new AIportException('Hasil AIport bukan file yang diharapkan (' . $mime . ').');
        }
        rename($tmp, $dest);
        return $mime;
    }

    // ------------------------------------------------------------------

    private static function jobId(array $r): string
    {
        $id = (string) ($r['job_id'] ?? '');
        if ($id === '' || !preg_match('/^[A-Za-z0-9_\-]{3,120}$/', $id)) {
            throw new AIportException('AIport tidak mengembalikan job_id.');
        }
        return $id;
    }

    /** @return array */
    private static function call(string $method, string $path, ?array $json = null, ?array $multipart = null, int $attempt = 0): array
    {
        if (!self::configured()) {
            throw new AIportException('AIport API key belum diisi. Jalankan: php bin/set-key.php aiport');
        }
        $headers = ['Authorization: Bearer ' . Env::get('AIPORT_API_KEY'), 'Accept: application/json'];
        $ch = curl_init(self::base() . $path);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 75];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $opt[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($multipart !== null) {
            $opt[CURLOPT_POSTFIELDS] = $multipart;
        }
        $opt[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($ch, $opt);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            Logger::error('AIport koneksi: ' . $err);
            throw new AIportException('Tidak bisa terhubung ke AIport. Coba lagi.');
        }
        $data = json_decode((string) $resp, true);
        if ($code >= 200 && $code < 300 && is_array($data)) {
            return $data;
        }
        if ($code === 429 && $attempt < 3) {
            sleep(5 * ($attempt + 1));
            return self::call($method, $path, $json, $multipart, $attempt + 1);
        }
        $err = is_array($data) ? ($data['error']['message'] ?? $data['message'] ?? $data['error'] ?? $data['detail'] ?? '') : '';
        $msg = is_string($err) ? $err : json_encode($err, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        Logger::error("AIport HTTP $code $path: " . mb_substr($msg, 0, 300));
        throw new AIportException(match (true) {
            $code === 401, $code === 403 => 'API key AIport ditolak. Simpan ulang: php bin/set-key.php aiport',
            $code === 402 => 'Saldo AIport tidak cukup. Isi saldo (Top up) di aiport.id.',
            $code === 429 => 'Terlalu banyak permintaan ke AIport. Tunggu sebentar lalu coba lagi.',
            $code >= 500 => 'Server AIport sedang bermasalah. Coba lagi nanti.',
            default => 'AIport menolak permintaan (HTTP ' . $code . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 200) : '.'),
        });
    }
}
