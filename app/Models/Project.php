<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Catalog;
use App\Core\Database;
use App\Core\Storage;

final class Project
{
    public const FIELDS = ['title', 'film_type', 'genre', 'logline', 'synopsis', 'aspect_ratio', 'target_duration_sec', 'language', 'visual_style', 'status'];

    public static function findByUuid(string $uuid): ?array
    {
        if (!Storage::isUuid($uuid)) {
            return null;
        }
        return Database::one('SELECT * FROM projects WHERE uuid = ?', [$uuid]);
    }

    public static function search(string $q, string $status, string $type, bool $archived, int $page, int $perPage = 12): array
    {
        $where = [$archived ? 'archived_at IS NOT NULL' : 'archived_at IS NULL'];
        $params = [];
        if ($q !== '') {
            $where[] = '(title LIKE ? OR logline LIKE ? OR genre LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        if (isset(Catalog::STATUSES[$status])) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if (isset(Catalog::FILM_TYPES[$type])) {
            $where[] = 'film_type = ?';
            $params[] = $type;
        }
        $w = implode(' AND ', $where);
        $total = (int) Database::value("SELECT COUNT(*) FROM projects WHERE $w", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = Database::all("SELECT * FROM projects WHERE $w ORDER BY updated_at DESC LIMIT $perPage OFFSET $offset", $params);
        return ['rows' => $rows, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))];
    }

    /** @return array{0:array,1:array} [data bersih, error per field] */
    public static function validate(array $in): array
    {
        $d = [];
        $err = [];
        $d['title'] = mb_substr(trim((string) ($in['title'] ?? '')), 0, 200);
        if ($d['title'] === '') {
            $err['title'] = 'Judul film wajib diisi.';
        }
        $d['film_type'] = (string) ($in['film_type'] ?? '');
        if (!isset(Catalog::FILM_TYPES[$d['film_type']])) {
            $err['film_type'] = 'Pilih jenis film.';
        }
        $d['aspect_ratio'] = (string) ($in['aspect_ratio'] ?? '');
        if (!isset(Catalog::ASPECT_RATIOS[$d['aspect_ratio']])) {
            $err['aspect_ratio'] = 'Pilih rasio video.';
        }
        $d['status'] = (string) ($in['status'] ?? 'idea');
        if (!isset(Catalog::STATUSES[$d['status']])) {
            $d['status'] = 'idea';
        }
        $d['language'] = (string) ($in['language'] ?? 'id');
        if (!isset(Catalog::LANGUAGES[$d['language']])) {
            $d['language'] = 'id';
        }
        $dur = filter_var($in['target_duration_sec'] ?? '', FILTER_VALIDATE_INT);
        if ($dur === false || $dur < 5 || $dur > 7200) {
            $err['target_duration_sec'] = 'Durasi antara 5 detik dan 7200 detik (2 jam).';
            $dur = 60;
        }
        $d['target_duration_sec'] = $dur;
        $d['genre'] = mb_substr(trim((string) ($in['genre'] ?? '')), 0, 100) ?: null;
        $d['logline'] = mb_substr(trim((string) ($in['logline'] ?? '')), 0, 500) ?: null;
        $d['synopsis'] = mb_substr(trim((string) ($in['synopsis'] ?? '')), 0, 20000) ?: null;
        $d['visual_style'] = mb_substr(trim((string) ($in['visual_style'] ?? '')), 0, 255) ?: null;
        return [$d, $err];
    }

    public static function create(array $data, int $userId): array
    {
        $uuid = Storage::uuid();
        $data['uuid'] = $uuid;
        $data['slug'] = slugify($data['title']);
        $data['created_by'] = $userId;
        $data['current_step'] = 1;
        $id = Database::insert('projects', $data);
        Storage::ensureProjectDirs($uuid);
        return ['id' => $id, 'uuid' => $uuid];
    }

    /** Persentase alur produksi (berdasarkan langkah yang ditandai pengguna). */
    public static function progress(array $p): int
    {
        if ($p['status'] === 'completed') {
            return 100;
        }
        return (int) round(((int) $p['current_step'] - 1) / count(Catalog::STEPS) * 100);
    }

    public static function stats(): array
    {
        $byStatus = array_fill_keys(array_keys(Catalog::STATUSES), 0);
        foreach (Database::all('SELECT status, COUNT(*) n FROM projects WHERE archived_at IS NULL GROUP BY status') as $r) {
            $byStatus[$r['status']] = (int) $r['n'];
        }
        $byStep = array_fill_keys(array_keys(Catalog::STEPS), 0);
        foreach (Database::all("SELECT current_step, COUNT(*) n FROM projects WHERE archived_at IS NULL AND status <> 'completed' GROUP BY current_step") as $r) {
            $byStep[(int) $r['current_step']] = (int) $r['n'];
        }
        return [
            'active' => array_sum($byStatus) - $byStatus['completed'],
            'completed' => $byStatus['completed'],
            'archived' => (int) Database::value('SELECT COUNT(*) FROM projects WHERE archived_at IS NOT NULL'),
            'total_duration' => (int) Database::value('SELECT COALESCE(SUM(target_duration_sec),0) FROM projects WHERE archived_at IS NULL'),
            'by_status' => $byStatus,
            'by_step' => $byStep,
        ];
    }
}
