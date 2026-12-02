<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;

/**
 * Scene per proyek. Aturan:
 * - Hanya status draft / revision_required yang boleh diedit.
 * - Scene approved/generating/completed tidak pernah diubah otomatis; untuk mengubah, Owner meminta revisi.
 * - Setiap perubahan menyimpan snapshot di scene_versions. Revisi satu scene tidak menyentuh scene lain.
 */
final class Scene
{
    public const STATUSES = [
        'draft' => ['Draft', 'slate'],
        'waiting_approval' => ['Menunggu persetujuan', 'amber'],
        'approved' => ['Disetujui', 'emerald'],
        'generating' => ['Sedang dibuat di Flow', 'sky'],
        'completed' => ['Selesai', 'indigo'],
        'revision_required' => ['Perlu revisi', 'violet'],
    ];

    public const EDITABLE = ['draft', 'revision_required'];

    public const FIELDS = ['title', 'duration_sec', 'location_asset_id', 'visual_description', 'character_action', 'camera', 'mood', 'sound', 'dialogue', 'narration', 'image_prompt', 'video_prompt'];

    public static function find(int $id, int $projectId): ?array
    {
        $s = Database::one('SELECT * FROM scenes WHERE id = ? AND project_id = ?', [$id, $projectId]);
        return $s ? self::hydrate($s) : null;
    }

    public static function hydrate(array $s): array
    {
        $s['dlg'] = json_decode((string) $s['dialogue'], true) ?: [];
        return $s;
    }

    public static function forProject(int $projectId): array
    {
        return array_map([self::class, 'hydrate'], Database::all('SELECT * FROM scenes WHERE project_id = ? ORDER BY scene_number', [$projectId]));
    }

    public static function editable(array $s): bool
    {
        return in_array($s['status'], self::EDITABLE, true);
    }

    public static function assetIds(int $sceneId): array
    {
        return array_map('intval', array_column(Database::all('SELECT asset_id FROM scene_assets WHERE scene_id = ?', [$sceneId]), 'asset_id'));
    }

    /** Aset yang dipakai scene: lokasi + karakter + properti (lengkap dengan atribut). */
    public static function assets(array $scene): array
    {
        $ids = self::assetIds((int) $scene['id']);
        if ($scene['location_asset_id']) {
            $ids[] = (int) $scene['location_asset_id'];
        }
        $ids = array_values(array_unique($ids));
        $out = ['character' => [], 'location' => [], 'prop' => []];
        if (!$ids) {
            return $out;
        }
        $rows = Database::all('SELECT * FROM assets WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY name', $ids);
        foreach ($rows as $r) {
            $out[$r['type']][] = Asset::hydrate($r);
        }
        return $out;
    }

    public static function setAssets(int $sceneId, array $assetIds): void
    {
        Database::query('DELETE FROM scene_assets WHERE scene_id = ?', [$sceneId]);
        foreach (array_unique(array_map('intval', $assetIds)) as $aid) {
            if ($aid > 0) {
                Database::query('INSERT IGNORE INTO scene_assets (scene_id, asset_id) VALUES (?, ?)', [$sceneId, $aid]);
            }
        }
    }

    public static function snapshot(array $s, string $reason): void
    {
        $keep = array_intersect_key($s, array_flip(array_merge(self::FIELDS, ['status', 'image_id', 'revision_note', 'version'])));
        $keep['asset_ids'] = self::assetIds((int) $s['id']);
        Database::insert('scene_versions', [
            'scene_id' => $s['id'],
            'version' => (int) $s['version'],
            'snapshot' => json_encode($keep, JSON_UNESCAPED_UNICODE),
            'reason' => mb_substr($reason, 0, 255),
            'created_by' => Auth::id(),
        ]);
    }

    public static function setStatus(array $s, string $status, string $reason, array $extra = []): void
    {
        self::snapshot($s, $reason);
        $data = ['status' => $status] + $extra;
        if ($status === 'approved' && $s['status'] !== 'generating') {
            $data['approved_at'] = date('Y-m-d H:i:s');
            $data['approved_by'] = Auth::id();
        }
        Database::update('scenes', $data, 'id = ?', [$s['id']]);
    }

    public static function images(int $sceneId): array
    {
        return Database::all('SELECT * FROM scene_images WHERE scene_id = ? AND archived_at IS NULL ORDER BY id DESC', [$sceneId]);
    }

    public static function imageDir(string $uuid, int $sceneId): string
    {
        return \App\Core\Storage::projectDir($uuid) . '/images/scene_' . $sceneId;
    }

    public static function counts(int $projectId): array
    {
        $c = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach (Database::all('SELECT status, COUNT(*) n FROM scenes WHERE project_id = ? GROUP BY status', [$projectId]) as $r) {
            $c[$r['status']] = (int) $r['n'];
        }
        return $c;
    }

    public static function dialogueText(array $dlg): string
    {
        return implode("\n", array_map(
            fn($d) => $d['speaker'] . ($d['emotion'] !== '' ? ' (' . $d['emotion'] . ')' : '') . ': "' . $d['line'] . '"',
            $dlg
        ));
    }

    /** Parse teks dialog dari form (format sama dengan naskah). Baris tak dikenali → error. */
    public static function parseDialogue(string $text, ?array &$errors = null): array
    {
        $out = [];
        $errors = [];
        foreach (preg_split('/\R/u', $text) as $i => $line) {
            $t = trim($line);
            if ($t === '') {
                continue;
            }
            if (preg_match('/^([\p{Lu}][\p{Lu}\p{N} .\'\-]{0,40}?)\s*(?:\(([^)]*)\))?\s*:\s*["“](.*)["”]\s*$/u', $t, $m)) {
                $out[] = ['speaker' => trim($m[1]), 'emotion' => trim($m[2] ?? ''), 'line' => $m[3]];
            } else {
                $errors[] = 'Baris dialog ' . ($i + 1) . ' tidak sesuai format NAMA (emosi): "kalimat"';
            }
        }
        return $out;
    }
}
