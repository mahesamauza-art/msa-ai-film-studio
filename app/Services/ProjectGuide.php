<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Asset;
use App\Models\Scene;
use App\Models\Script;

/**
 * Panduan produksi otomatis: langkah berikutnya + pemeriksa konsistensi.
 * Semua dihitung dari data nyata (tidak ada tanda manual yang bisa salah).
 */
final class ProjectGuide
{
    /** @return array{steps:list<array>, next:?array, issues:list<array>, done:int} */
    public static function build(array $p): array
    {
        $base = '/projects/' . $p['uuid'];
        $pid = (int) $p['id'];
        $assets = Asset::forProject($pid);
        $scenes = Scene::forProject($pid);
        $chars = $assets['character'] ?? [];
        $script = Script::activeApproved($pid, 'script');
        $n = count($scenes);
        $withImg = count(array_filter($scenes, fn($s) => $s['image_id']));
        $approved = count(array_filter($scenes, fn($s) => in_array($s['status'], ['approved', 'generating', 'completed'], true)));
        $withVideo = count(array_filter($scenes, fn($s) => $s['video_path']));
        $lines = $n ? AudioLibrary::lines($p) : [];
        $voiced = count(array_filter($lines, fn($l) => $l['fresh']));
        $charsReady = $chars && !array_filter($chars, fn($a) => !$a['main_image_id'] || !$a['is_locked']);
        $locReady = !empty($assets['location']) || AiProduction::charsOnly($pid);
        $lastRender = Database::one("SELECT * FROM renders WHERE project_id = ? AND status = 'done' AND (options IS NULL OR options NOT LIKE '%\"type\":\"export\"%') ORDER BY id DESC LIMIT 1", [$pid]);
        $exported = (bool) Database::value("SELECT COUNT(*) FROM renders WHERE project_id = ? AND status = 'done' AND options LIKE '%\"type\":\"export\"%'", [$pid]);

        $steps = [
            ['Naskah & dialog disetujui', (bool) $script, $script ? 'Naskah v' . (int) $script['version'] : 'Tulis/buat naskah lalu setujui', $base . '/script', 'Buka AI Scriptwriter'],
            ['Karakter siap (foto utama + terkunci)', $charsReady, $chars ? count(array_filter($chars, fn($a) => $a['main_image_id'] && $a['is_locked'])) . '/' . count($chars) . ' karakter siap' : 'Belum ada karakter di proyek', $base . '#aset', 'Atur karakter'],
            ['Lokasi siap', $locReady, $locReady ? (AiProduction::charsOnly($pid) ? 'Mode "hanya karakter"' : count($assets['location']) . ' lokasi') : 'Pasang minimal 1 lokasi', $base . '#aset', 'Pasang lokasi'],
            ['Adegan dibuat dari naskah', $n > 0, $n ? "$n adegan" : 'Pecah naskah jadi adegan', $base . '/storyboard', 'Buka Storyboard'],
            ['Gambar semua adegan', $n > 0 && $withImg === $n, "$withImg/$n bergambar", $base . '/storyboard', 'Buat gambar adegan'],
            ['Adegan disetujui & dikunci', $n > 0 && $approved === $n, "$approved/$n disetujui", $base . '/storyboard', 'Periksa & setujui'],
        ];
        $out = [];
        $next = null;
        foreach ($steps as $i => [$label, $ok, $detail, $url, $cta]) {
            $row = ['n' => $i + 1, 'label' => $label, 'ok' => $ok, 'detail' => $detail, 'url' => $url, 'cta' => $cta];
            if (!$ok && !$next) {
                $next = $row;
            }
            $out[] = $row;
        }
        return ['steps' => $out, 'next' => $next, 'done' => count(array_filter($out, fn($r) => $r['ok'])), 'issues' => self::issues($p, $assets, $scenes, $lines)];
    }

