<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Versi ide/outline/naskah per proyek.
 * Aturan: versi 'approved' tidak pernah diubah. Edit/revisi selalu membuat versi baru,
 * kecuali edit manual pada versi 'draft' (diubah di tempat).
 */
final class Script
{
    public const KINDS = ['idea' => 'Ide cerita', 'outline' => 'Outline adegan', 'script' => 'Naskah & dialog'];

    public static function find(int $id, int $projectId): ?array
    {
        return Database::one('SELECT * FROM scripts WHERE id = ? AND project_id = ?', [$id, $projectId]);
    }

    public static function versions(int $projectId, string $kind): array
    {
        return Database::all(
            'SELECT s.*, u.display_name FROM scripts s LEFT JOIN users u ON u.id = s.created_by WHERE s.project_id = ? AND s.kind = ? ORDER BY s.version DESC',
            [$projectId, $kind]
        );
    }

    public static function latest(int $projectId, string $kind): ?array
    {
        return Database::one('SELECT * FROM scripts WHERE project_id = ? AND kind = ? ORDER BY version DESC LIMIT 1', [$projectId, $kind]);
    }

    /** Versi disetujui terbaru = versi yang dipakai tahap berikutnya. */
    public static function activeApproved(int $projectId, string $kind): ?array
    {
        return Database::one("SELECT * FROM scripts WHERE project_id = ? AND kind = ? AND status = 'approved' ORDER BY version DESC LIMIT 1", [$projectId, $kind]);
    }

    public static function create(int $projectId, string $kind, string $content, array $extra = []): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $next = (int) Database::value('SELECT COALESCE(MAX(version),0) + 1 FROM scripts WHERE project_id = ? AND kind = ? FOR UPDATE', [$projectId, $kind]);
            $id = Database::insert('scripts', array_merge([
                'project_id' => $projectId,
                'kind' => $kind,
                'version' => $next,
                'content' => $content,
            ], $extra));
            $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Ringkasan untuk daftar proyek di menu AI Scriptwriter. */
    public static function summary(int $projectId): array
    {
        $out = [];
        foreach (array_keys(self::KINDS) as $k) {
            $row = Database::one(
                "SELECT COUNT(*) n, MAX(version) v, SUM(status='approved') a FROM scripts WHERE project_id = ? AND kind = ?",
                [$projectId, $k]
            );
            $out[$k] = ['count' => (int) $row['n'], 'latest' => (int) $row['v'], 'approved' => (int) $row['a'] > 0];
        }
        return $out;
    }

    public static function wordCount(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
    }
}
