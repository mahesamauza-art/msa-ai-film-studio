<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Core\Logger;
use App\Models\Setting;

/** Klien ElevenLabs resmi (api.elevenlabs.io) — key hanya di server. */
final class ElevenLabs
{
    public static function configured(): bool
    {
        return Env::get('ELEVENLABS_API_KEY', '') !== '';
    }

    private static function base(): string
    {
        return rtrim(Env::get('ELEVENLABS_BASE_URL') ?: 'https://api.elevenlabs.io/v1', '/');
    }

    public static function model(): string
    {
        return Setting::get('elevenlabs_model', 'eleven_multilingual_v2') ?: 'eleven_multilingual_v2';
    }

    /** Daftar suara di akun (di-cache). @return list<array{id:string,name:string,desc:string,preview:?string}> */
    public static function voices(bool $refresh = false): array
    {
        $cached = json_decode(Setting::get('elevenlabs_voices_cache', ''), true);
        if (!$refresh && is_array($cached)) {
            return $cached;
        }
        [$code, $body] = self::request('GET', '/voices');
        if ($code !== 200) {
            throw new \RuntimeException(self::error($code, $body));
        }
        $out = [];
        foreach (json_decode($body, true)['voices'] ?? [] as $v) {
            $labels = array_filter([$v['labels']['gender'] ?? null, $v['labels']['age'] ?? null, $v['labels']['accent'] ?? null, $v['labels']['description'] ?? null]);
            $out[] = ['id' => (string) $v['voice_id'], 'name' => (string) $v['name'], 'desc' => implode(', ', $labels), 'preview' => $v['preview_url'] ?? null];
        }
        usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        Setting::set('elevenlabs_voices_cache', json_encode($out, JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** Sisa kuota karakter langganan. @return array{used:int,limit:int}|null */
    public static function quota(): ?array
    {
        [$code, $body] = self::request('GET', '/user/subscription');
        if ($code !== 200) {
            return null;
        }
        $d = json_decode($body, true) ?: [];
        return ['used' => (int) ($d['character_count'] ?? 0), 'limit' => (int) ($d['character_limit'] ?? 0)];
    }

    /** Teks → MP3 (bytes). Teks dikirim persis apa adanya. */
    public static function tts(string $voiceId, string $text): string
    {
        if (!preg_match('/^[A-Za-z0-9]{8,64}$/', $voiceId)) {
            throw new \RuntimeException('Voice ID tidak valid.');
        }
        [$code, $body] = self::request('POST', '/text-to-speech/' . $voiceId . '?output_format=mp3_44100_128', [
            'text' => $text,
            'model_id' => self::model(),
            'voice_settings' => ['stability' => 0.45, 'similarity_boost' => 0.8, 'style' => 0.3, 'use_speaker_boost' => true],
        ], 120);
        if ($code !== 200 || strlen($body) < 500) {
            throw new \RuntimeException(self::error($code, $body));
        }
        return $body;
    }

    /**
     * Efek suara dari teks (resmi: /v1/sound-generation). @return array{0:string,1:?int} [mp3, biaya karakter]
     */
    public static function soundEffect(string $text, float $seconds, bool $loop = true): array
    {
        $seconds = max(0.5, min(30.0, $seconds));
        $cost = null;
        [$code, $body] = self::request('POST', '/sound-generation?output_format=mp3_44100_128', [
            'text' => mb_substr($text, 0, 900),
            'duration_seconds' => $seconds,
            'prompt_influence' => 0.5,
            'loop' => $loop,
        ], 120, $cost);
        if ($code !== 200 || strlen($body) < 500) {
            throw new \RuntimeException(self::error($code, $body));
        }
        return [$body, $cost];
    }

    /** @return array{0:int,1:string} */
    private static function request(string $method, string $path, ?array $json = null, int $timeout = 30, ?int &$charCost = null): array
    {
        if (!self::configured()) {
            throw new \RuntimeException('ElevenLabs API key belum diisi. Jalankan: php bin/set-key.php elevenlabs');
        }
        $ch = curl_init(self::base() . $path);
        $headers = ['xi-api-key: ' . Env::get('ELEVENLABS_API_KEY'), 'Accept: application/json, audio/mpeg'];
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout];
        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            $opt[CURLOPT_POSTFIELDS] = json_encode($json, JSON_UNESCAPED_UNICODE);
        }
        $opt[CURLOPT_HTTPHEADER] = $headers;
        $opt[CURLOPT_HEADERFUNCTION] = function ($c, $line) use (&$charCost) {
            if (stripos($line, 'character-cost:') === 0) {
                $charCost = (int) trim(substr($line, 15));
            }
            return strlen($line);
        };
        curl_setopt_array($ch, $opt);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            Logger::error('ElevenLabs koneksi: ' . $err);
            return [0, ''];
        }
        return [$code, is_string($body) ? $body : ''];
    }

    private static function error(int $code, string $body): string
    {
        $d = json_decode($body, true);
        $msg = is_array($d) ? (string) ($d['detail']['message'] ?? (is_string($d['detail'] ?? null) ? $d['detail'] : '')) : '';
        $status = is_array($d) ? (string) ($d['detail']['status'] ?? '') : '';
        Logger::error("ElevenLabs HTTP $code: " . mb_substr($msg . ' ' . $status, 0, 300));
        return match (true) {
            $code === 0 => 'Tidak bisa terhubung ke ElevenLabs. Coba lagi.',
            $code === 401 => 'API key ElevenLabs ditolak atau tidak punya izin (Text to Speech / Voices). Buat key baru dengan izin tersebut lalu jalankan: php bin/set-key.php elevenlabs',
            $status === 'quota_exceeded' || str_contains($msg, 'quota') => 'Kuota karakter ElevenLabs habis. Tunggu reset bulanan, tambah kuota, atau unggah rekaman suara sendiri.',
            $code === 429 => 'ElevenLabs sedang sibuk/terlalu banyak permintaan. Coba lagi sebentar.',
            default => 'ElevenLabs menolak permintaan (HTTP ' . $code . ')' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 200) : '.'),
        };
    }
}