    /** Pemeriksa konsistensi: hal yang membuat hasil AI tidak konsisten. */
    private static function issues(array $p, array $assets, array $scenes, array $lines): array
    {
        $base = '/projects/' . $p['uuid'];
        $issues = [];
        $chars = $assets['character'] ?? [];
        $charNames = array_map(fn($a) => mb_strtoupper(trim($a['name'])), $chars);
        $aliasMap = Asset::aliasMap($chars);
        $callNames = array_map('strval', array_keys($aliasMap));

        // 1. Nama pembicara di dialog yang tidak ada di daftar karakter (mis. MAKWO vs MIKWO)
        $speakers = [];
        foreach ($lines as $l) {
            $speakers[mb_strtoupper(trim($l['speaker']))][] = (int) $l['scene']['scene_number'];
        }
        foreach ($speakers as $name => $nums) {
            if (in_array($name, $callNames, true) || in_array($name, ['NARATOR', 'NARRATOR', 'SEMUA', 'V.O.'], true)) {
                continue;
            }
            $close = array_values(array_filter($charNames, fn($c) => levenshtein($c, $name) <= 2));
            $issues[] = ['high', 'Tokoh "' . $name . '" bicara di adegan ' . implode(', ', array_unique($nums)) . ' tapi tidak ada di daftar karakter proyek'
                . ($close ? ' — mungkin maksudnya ' . $close[0] . '? Samakan ejaan di naskah.' : ' — pasang karakternya atau perbaiki ejaan di naskah.'), $close ? $base . '/script' : $base . '#aset', $close ? 'Perbaiki naskah' : 'Pasang karakter'];
        }
        // 2. Karakter tanpa foto utama / belum dikunci
        foreach ($chars as $a) {
            if (!$a['main_image_id']) {
                $issues[] = ['high', $a['name'] . ' belum punya foto utama — AI akan menebak wujudnya.', '/characters/' . $a['id'], 'Buka ' . $a['name']];
            } elseif (!$a['is_locked']) {
                $issues[] = ['mid', $a['name'] . ' belum dikunci — desainnya masih bisa berubah.', '/characters/' . $a['id'], 'Kunci ' . $a['name']];
            }
        }
        if (!AiProduction::charsOnly((int) $p['id'])) {
            $noPhoto = [];
            foreach (['location', 'prop'] as $t) {
                foreach ($assets[$t] ?? [] as $a) {
                    if (!$a['main_image_id']) {
                        $noPhoto[] = $a['name'];
                    }
                }
            }
            if ($noPhoto) {
                $issues[] = ['low', count($noPhoto) . ' lokasi/properti belum punya foto utama (bentuknya bisa berubah antar adegan): ' . implode(', ', array_slice($noPhoto, 0, 6)) . (count($noPhoto) > 6 ? ', …' : '') . '.', $base . '#aset', 'Lihat aset'];
            }
        }
        // 3. Nama karakter yang mirip di proyek (rawan tertukar)
        for ($i = 0; $i < count($charNames); $i++) {
            for ($j = $i + 1; $j < count($charNames); $j++) {
                if (levenshtein($charNames[$i], $charNames[$j]) <= 1) {
                    $issues[] = ['high', 'Nama karakter "' . $charNames[$i] . '" dan "' . $charNames[$j] . '" terlalu mirip — AI bisa tertukar. Lepas salah satu dari proyek.', $base . '#aset', 'Atur karakter'];
                }
            }
        }
        // 3b. Properti kembar (mis. "HP merah marun" & "HP modern warna merah marun")
        $words = fn($n) => array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($n)), fn($w) => mb_strlen($w) > 2));
        $props = $assets['prop'] ?? [];
        for ($i = 0; $i < count($props); $i++) {
            for ($j = $i + 1; $j < count($props); $j++) {
                $a = $words($props[$i]['name']);
                $b = $words($props[$j]['name']);
                if ($a && $b && (!array_diff($a, $b) || !array_diff($b, $a))) {
                    $issues[] = ['mid', 'Properti "' . $props[$i]['name'] . '" dan "' . $props[$j]['name'] . '" sepertinya benda yang sama — lepas salah satu dari proyek agar tidak dobel.', $base . '#aset', 'Atur properti'];
                }
            }
        }
        // 4. Adegan: pembicara tidak dicentang / tanpa lokasi
        $charOnly = AiProduction::charsOnly((int) $p['id']);
        $missingCast = $missingLoc = [];
        foreach ($scenes as $s) {
            $sa = Scene::assets($s);
            $inScene = array_map('strval', array_keys(Asset::aliasMap($sa['character'] ?? [])));
            foreach ($s['dlg'] as $d) {
                $nm = mb_strtoupper(trim($d['speaker']));
                // Suara dari balik kamera (POV HP / V.O.) memang tidak tampil — bukan kesalahan
                $offScreen = (bool) preg_match('/balik kamera|off.?screen|\bv\.?o\b|\bpov\b/iu', (string) $d['emotion'] . ' ' . (string) $s['camera']);
                if (!$offScreen && in_array($nm, $callNames, true) && !in_array($nm, $inScene, true)) {
                    $missingCast[(int) $s['scene_number']] = true;
                }
            }
            if (!$charOnly && !empty($assets['location']) && empty($sa['location'])) {
                $missingLoc[] = (int) $s['scene_number'];
            }
        }
        if ($missingCast) {
            $issues[] = ['high', 'Adegan ' . implode(', ', array_keys($missingCast)) . ': tokoh yang bicara belum dicentang di adegan — gambarnya bisa salah orang.', $base . '/storyboard', 'Perbarui dari naskah'];
        }
        if ($missingLoc) {
            $issues[] = ['mid', 'Adegan ' . implode(', ', $missingLoc) . ' belum punya lokasi — latar bisa berubah-ubah.', $base . '/storyboard', 'Perbarui dari naskah'];
        }
        // 6. Sambungan antar adegan: pindah lokasi atau waktu tanpa penanda peralihan
        $locName = [];
        foreach ($assets['location'] ?? [] as $a) {
            $locName[(int) $a['id']] = $a['name'];
        }
        $prev = null;
        foreach ($scenes as $s) {
            if ($prev) {
                $n = (int) $s['scene_number'];
                $label = ($n - 1) . ' → ' . $n;
                $pl = (int) ($prev['location_asset_id'] ?? 0);
                $cl = (int) ($s['location_asset_id'] ?? 0);
                if ($pl && $cl && $pl !== $cl) {
                    $issues[] = ['low', 'Adegan ' . $label . ' pindah lokasi (' . ($locName[$pl] ?? '?') . ' ke ' . ($locName[$cl] ?? '?') . ') — beri transisi atau kalimat peralihan agar tidak terasa lompat.', $base . '/storyboard', 'Lihat adegan'];
                }
                $pt = self::timeOf((string) ($prev['heading'] ?? ''));
                $ct = self::timeOf((string) ($s['heading'] ?? ''));
                if ($pt && $ct && $pt !== $ct) {
                    $issues[] = ['mid', 'Adegan ' . $label . ' waktunya berubah dari ' . $pt . ' ke ' . $ct . ' — tambahkan penanda waktu (mis. "KEESOKAN HARI") atau transisi.', $base . '/storyboard', 'Lihat adegan'];
                }
            }
            $prev = $s;
        }
        usort($issues, fn($a, $b) => ['high' => 0, 'mid' => 1, 'low' => 2][$a[0]] <=> ['high' => 0, 'mid' => 1, 'low' => 2][$b[0]]);
        return $issues;
    }

    /** Aset pustaka yang belum dipasang ke proyek (untuk pasang cepat). */
    public static function attachable(int $projectId): array
    {
        $rows = Database::all('SELECT a.id, a.type, a.name, a.is_locked, a.main_image_id FROM assets a WHERE a.archived_at IS NULL AND a.id NOT IN (SELECT asset_id FROM project_assets WHERE project_id = ?) ORDER BY a.type, a.name', [$projectId]);
        $out = ['character' => [], 'location' => [], 'prop' => []];
        foreach ($rows as $r) {
            $out[$r['type']][] = $r;
        }
        return $out;
    }

    /** Waktu hari dari judul adegan (SUBUH, PAGI, SIANG, SORE/SENJA/MAGRIB, MALAM) atau dari "JAM HH.MM"; null bila tidak ada. */
    public static function timeOf(string $heading): ?string
    {
        $h = mb_strtoupper($heading);
        if (preg_match('/JAM\s*(\d{1,2})[.:](\d{2})/u', $h, $m)) {
            $hr = (int) $m[1];
            return match (true) {
                $hr < 4 => 'MALAM', $hr < 11 => 'PAGI', $hr < 15 => 'SIANG', $hr < 18 => 'SORE', $hr < 19 => 'SENJA', default => 'MALAM',
            };
        }
        foreach (['DINI HARI' => 'MALAM', 'SUBUH' => 'SUBUH', 'PAGI' => 'PAGI', 'SIANG' => 'SIANG', 'SORE' => 'SORE', 'SENJA' => 'SENJA', 'MAGRIB' => 'SENJA', 'MAGHRIB' => 'SENJA', 'MALAM' => 'MALAM'] as $k => $v) {
            if (str_contains($h, $k)) {
                return $v;
            }
        }
        return null;
    }
}
