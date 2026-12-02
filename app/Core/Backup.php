<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Backup database ke file .sql (gzip jika tersedia) tanpa butuh mysqldump,
 * sehingga bekerja di Windows maupun hosting DirectAdmin.
 */
final class Backup
{
    public static function dir(): string
    {
        $d = Storage::root() . '/backups';
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function create(): string
    {
        $pdo = Database::pdo();
        $gz = function_exists('gzopen');
        $name = 'backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . ($gz ? '.sql.gz' : '.sql');
        $path = self::dir() . '/' . $name;
        $fh = $gz ? gzopen($path, 'wb6') : fopen($path, 'wb');
        $write = fn(string $s) => $gz ? gzwrite($fh, $s) : fwrite($fh, $s);

        $write("-- MSA AI FILM STUDIO backup\n-- Dibuat: " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as [$table]) {
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
            $write("DROP TABLE IF EXISTS `$table`;\n$create;\n\n");
            $st = $pdo->query("SELECT * FROM `$table`", PDO::FETCH_ASSOC);
            $batch = [];
            foreach ($st as $row) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                $batch[] = '(' . implode(',', $vals) . ')';
                if (count($batch) >= 200) {
                    $write("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                $write("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            $write("\n");
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n");
        $gz ? gzclose($fh) : fclose($fh);
        return $name;
    }

    public static function list(): array
    {
        $files = glob(self::dir() . '/backup_*.sql*') ?: [];
        rsort($files);
        return array_map(fn($f) => [
            'name' => basename($f),
            'size' => filesize($f),
            'time' => filemtime($f),
        ], $files);
    }

    public static function path(string $name): ?string
    {
        if (!preg_match('/^backup_\d{8}_\d{6}_[0-9a-f]{6}\.sql(\.gz)?$/', $name)) {
            return null;
        }
        $p = self::dir() . '/' . $name;
        return is_file($p) ? $p : null;
    }
}
