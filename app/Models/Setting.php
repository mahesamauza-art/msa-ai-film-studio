<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Pengaturan non-rahasia. API key TIDAK disimpan di sini (hanya di .env). */
final class Setting
{
    public static function get(string $key, string $default = ''): string
    {
        $v = Database::value('SELECT `value` FROM settings WHERE `key` = ?', [$key]);
        return ($v === null || $v === '') ? $default : (string) $v;
    }

    public static function set(string $key, string $value): void
    {
        Database::query('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)', [$key, $value]);
    }
}
