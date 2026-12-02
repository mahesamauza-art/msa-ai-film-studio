<?php
declare(strict_types=1);

namespace App\Core;

final class Http
{
    /** Base path jika aplikasi berjalan di subfolder (mis. /msa/public). */
    public static function base(): string
    {
        static $base = null;
        if ($base === null) {
            $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
            // php -S mengisi SCRIPT_NAME dengan URI untuk path berekstensi; hanya percayai jika berakhir index.php
            if (PHP_SAPI === 'cli-server' || !str_ends_with($script, '/index.php')) {
                $base = '';
            } else {
                $base = rtrim(dirname($script), '/');
            }
        }
        return $base;
    }

    public static function url(string $path = '/'): string
    {
        return self::base() . '/' . ltrim($path, '/');
    }

    public static function path(): string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = self::base();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, 10);
        }
        return $uri === '' ? '/' : rawurldecode($uri);
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path), true, 302);
        exit;
    }

    public static function back(string $fallback = '/'): never
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            header('Location: ' . $ref, true, 302);
            exit;
        }
        self::redirect($fallback);
    }

    public static function input(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public static function ip(): string
    {
        return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
    }

    public static function securityHeaders(): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; media-src 'self' blob: https://storage.googleapis.com; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    }
}
