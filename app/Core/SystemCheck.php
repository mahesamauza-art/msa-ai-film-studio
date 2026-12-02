<?php
declare(strict_types=1);

namespace App\Core;

/** Pemeriksaan nyata lingkungan server — ditampilkan di Dashboard & API Connections. */
final class SystemCheck
{
    public static function ffmpegBinary(string $envKey, string $name): string
    {
        $p = Env::get($envKey, '');
        return $p !== '' ? $p : $name;
    }

    public static function ffmpegVersion(): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }
        $bin = self::ffmpegBinary('FFMPEG_PATH', 'ffmpeg');
        $out = [];
        $code = 1;
        @exec(escapeshellarg($bin) . ' -version 2>&1', $out, $code);
        if ($code !== 0 || !$out) {
            return null;
        }
        return preg_match('/ffmpeg version (\S+)/', $out[0], $m) ? $m[1] : 'terdeteksi';
    }

    public static function run(): array
    {
        $storageOk = is_writable(Storage::root() . '/projects') && is_writable(Storage::root() . '/backups');
        $ff = self::ffmpegVersion();
        return [
            ['PHP ' . PHP_VERSION, PHP_VERSION_ID >= 80100, 'Minimal PHP 8.1'],
            ['Ekstensi PDO MySQL', extension_loaded('pdo_mysql'), 'Aktifkan extension=pdo_mysql di php.ini'],
            ['Ekstensi cURL', extension_loaded('curl'), 'Dibutuhkan untuk Gemini & ElevenLabs'],
            ['Ekstensi fileinfo', extension_loaded('fileinfo'), 'Dibutuhkan untuk validasi upload'],
            ['Ekstensi mbstring', extension_loaded('mbstring'), 'Aktifkan extension=mbstring'],
            ['Folder storage dapat ditulis', $storageOk, 'Beri izin tulis pada folder storage/'],
            ['FFmpeg' . ($ff ? " $ff" : ''), $ff !== null, 'Dibutuhkan mulai PHASE 7. Atur FFMPEG_PATH di .env'],
            ['Gemini API key', Env::has('GEMINI_API_KEY'), 'Isi GEMINI_API_KEY di .env (PHASE 2)'],
            ['ElevenLabs API key', Env::has('ELEVENLABS_API_KEY'), 'Isi ELEVENLABS_API_KEY di .env (PHASE 5)'],
        ];
    }
}
