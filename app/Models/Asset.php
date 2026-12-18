<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Storage;

/**
 * Aset permanen lintas proyek: karakter, lokasi, properti.
 * LOCK: aset terkunci tidak bisa diubah (isi, foto utama, galeri) sampai Owner membuka kunci.
 * Setiap perubahan menyimpan snapshot di asset_revisions.
 */
final class Asset
{
    /** Definisi per jenis: slug URL, label, field tetap [key => [label, placeholder, textarea?]] */
    public const TYPES = [
        'character' => [
            'slug' => 'characters', 'label' => 'Karakter', 'studio' => 'Character Studio',
            'fields' => [
                'role' => ['Peran', 'mis. nenek, tokoh utama', false],
                'visual_age' => ['Usia visual', 'mis. ±65 tahun', false],
                'relative_height' => ['Tinggi relatif', 'mis. lebih tinggi dari Cucung sekitar satu kepala', false],
                'body_shape' => ['Bentuk tubuh', 'mis. kurus, sedikit bungkuk', false],
                'face' => ['Wajah', 'bentuk wajah, kulit, mata, kerutan, ciri khas', true],
                'hair' => ['Rambut', 'warna, panjang, gaya', true],
                'outfit' => ['Pakaian', 'pakaian tetap: jenis, warna, motif', true],
                'accessories' => ['Aksesori / ciri khas', 'mis. kacamata, gelang, tahi lalat', false],
                'personality' => ['Sifat & gestur', 'mis. lembut, sering tersenyum, tangan gemetar', true],
                'voice_notes' => ['Catatan suara', 'untuk Voice Studio (PHASE 5): mis. suara tua, pelan, logat Musi', false],
            ],
        ],
        'location' => [
            'slug' => 'locations', 'label' => 'Lokasi', 'studio' => 'Location Studio',
            'fields' => [
                'setting' => ['Jenis', 'eksterior / interior / keduanya', false],
                'exterior' => ['Tampak luar', 'bentuk bangunan, warna, atap, teras, lingkungan', true],
                'interior' => ['Interior', 'tata ruang, dinding, lantai, jendela', true],
                'fixed_items' => ['Perabot tetap', 'benda yang selalu ada & posisinya, mis. bangku panjang kiri, kursi kanan', true],
                'lighting' => ['Pencahayaan', 'mis. lampu minyak kuning hangat, cahaya bulan', false],
                'time_of_day' => ['Waktu', 'mis. malam hari', false],
                'camera' => ['Aturan kamera', 'mis. wide frontal, rakit utuh terlihat', false],
            ],
        ],
        'prop' => [
            'slug' => 'props', 'label' => 'Properti', 'studio' => 'Prop Library',
            'fields' => [
                'category' => ['Kategori', 'mis. perabot, peralatan dapur, elektronik', false],
                'material_color' => ['Bahan & warna', 'mis. kayu cokelat tua, cat mengelupas', false],
                'size' => ['Ukuran', 'mis. panjang ±2 meter, muat 3 orang', false],
                'details' => ['Detail khas', 'ciri yang harus selalu sama', true],
                'placement' => ['Posisi biasanya', 'mis. di teras sisi kiri', false],
            ],
        ],
    ];

    public const IMAGE_KINDS = ['main' => 'Utama', 'expression' => 'Ekspresi', 'angle' => 'Sudut lain', 'reference' => 'Referensi'];

    public static function typeBySlug(string $slug): ?string
    {
        foreach (self::TYPES as $t => $c) {
            if ($c['slug'] === $slug) {
                return $t;
            }
        }
        return null;
    }

    public static function find(int $id): ?array
    {
        $a = Database::one('SELECT * FROM assets WHERE id = ?', [$id]);
        return $a ? self::hydrate($a) : null;
    }

    public static function hydrate(array $a): array
    {
        $a['attr'] = json_decode((string) $a['attributes'], true) ?: [];
        return $a;
    }

