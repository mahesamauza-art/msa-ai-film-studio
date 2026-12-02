<?php
declare(strict_types=1);

namespace App\Core;

/** Menjalankan file database/migrations/*.sql yang belum pernah dijalankan. Hanya menambah. */
final class Migrator
{
    public static function pending(): array
    {
        self::ensureTable();
        $applied = array_column(Database::all('SELECT filename FROM migrations'), 'filename');
        $files = glob(APP_ROOT . '/database/migrations/*.sql') ?: [];
        sort($files);
        return array_values(array_filter($files, fn($f) => !in_array(basename($f), $applied, true)));
    }

    /** @return string[] nama file yang dijalankan */
    public static function run(): array
    {
        $done = [];
        foreach (self::pending() as $file) {
            $sql = file_get_contents($file);
            foreach (self::split($sql) as $stmt) {
                Database::pdo()->exec($stmt);
            }
            Database::insert('migrations', ['filename' => basename($file)]);
            $done[] = basename($file);
        }
        return $done;
    }

    private static function ensureTable(): void
    {
        Database::pdo()->exec('CREATE TABLE IF NOT EXISTS migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            filename VARCHAR(190) NOT NULL UNIQUE,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    private static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        return array_values(array_filter(array_map('trim', explode(';', $sql)), fn($s) => $s !== ''));
    }
}
