<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Isolasi file per proyek. Semua file proyek berada di storage/projects/{uuid}/.
 * resolve() menjamin path akhir tidak keluar dari folder proyek (anti path traversal).
 */
final class Storage
{
    public const PROJECT_SUBDIRS = ['cover', 'images', 'audio', 'video', 'exports', 'uploads'];

    public static function root(): string
    {
        return APP_ROOT . '/storage';
    }

    public static function isUuid(string $s): bool
    {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $s);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function projectDir(string $uuid): string
    {
        if (!self::isUuid($uuid)) {
            throw new \InvalidArgumentException('UUID proyek tidak valid');
        }
        return self::root() . '/projects/' . $uuid;
    }

    public static function ensureProjectDirs(string $uuid): void
    {
        $dir = self::projectDir($uuid);
        foreach (self::PROJECT_SUBDIRS as $sub) {
            if (!is_dir("$dir/$sub")) {
                mkdir("$dir/$sub", 0775, true);
            }
        }
    }

    /** Kembalikan path absolut yang aman di dalam folder proyek, atau null. */
    public static function resolve(string $uuid, string $relative): ?string
    {
        $base = realpath(self::projectDir($uuid));
        if ($base === false || $relative === '' || str_contains($relative, "\0")) {
            return null;
        }
        $full = realpath($base . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative));
        if ($full === false || !is_file($full) || !str_starts_with($full, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $full;
    }

    public static function stream(string $path, string $mime, ?string $downloadName = null): never
    {
        $size = filesize($path);
        $start = 0;
        $end = $size - 1;
        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        if ($downloadName !== null) {
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) . '"');
        }
        // Dukungan Range agar video bisa diputar & digeser di HP
        if (preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'] ?? '', $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                if ($m[2] !== '') {
                    $end = min($end, (int) $m[2]);
                }
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header("Content-Range: bytes */$size");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
        $length = $end - $start + 1;
        header('Content-Length: ' . $length);
        $fh = fopen($path, 'rb');
        fseek($fh, $start);
        $left = $length;
        while ($left > 0 && !feof($fh)) {
            $chunk = fread($fh, (int) min(1048576, $left));
            echo $chunk;
            $left -= strlen($chunk);
            flush();
        }
        fclose($fh);
        exit;
    }
}