    public static function list(string $type, string $q = '', bool $archived = false): array
    {
        $sql = 'SELECT a.*, i.id AS img_id FROM assets a LEFT JOIN asset_images i ON i.id = a.main_image_id WHERE a.type = ? AND a.archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL');
        $params = [$type];
        if ($q !== '') {
            $sql .= ' AND (a.name LIKE ? OR a.summary LIKE ?)';
            $params[] = "%$q%";
            $params[] = "%$q%";
        }
        $sql .= ' ORDER BY a.is_locked DESC, a.name';
        return array_map([self::class, 'hydrate'], Database::all($sql, $params));
    }

    public static function findByName(string $type, string $name): ?array
    {
        $a = Database::one('SELECT * FROM assets WHERE type = ? AND LOWER(name) = LOWER(?) AND archived_at IS NULL LIMIT 1', [$type, trim($name)]);
        return $a ? self::hydrate($a) : null;
    }

    /** @return array{0:array,1:array} [data, errors] */
    public static function validate(string $type, array $in): array
    {
        $err = [];
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 120);
        if ($name === '') {
            $err['name'] = 'Nama wajib diisi.';
        }
        $attr = [];
        foreach (self::TYPES[$type]['fields'] as $k => [$label, , $long]) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($v !== '') {
                $attr[$k] = mb_substr($v, 0, $long ? 2000 : 300);
            }
        }
        return [[
            'name' => $name,
            'summary' => mb_substr(trim((string) ($in['summary'] ?? '')), 0, 300) ?: null,
            'attributes' => json_encode($attr, JSON_UNESCAPED_UNICODE),
        ], $err];
    }

    public static function create(string $type, array $data, string $source = 'manual'): int
    {
        $id = Database::insert('assets', $data + ['type' => $type, 'source' => $source, 'created_by' => Auth::id()]);
        self::ensureDir($type, $id);
        return $id;
    }

    public static function snapshot(array $a, string $reason): void
    {
        $keep = array_intersect_key($a, array_flip(['name', 'summary', 'attributes', 'main_image_id', 'is_locked']));
        Database::insert('asset_revisions', [
            'asset_id' => $a['id'],
            'snapshot' => json_encode($keep, JSON_UNESCAPED_UNICODE),
            'reason' => mb_substr($reason, 0, 255),
            'created_by' => Auth::id(),
        ]);
    }

    public static function dir(string $type, int $id): string
    {
        return Storage::root() . '/library/' . self::TYPES[$type]['slug'] . '/' . $id;
    }

    public static function ensureDir(string $type, int $id): void
    {
        $d = self::dir($type, $id);
        if (!is_dir($d)) {
            mkdir($d, 0775, true);
        }
    }

    public static function images(int $id): array
    {
        return Database::all("SELECT * FROM asset_images WHERE asset_id = ? AND archived_at IS NULL ORDER BY (kind = 'main') DESC, id DESC", [$id]);
    }

    public static function imagePath(array $asset, array $img): ?string
    {
        $base = realpath(self::dir($asset['type'], (int) $asset['id']));
        if ($base === false) {
            return null;
        }
        $full = realpath($base . '/' . basename((string) $img['path']));
        return ($full && str_starts_with($full, $base . DIRECTORY_SEPARATOR) && is_file($full)) ? $full : null;
    }

    public static function projects(int $id): array
    {
        return Database::all('SELECT p.id, p.uuid, p.title FROM project_assets pa JOIN projects p ON p.id = pa.project_id WHERE pa.asset_id = ? ORDER BY p.title', [$id]);
    }

    public static function forProject(int $projectId): array
    {
        $rows = Database::all(
            'SELECT a.* FROM project_assets pa JOIN assets a ON a.id = pa.asset_id WHERE pa.project_id = ? AND a.archived_at IS NULL ORDER BY a.type, a.name',
            [$projectId]
        );
        $out = ['character' => [], 'location' => [], 'prop' => []];
        foreach ($rows as $r) {
            $out[$r['type']][] = self::hydrate($r);
        }
        return $out;
    }

    public static function attach(int $projectId, int $assetId): void
    {
        Database::query('INSERT IGNORE INTO project_assets (project_id, asset_id) VALUES (?, ?)', [$projectId, $assetId]);
    }

    /**
     * Blok deskripsi tetap untuk disuntikkan ke prompt gambar/video (PHASE 4/6).
     * Ditulis apa adanya dari data aset — tidak pernah diringkas atau diubah AI.
     */
    /** Potong teks di batas kata (untuk prompt ringkas). */
    /**
     * Nama panggilan karakter → aset (HURUF BESAR). Nama lengkap selalu masuk;
     * awalan kata dari nama juga dipakai sebagai panggilan bila tidak bentrok dengan
     * karakter lain, mis. "Mikwo baju 3second" bisa dipanggil "MIKWO" di dialog/naskah,
     * "Wak Wel Kurir Mutadara" bisa dipanggil "WAK WEL".
     */
    public static function aliasMap(array $chars): array
    {
        $map = [];
        foreach ($chars as $a) {
            $map[mb_strtoupper(trim((string) $a['name']))] = $a;
        }
        $prefix = [];
        foreach ($chars as $a) {
            $words = preg_split('/\s+/u', mb_strtoupper(trim((string) $a['name']))) ?: [];
            for ($n = 1; $n < count($words); $n++) {
                $key = implode(' ', array_slice($words, 0, $n));
                if (mb_strlen($key) < 3 || isset($map[$key])) {
                    continue;
                }
                $prefix[$key][(int) $a['id']] = $a;
            }
        }
        foreach ($prefix as $key => $owners) {
            if (count($owners) === 1) {
                $map[$key] = reset($owners);
            }
        }
        return $map;
    }

    /** Semua panggilan (huruf besar) untuk satu karakter, terpanjang dulu. */
    public static function aliasesOf(array $a, array $chars): array
    {
        $out = [];
        foreach (self::aliasMap($chars) as $k => $x) {
            if ((int) $x['id'] === (int) $a['id']) {
                $out[] = (string) $k;
            }
        }
        usort($out, fn($x, $y) => mb_strlen($y) <=> mb_strlen($x));
        return $out ?: [mb_strtoupper(trim((string) $a['name']))];
    }

    public static function clip(string $t, int $max): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        if (mb_strlen($t) <= $max) {
            return $t;
        }
        $cut = mb_substr($t, 0, $max);
        $sp = mb_strrpos($cut, ' ');
        return rtrim($sp > $max * 0.6 ? mb_substr($cut, 0, $sp) : $cut, ' ,;.');
    }

    /** $field = batas per kolom, $total = batas seluruh blok (0 = tanpa batas). */
    /** Field yang bukan tampilan (tidak dikirim ke AI gambar/video bila $visualOnly). */
    public const NON_VISUAL = ['voice_notes', 'role', 'personality'];

    public static function promptBlock(array $a, int $field = 0, int $total = 0, bool $visualOnly = false): string
    {
        $cfg = self::TYPES[$a['type']];
        $head = mb_strtoupper($a['name']) . ' (' . mb_strtolower($cfg['label']) . ($a['is_locked'] ? ' tetap — jangan diubah' : '') . ')';
        $body = $a['summary'] ? rtrim(preg_replace('/\s+/u', ' ', $a['summary']), '. ') . '.' : '';
        if ($total && mb_strlen($body) > $total) {
            $body = self::clip($body, $total);
        }
        $parts = [];
        foreach ($cfg['fields'] as $k => [$label]) {
            if ($k === 'voice_notes' || ($visualOnly && in_array($k, self::NON_VISUAL, true)) || empty($a['attr'][$k])) {
                continue;
            }
            $v = preg_replace('/\s+/u', ' ', $a['attr'][$k]);
            $piece = mb_strtolower($label) . ': ' . rtrim($field ? self::clip($v, $field) : $v, '. ');
            // Tambahkan field utuh selama muat; jangan memotong di tengah label (mis. "bahan &.")
            if ($total && mb_strlen($body . ' ' . implode('; ', array_merge($parts, [$piece]))) > $total) {
                break;
            }
            $parts[] = $piece;
        }
        $body = trim($body . ($parts ? ' ' . implode('; ', $parts) : ''));
        return $body === '' ? $head . '.' : $head . ': ' . rtrim($body, '; .') . '.';
    }
}
