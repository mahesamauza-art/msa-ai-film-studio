<?php
declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Http;

function e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return Http::url($path);
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? filemtime($file) : 0;
    return Http::url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function csrf_field(): string
{
    return Csrf::field();
}

function is_active_path(string $path): bool
{
    $cur = Http::path();
    if ($path === '/') {
        return $cur === '/';
    }
    if ($path === '/projects') {
        return $cur === '/projects' || (bool) preg_match('#^/projects/[0-9a-f\-]{36}#', $cur);
    }
    return $cur === $path || str_starts_with($cur, $path . '/');
}

function human_bytes(int $b): string
{
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    $n = (float) $b;
    while ($n >= 1024 && $i < 3) {
        $n /= 1024;
        $i++;
    }
    return round($n, 1) . ' ' . $u[$i];
}

function human_duration(int $sec): string
{
    $m = intdiv($sec, 60);
    $s = $sec % 60;
    return $m > 0 ? sprintf('%d mnt %02d dtk', $m, $s) : $s . ' dtk';
}

function time_ago(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $d = time() - strtotime($dt);
    return match (true) {
        $d < 60 => 'baru saja',
        $d < 3600 => intdiv($d, 60) . ' menit lalu',
        $d < 86400 => intdiv($d, 3600) . ' jam lalu',
        $d < 86400 * 30 => intdiv($d, 86400) . ' hari lalu',
        default => date('d M Y', strtotime($dt)),
    };
}

function slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s), '-'));
    return $s !== '' ? substr($s, 0, 200) : 'film';
}

function icon(string $d, string $class = 'w-5 h-5'): string
{
    return '<svg class="' . e($class) . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' . e($d) . '"/></svg>';
}
