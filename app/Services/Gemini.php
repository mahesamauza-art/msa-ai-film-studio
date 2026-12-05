<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;
use App\Models\Setting;

/**
 * Klien Gemini API (REST resmi generativelanguage.googleapis.com), hanya di server.
 * API key dibaca dari .env dan dikirim lewat header — tidak pernah ke browser atau log.
 * Setiap permintaan dicatat di tabel ai_requests (tanpa isi prompt/kunci).
 */
final class Gemini
{
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    public static function configured(): bool
    {
        return Env::has('GEMINI_API_KEY');
    }

    public static function textModel(): string
    {
        return Setting::get('gemini_model_text') ?: (Env::get('GEMINI_MODEL_TEXT') ?: self::DEFAULT_MODEL);
    }

    public static function imageModel(): string
    {
        return Setting::get('gemini_model_image') ?: (Env::get('GEMINI_MODEL_IMAGE') ?: '');
    }

    /**
     * Buat gambar dengan model gambar Gemini (opsional). Foto referensi aset dikirim
     * bersama prompt agar tokoh/lokasi/properti mengikuti desain yang terkunci.
     * @param array<int, array{0:string,1:string}> $refs [mime, path]
     * @return array{mime:string, bytes:string, model:string, request_id:int}
     * @throws GeminiException
     */
    public static function generateImage(string $prompt, array $refs, string $aspectRatio, ?int $projectId): array
    {
        if (!self::configured()) {
            throw new GeminiException('Gemini API key belum diisi.');
        }
        $model = self::imageModel();
        if ($model === '') {
            throw new GeminiException('Model gambar belum dipilih. Atur "Model gambar" di menu API Connections.');
        }
        $parts = [];
        foreach (array_slice($refs, 0, 6) as [$mime, $path]) {
            $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode((string) file_get_contents($path))]];
        }
        $parts[] = ['text' => ($refs ? 'Gambar-gambar terlampir adalah referensi desain tetap (karakter/lokasi/properti). Ikuti desainnya persis.' . "\n\n" : '') . $prompt];
        $body = [
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => [
                'responseModalities' => ['TEXT', 'IMAGE'],
                'imageConfig' => ['aspectRatio' => $aspectRatio],
            ],
        ];
        $started = microtime(true);
        $attempt = 0;
        do {
            $attempt++;
            [$code, $resp, $err] = self::post('/models/' . rawurlencode($model) . ':generateContent', $body);
            $retry = $attempt < 2 && ($err !== '' || in_array($code, [429, 500, 502, 503, 504], true));
            if ($retry) {
                sleep(3);
            }
        } while ($retry);
        $ms = (int) ((microtime(true) - $started) * 1000);
        if ($err !== '' || $code !== 200) {
            $msg = self::errorMessage($code, $resp, $err, $model);
            self::log($projectId, $model, 'scene_image', 'error', $code ?: null, null, null, $ms, $msg);
            throw new GeminiException($msg);
        }
        $data = json_decode($resp, true) ?: [];
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if ($inline && !empty($inline['data'])) {
                $mime = (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png');
                $id = self::log($projectId, $model, 'scene_image', 'success', 200,
                    (int) ($data['usageMetadata']['promptTokenCount'] ?? 0), (int) ($data['usageMetadata']['candidatesTokenCount'] ?? 0), $ms, null);
                return ['mime' => $mime, 'bytes' => (string) base64_decode($inline['data']), 'model' => $model, 'request_id' => $id];
            }
        }
        $reason = $data['candidates'][0]['finishReason'] ?? ($data['promptFeedback']['blockReason'] ?? '');
        $msg = 'Model "' . $model . '" tidak mengembalikan gambar' . ($reason ? " ($reason)" : '') . '. Pastikan model yang dipilih adalah model gambar, atau ubah prompt.';
        self::log($projectId, $model, 'scene_image', 'error', 200, null, null, $ms, $msg);
        throw new GeminiException($msg);
    }

    /** Model video Veo (resmi, Gemini API). Harga USD/detik dari ai.google.dev/pricing — untuk perkiraan. */
    public const VIDEO_MODELS = [
        'veo-3.1-lite-generate-preview' => ['Veo 3.1 Lite (paling hemat)', ['720p' => 0.05, '1080p' => 0.08]],
        'veo-3.1-fast-generate-preview' => ['Veo 3.1 Fast', ['720p' => 0.10, '1080p' => 0.12]],
        'veo-3.1-generate-preview' => ['Veo 3.1 (kualitas tertinggi)', ['720p' => 0.40, '1080p' => 0.40]],
    ];

    public static function videoModel(): string
    {
        $m = Setting::get('gemini_video_model', 'veo-3.1-lite-generate-preview');
        return isset(self::VIDEO_MODELS[$m]) ? $m : 'veo-3.1-lite-generate-preview';
    }

    public static function videoResolution(): string
    {
        $r = Setting::get('gemini_video_resolution', '720p');
        return isset(self::VIDEO_MODELS[self::videoModel()][1][$r]) ? $r : '720p';
    }

    public static function usdRate(): int
    {
        return max(1000, (int) Setting::get('usd_idr_rate', '16700'));
    }

    /** Veo: durasi 4/6/8 dtk (1080p wajib 8). */
    public static function videoSeconds(int $sceneSec): int
    {
        if (self::videoResolution() === '1080p') {
            return 8;
        }
        foreach ([4, 6, 8] as $s) {
            if ($sceneSec <= $s) {
                return $s;
            }
        }
        return 8;
    }

    /** Perkiraan rupiah untuk $sec detik. */
    public static function videoPriceIdr(int $sec): int
    {
        $usd = self::VIDEO_MODELS[self::videoModel()][1][self::videoResolution()] * $sec;
        return (int) ceil($usd * self::usdRate());
    }

    /**
     * Mulai pembuatan video Veo dari gambar adegan (frame awal). @return string nama operasi
     * @throws GeminiException
     */
    public static function submitVideo(string $prompt, string $imagePath, string $mime, int $seconds, string $ratio, ?int $projectId): string
    {
        if (!self::configured()) {
            throw new GeminiException('Gemini API key belum diisi.');
        }
        $model = self::videoModel();
        if (!in_array($ratio, ['16:9', '9:16'], true)) {
            throw new GeminiException('Veo hanya mendukung rasio 16:9 atau 9:16 (proyek: ' . $ratio . ').');
        }
        // Batas teks Veo ±1.024 token — potong prompt agar tidak ditolak
        $prompt = mb_substr($prompt, 0, 3000);
        $body = [
            'instances' => [[
                'prompt' => $prompt,
                'image' => ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode((string) file_get_contents($imagePath))]],
            ]],
            'parameters' => [
                'aspectRatio' => $ratio,
                'durationSeconds' => (string) $seconds,
                'resolution' => self::videoResolution(),
                'personGeneration' => 'allow_adult',
            ],
        ];
        $started = microtime(true);
        [$code, $resp, $err] = self::post('/models/' . rawurlencode($model) . ':predictLongRunning', $body);
        $ms = (int) ((microtime(true) - $started) * 1000);
        if ($err !== '' || $code !== 200) {
            $msg = self::errorMessage($code, $resp, $err, $model);
            self::log($projectId, $model, 'scene_video', 'error', $code ?: null, null, null, $ms, $msg);
            throw new GeminiException($msg);
        }
        $name = (string) (json_decode($resp, true)['name'] ?? '');
        if (!preg_match('#^[A-Za-z0-9._/\-]{5,250}$#', $name)) {
            self::log($projectId, $model, 'scene_video', 'error', 200, null, null, $ms, 'Tanpa nama operasi');
            throw new GeminiException('Gemini tidak mengembalikan nama operasi video.');
        }
        self::log($projectId, $model, 'scene_video', 'success', 200, null, null, $ms, null);
        return $name;
    }

    /** @return array{done:bool, uri:?string, error:?string} */
    public static function videoOperation(string $name): array
    {
        if (!preg_match('#^[A-Za-z0-9._/\-]{5,250}$#', $name)) {
            return ['done' => true, 'uri' => null, 'error' => 'Nama operasi tidak valid.'];
        }
        [$code, $resp, $err] = self::get('/' . $name);
        if ($err !== '' || $code !== 200) {
            throw new GeminiException(self::errorMessage($code, $resp, $err, self::videoModel()));
        }
        $d = json_decode($resp, true) ?: [];
        if (empty($d['done'])) {
            return ['done' => false, 'uri' => null, 'error' => null];
        }
        if (!empty($d['error'])) {
            return ['done' => true, 'uri' => null, 'error' => mb_substr((string) ($d['error']['message'] ?? 'Gagal'), 0, 300)];
        }
        $r = $d['response']['generateVideoResponse'] ?? [];
        $uri = $r['generatedSamples'][0]['video']['uri'] ?? null;
        if (!$uri) {
            $why = $r['raiFilteredReasons'][0] ?? 'video tidak dihasilkan (mungkin terfilter kebijakan konten)';
            return ['done' => true, 'uri' => null, 'error' => mb_substr((string) $why, 0, 300)];
        }
        return ['done' => true, 'uri' => (string) $uri, 'error' => null];
    }

    /** Unduh video hasil Veo (URI resmi Google, pakai header API key). */
    public static function downloadVideo(string $uri, string $dest): void
    {
        $host = parse_url($uri, PHP_URL_HOST) ?: '';
        $local = str_starts_with(self::base(), 'http://127.0.0.1:') && str_starts_with($uri, 'http://127.0.0.1:');
        if (!$local && (parse_url($uri, PHP_URL_SCHEME) !== 'https' || !preg_match('/(^|\.)googleapis\.com$/', $host))) {
            throw new GeminiException('URL video Gemini tidak dikenal.');
        }
        $dir = dirname($dest);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $dest . '.part';
        $fh = fopen($tmp, 'wb');
        $ch = curl_init($uri);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fh, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . Env::get('GEMINI_API_KEY')],
            CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 240,
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fh);
        $mime = $ok && $code === 200 ? ((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '') : '';
        if (!in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm'], true)) {
            @unlink($tmp);
            throw new GeminiException("Gagal mengunduh video Gemini (HTTP $code" . ($mime ? ", $mime" : '') . ').');
        }
        rename($tmp, $dest);
    }

    public static function fallbackModel(): string
    {
        return Setting::get('gemini_model_fallback');
    }

    private static function base(): string
    {
        // GEMINI_BASE_URL hanya untuk pengujian lokal; default = endpoint resmi Google
        return rtrim(Env::get('GEMINI_BASE_URL') ?: 'https://generativelanguage.googleapis.com/v1beta', '/');
    }

    /**
     * Hasilkan teks.
     * @param array{json?:bool, temperature?:float, max_tokens?:int, project_id?:int|null, purpose?:string, schema?:array} $opt
     * @return array{text:string, model:string, truncated:bool, request_id:int, usage:array}
     * @throws GeminiException
     */
    public static function generate(string $system, string $prompt, array $opt = []): array
    {
        if (!self::configured()) {
            throw new GeminiException('Gemini API key belum diisi. Jalankan: php bin/set-key.php gemini');
        }
        $model = self::textModel();
        $gen = [
            'temperature' => $opt['temperature'] ?? 0.8,
            'maxOutputTokens' => $opt['max_tokens'] ?? 8192,
        ];
        if (isset($opt['thinking_budget']) && str_starts_with($model, 'gemini-2.5')) {
            $gen['thinkingConfig'] = ['thinkingBudget' => (int) $opt['thinking_budget']];
        }
        if (!empty($opt['json'])) {
            $gen['responseMimeType'] = 'application/json';
            if (!empty($opt['schema'])) {
                $gen['responseSchema'] = $opt['schema'];
            }
        }
        $parts = [];
        foreach ($opt['images'] ?? [] as [$mime, $path]) {
            $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode((string) file_get_contents($path))]];
        }
        $parts[] = ['text' => $prompt];
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => $gen,
        ];

        $attempt = 0;
        $started = microtime(true);
        do {
            $attempt++;
            [$code, $resp, $curlErr] = self::post("/models/" . rawurlencode($model) . ":generateContent", $body);
            $retry = $attempt < 2 && ($curlErr !== '' || in_array($code, [429, 500, 502, 503, 504], true));
            if ($retry) {
                sleep($code === 429 ? 4 : 2);
            }
        } while ($retry);
        // Model utama penuh/limit → coba model cadangan sekali (jika diatur Owner)
        $fallback = self::fallbackModel();
        if (in_array($code, [429, 503], true) && $fallback !== '' && $fallback !== $model) {
            self::log($opt['project_id'] ?? null, $model, $opt['purpose'] ?? 'generate', 'error', $code, null, null,
                (int) ((microtime(true) - $started) * 1000), self::errorMessage($code, $resp, $curlErr, $model) . ' → beralih ke model cadangan');
            $model = $fallback;
            [$code, $resp, $curlErr] = self::post("/models/" . rawurlencode($model) . ":generateContent", $body);
        }
        $ms = (int) ((microtime(true) - $started) * 1000);

        $purpose = $opt['purpose'] ?? 'generate';
        $projectId = $opt['project_id'] ?? null;

        if ($curlErr !== '' || $code !== 200) {
            $msg = self::errorMessage($code, $resp, $curlErr, $model);
            self::log($projectId, $model, $purpose, 'error', $code ?: null, null, null, $ms, $msg);
            throw new GeminiException($msg);
        }

        $data = json_decode($resp, true);
        if (!empty($data['promptFeedback']['blockReason'])) {
            $msg = 'Permintaan diblokir filter keamanan Gemini (' . $data['promptFeedback']['blockReason'] . '). Ubah ide/arahan lalu coba lagi.';
            self::log($projectId, $model, $purpose, 'error', 200, null, null, $ms, $msg);
            throw new GeminiException($msg);
        }
        $cand = $data['candidates'][0] ?? null;
        $finish = $cand['finishReason'] ?? '';
        $text = '';
        foreach ($cand['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }
        $usage = [
            'input' => (int) ($data['usageMetadata']['promptTokenCount'] ?? 0),
            'output' => (int) ($data['usageMetadata']['candidatesTokenCount'] ?? 0),
            'thoughts' => (int) ($data['usageMetadata']['thoughtsTokenCount'] ?? 0),
        ];
        if (in_array($finish, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION'], true) || trim($text) === '') {
            $msg = $finish && $finish !== 'STOP'
                ? "Gemini menghentikan jawaban ($finish). Ubah ide/arahan lalu coba lagi."
                : 'Gemini tidak mengembalikan teks. Coba lagi.';
            self::log($projectId, $model, $purpose, 'error', 200, $usage['input'], $usage['output'], $ms, $msg);
            throw new GeminiException($msg);
        }
        $id = self::log($projectId, $model, $purpose, 'success', 200, $usage['input'], $usage['output'], $ms, null);

        return [
            'text' => trim($text),
            'model' => $model,
            'truncated' => $finish === 'MAX_TOKENS',
            'request_id' => $id,
            'usage' => $usage,
        ];
    }

    /** Hasilkan JSON terstruktur dan kembalikan sebagai array. */
    public static function generateJson(string $system, string $prompt, array $opt = []): array
    {
        $opt['json'] = true;
        $r = self::generate($system, $prompt, $opt);
        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $r['text']);
        $data = json_decode((string) $clean, true);
        if (!is_array($data)) {
            throw new GeminiException('Jawaban Gemini bukan JSON yang valid. Coba lagi.');
        }
        $r['data'] = $data;
        return $r;
    }

    /**
     * Daftar model yang bisa generateContent (tanpa biaya). Hasil disimpan di settings.
     * @return string[]
     */
    public static function listModels(): array
    {
        if (!self::configured()) {
            throw new GeminiException('Gemini API key belum diisi.');
        }
        $models = [];
        $page = '';
        $guard = 0;
        do {
            [$code, $resp, $err] = self::get('/models?pageSize=100' . ($page ? '&pageToken=' . rawurlencode($page) : ''));
            if ($err !== '' || $code !== 200) {
                $msg = self::errorMessage($code, $resp, $err, '');
                self::log(null, '-', 'list_models', 'error', $code ?: null, null, null, null, $msg);
                throw new GeminiException($msg);
            }
            $data = json_decode($resp, true) ?: [];
            foreach ($data['models'] ?? [] as $m) {
                if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
                    $models[] = preg_replace('#^models/#', '', (string) $m['name']);
                }
            }
            $page = (string) ($data['nextPageToken'] ?? '');
        } while ($page !== '' && ++$guard < 5);
        sort($models);
        Setting::set('gemini_models_cache', json_encode(['at' => date('c'), 'models' => $models]));
        self::log(null, '-', 'list_models', 'success', 200, null, null, null, null);
        return $models;
    }

    public static function cachedModels(): array
    {
        $c = json_decode(Setting::get('gemini_models_cache'), true);
        return is_array($c['models'] ?? null) ? $c['models'] : [];
    }

    // ------------------------------------------------------------------

    private static function post(string $path, array $body): array
    {
        return self::request('POST', $path, json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    private static function get(string $path): array
    {
        return self::request('GET', $path, null);
    }

    /** @return array{0:int,1:string,2:string} */
    private static function request(string $method, string $path, ?string $payload): array
    {
        $ch = curl_init(self::base() . $path);
        $headers = ['x-goog-api-key: ' . Env::get('GEMINI_API_KEY'), 'Content-Type: application/json'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 170,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return [$code, is_string($resp) ? $resp : '', $err];
    }

    private static function errorMessage(int $code, string $resp, string $curlErr, string $model): string
    {
        if ($curlErr !== '') {
            Logger::error('Gemini koneksi: ' . $curlErr);
            return str_contains(strtolower($curlErr), 'timed out')
                ? 'Gemini terlalu lama menjawab (timeout). Coba lagi, atau perpendek target durasi.'
                : 'Tidak bisa terhubung ke Gemini. Periksa koneksi internet server.';
        }
        $j = json_decode($resp, true);
        $apiMsg = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
        Logger::error("Gemini HTTP $code: " . substr($apiMsg, 0, 300));
        return match (true) {
            $code === 400 && stripos($apiMsg, 'API key') !== false => 'API key Gemini tidak valid. Simpan ulang dengan: php bin/set-key.php gemini',
            $code === 400 && stripos($apiMsg, 'location') !== false => 'Gemini API tidak tersedia untuk lokasi server ini.',
            $code === 400 => 'Permintaan ditolak Gemini: ' . mb_substr($apiMsg, 0, 200),
            $code === 401, $code === 403 => 'Akses ditolak Gemini (403). Pastikan API key aktif dan Generative Language API diizinkan.',
            $code === 404 => "Model \"$model\" tidak tersedia untuk akun Anda." . (($sug = self::suggestedModel($apiMsg, $model)) ? " Google menyarankan model \"$sug\"." : '') . ' Ganti di menu API Connections.',
            $code === 429 => "Kuota/limit Gemini tercapai untuk model \"$model\" (429). Tunggu beberapa menit, cek kuota di Google AI Studio, atau atur model cadangan di API Connections.",
            $code === 503 => "Model \"$model\" sedang sangat ramai di server Google (503). Coba lagi sebentar lagi, atau atur model cadangan di API Connections.",
            $code >= 500 => 'Server Gemini sedang bermasalah. Coba lagi beberapa saat lagi.',
            default => "Gemini mengembalikan kesalahan (HTTP $code).",
        };
    }

    /** Ambil nama model pengganti yang disarankan Google dari pesan error. */
    private static function suggestedModel(string $apiMsg, string $current): ?string
    {
        preg_match_all('#models/([A-Za-z0-9.\-_]+[A-Za-z0-9])#', $apiMsg, $m);
        foreach ($m[1] ?? [] as $name) {
            if ($name !== $current) {
                return $name;
            }
        }
        return null;
    }

    private static function log(?int $projectId, string $model, string $purpose, string $status, ?int $http, ?int $in, ?int $out, ?int $ms, ?string $error): int
    {
        try {
            return Database::insert('ai_requests', [
                'project_id' => $projectId,
                'provider' => 'gemini',
                'model' => substr($model, 0, 100),
                'purpose' => substr($purpose, 0, 50),
                'status' => $status,
                'http_code' => $http,
                'input_tokens' => $in,
                'output_tokens' => $out,
                'duration_ms' => $ms,
                'error' => $error ? mb_substr($error, 0, 500) : null,
                'created_by' => Auth::id(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('Log ai_requests gagal: ' . $e->getMessage());
            return 0;
        }
    }
}
