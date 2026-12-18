<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Catalog;
use App\Core\Database;
use App\Models\Asset;

/**
 * Menyusun prompt gambar & video per scene secara deterministik (tanpa AI):
 * data scene + deskripsi tetap aset (disalin apa adanya dari Character/Location/Prop Studio).
 */
final class ScenePrompt
{
    private static function style(array $p): string
    {
        $type = Catalog::FILM_TYPES[$p['film_type']] ?? $p['film_type'];
        return trim($type . '. ' . ($p['visual_style'] ? rtrim($p['visual_style'], '.') . '.' : ''));
    }

    /** Mode ringkas: dipakai saat mengirim ke AI (penyedia gambar menolak prompt yang terlalu panjang). */
    private static bool $compact = true; // selalu ringkas: prompt panjang ditolak penyedia AI & Flow

    public static function compact(callable $fn): string
    {
        return (string) $fn();
    }

    /** Keadaan langit di jendela dari judul adegan (JAM HH.MM / kata waktu). */
    public static function skyLine(string $heading, string $visual = ''): string
    {
        $h = mb_strtoupper($heading);
        $v = mb_strtolower($visual);
        $noMoon = (bool) preg_match('/tanpa bulan|mendung|hujan|badai|kilat|petir|guntur/u', $v);
        $hour = null;
        if (preg_match('/JAM\s*(\d{1,2})[.:](\d{2})/u', $h, $m)) {
            $hour = (int) $m[1] + ((int) $m[2]) / 60;
        }
        $sky = match (true) {
            $hour !== null && $hour >= 4 && $hour < 5.4, $hour === null && str_contains($h, 'SUBUH') => 'fajar subuh: langit biru tua keunguan dengan semburat jingga tipis di cakrawala, bulan memudar, lampu rumah seberang masih menyala',
            $hour !== null && $hour >= 5.4 && $hour < 9, $hour === null && str_contains($h, 'PAGI') => 'pagi: langit terang kekuningan, sinar matahari pagi masuk dari jendela',
            $hour !== null && $hour >= 9 && $hour < 16, $hour === null && str_contains($h, 'SIANG') => 'siang terang',
            $hour === null && (str_contains($h, 'MAGRIB') || str_contains($h, 'MAGHRIB')) => 'menjelang malam (magrib): langit biru tua keunguan dengan sisa jingga tipis di cakrawala, sekitar mulai gelap, lampu di rakit BELUM menyala, hanya lampu rumah seberang yang menyala satu-dua',
            $hour === null && str_contains($h, 'SENJA') => 'senja: matahari terbenam di cakrawala, langit jingga-merah muda keunguan, cahaya hangat meredup, bayangan panjang',
            $hour !== null && $hour >= 16 && $hour < 18.5, $hour === null && str_contains($h, 'SORE') => 'sore: langit jingga keemasan',
            $hour !== null, str_contains($h, 'MALAM'), str_contains($h, 'DINI HARI') => $noMoon
                ? 'malam gelap: langit mendung gelap TANPA bulan dan tanpa bintang, lampu rumah seberang menyala redup'
                : 'malam gelap: langit biru gelap, bulan, lampu rumah seberang menyala',
            default => '',
        };
        return $sky === '' ? '' : 'Waktu & langit (juga yang terlihat di jendela/pintu): ' . $sky . '.';
    }

    /** Kalimat sambungan: adegan ini melanjutkan adegan sebelumnya (lokasi & waktu hari dari data, tanpa AI). */
    public static function continuityLine(array $p, array $s): string
    {
        $num = (int) ($s['scene_number'] ?? 0);
        if (empty($p['id']) || $num <= 1) {
            return '';
        }
        $prev = Database::one('SELECT * FROM scenes WHERE project_id = ? AND scene_number < ? ORDER BY scene_number DESC LIMIT 1', [(int) $p['id'], $num]);
        if (!$prev) {
            return '';
        }
        $out = 'Sambungan: adegan ini melanjutkan adegan ' . (int) $prev['scene_number'] . ' tanpa putus.';
        $pl = (int) ($prev['location_asset_id'] ?? 0);
        if ($pl && $pl === (int) ($s['location_asset_id'] ?? 0)) {
            $out .= ' Lokasi sama dengan adegan sebelumnya.';
        }
        $pt = ProjectGuide::timeOf((string) ($prev['heading'] ?? ''));
        $ct = ProjectGuide::timeOf((string) ($s['heading'] ?? ''));
        if ($pt && $ct && $pt === $ct) {
            $out .= ' Waktu hari tetap ' . $ct . ', cahaya dan warna langit sama dengan adegan sebelumnya.';
        } elseif ($pt && $ct) {
            $out .= ' Waktu hari berubah dari ' . $pt . ' ke ' . $ct . '.';
        }
        return $out;
    }

    /** Prompt ini buatan otomatis (boleh disusun ulang), bukan tulisan tangan Owner? */
    public static function isAuto(string $prompt, string $kind): bool
    {
        $prompt = ltrim($prompt);
        return $prompt === '' || str_starts_with($prompt, $kind === 'image' ? 'Gambar diam (still frame)' : 'Video ');
    }

    /** Kalimat-kalimat "Yang terlihat" dipecah per kalimat. */
    private static function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?;])\s+/u', trim($text)) ?: [];
        return array_values(array_filter(array_map('trim', $parts), fn($x) => $x !== ''));
    }

    /** Posisi pertama nama tokoh di teks (untuk urutan: yang beraksi lebih dulu). */
    private static function firstPos(string $name, string $text): int
    {
        $pos = mb_stripos($text, trim($name));
        return $pos === false ? PHP_INT_MAX : $pos;
    }

    /** Posisi pertama karakter disebut, lewat nama lengkap ATAU panggilannya (mis. "Mikwo" untuk "Mikwo baju 3second"). */
    private static function charPos(array $a, array $chars, string $text): int
    {
        $best = PHP_INT_MAX;
        foreach (Asset::aliasesOf($a, $chars) as $n) {
            $best = min($best, self::firstPos($n, $text));
        }
        return $best;
    }

    /** Karakter diurutkan: yang paling awal disebut di "Yang terlihat" lebih dulu. */
    public static function orderCast(array $chars, string $visual): array
    {
        $all = $chars;
        usort($chars, fn($a, $b) => self::charPos($a, $all, $visual) <=> self::charPos($b, $all, $visual));
        return $chars;
    }

    /** Ciri visual singkat seorang tokoh (untuk membedakan tokoh; tanpa "peran"/"sifat"). */
    public static function castTag(array $a): string
    {
        $sum = trim((string) $a['summary']);
        if ($sum === '') {
            $sum = trim(($a['attr']['visual_age'] ?? '') . ' ' . ($a['attr']['outfit'] ?? ''));
        }
        return Asset::clip(rtrim($sum, '. '), 120);
    }

    /**
     * PEMERAN & AKSI: siapa melakukan apa. Mencegah AI menukar aksi antar tokoh
     * (mis. Cucung yang memegang HP padahal naskah: Mikwo).
     */
    public static function castBlock(array $s, array $chars): string
    {
        if (!$chars) {
            return '';
        }
        $visual = trim((string) $s['visual_description']);
        $sent = self::sentences($visual);
        $dlg = json_decode((string) ($s['dialogue'] ?? ''), true) ?: [];
        $speakers = array_map(fn($d) => mb_strtolower((string) ($d['speaker'] ?? '')), $dlg);
        // Setiap kalimat milik tokoh yang PERTAMA disebut di kalimat itu (pelaku), mis.
        // "Tangan Mikwo ... sambil melirik Cucung" → aksi Mikwo, bukan Cucung.
        $own = [];
        foreach ($sent as $x) {
            $best = null;
            $bestPos = PHP_INT_MAX;
            foreach ($chars as $a) {
                $pos = self::charPos($a, $chars, $x);
                if ($pos < $bestPos) {
                    $bestPos = $pos;
                    $best = (int) $a['id'];
                }
            }
            if ($best !== null) {
                $own[$best][] = $x;
            }
        }
        $out = ['PEMERAN & AKSI (wajib diikuti, jangan ditukar):'];
        foreach (self::orderCast($chars, $visual) as $a) {
            $name = mb_strtoupper($a['name']);
            $mine = $own[(int) $a['id']] ?? [];
            $note = trim((string) ($a['always_note'] ?? ''));
            $act = $mine ? implode(' ', $mine) : (array_intersect(array_map('mb_strtolower', Asset::aliasesOf($a, $chars)), $speakers) ? 'sedang berbicara.' : ($note !== '' ? rtrim($note, '. ') . '.' : 'tidak melakukan aksi; tetap diam di posisinya.'));
            $out[] = '- ' . $name . ' = ' . self::castTag($a) . '. Yang dilakukan ' . $name . ': ' . Asset::clip($act, 420);
        }
        if (count($chars) > 1) {
            $names = implode(', ', array_map(fn($a) => mb_strtoupper($a['name']), $chars));
            $out[] = 'Setiap aksi hanya dilakukan oleh tokoh yang namanya disebut pada aksi itu. Jangan menukar aksi, pose, ekspresi, atau benda yang dipegang antar tokoh (' . $names . ').';
        }
        return implode("\n", $out);
    }

    /** Aturan properti: tiap benda satu, di fungsi & posisi aslinya. */
    public static function propRules(array $props): string
    {
        if (!$props) {
            return '';
        }
        $fn = array_map(fn($a) => mb_strtoupper($a['name']) . ' tetap sebagai ' . (mb_strtolower(trim((string) ($a['attr']['category'] ?? ''))) ?: 'benda itu sendiri')
            . (trim((string) ($a['always_note'] ?? '')) !== '' ? ' (' . rtrim(trim($a['always_note']), '. ') . ')' : ''), $props);
        return 'ATURAN PROPERTI: setiap properti muncul paling banyak SATU kali, dengan bentuk, warna, fungsi, dan posisi aslinya — tidak boleh dipakai sebagai benda lain (mis. tikar tetap alas lantai, bukan selimut atau sprei; lampu gantung tetap tergantung, tidak digandakan). '
            . implode('; ', $fn) . '. Benda yang tidak ada di daftar ini digambar sederhana dan berbeda dari properti di atas.';
    }

    private static function assetBlock(array $assets): string
    {
        $out = [];
        $limits = ['character' => [120, 480], 'location' => [110, 320], 'prop' => [70, 170]];
        foreach (['character' => 'KARAKTER TETAP', 'location' => 'LOKASI TETAP', 'prop' => 'PROPERTI TETAP'] as $t => $label) {
            if (!$assets[$t]) {
                continue;
            }
            $list = $assets[$t];
            if (self::$compact && $t === 'prop') {
                $list = self::dedupe($list);
            }
            $out[] = $label . ':';
            foreach ($list as $a) {
                $out[] = '- ' . (self::$compact ? Asset::promptBlock($a, $limits[$t][0], $limits[$t][1], true) : Asset::promptBlock($a, 0, 0, true));
            }
        }
        return implode("\n", $out);
    }

    /** Buang properti kembar (mis. "HP merah marun" & "HP modern warna merah marun"). */
    private static function dedupe(array $list): array
    {
        $norm = fn($n) => array_values(array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($n)), fn($w) => mb_strlen($w) > 2));
        $keep = [];
        foreach ($list as $a) {
            $w = $norm($a['name']);
            foreach ($keep as $k) {
                $kw = $norm($k['name']);
                if ($w && $kw && (!array_diff($w, $kw) || !array_diff($kw, $w))) {
                    continue 2;
                }
            }
            $keep[] = $a;
        }
        return $keep;
    }

    private static function lockedNote(array $assets): string
    {
        $locked = [];
        foreach ($assets as $list) {
            foreach ($list as $a) {
                if ($a['is_locked']) {
                    $locked[] = $a['name'];
                }
            }
        }
        return $locked ? 'Desain ' . implode(', ', $locked) . ' sudah final: jangan ubah wajah, rambut, pakaian, bentuk, warna, atau ciri khasnya.' : '';
    }

    public static function image(array $p, array $s, array $assets): string
    {
        $assets['character'] = self::orderCast($assets['character'] ?? [], (string) $s['visual_description']);
        if (!empty($assets['prop'])) {
            $assets['prop'] = self::dedupe($assets['prop']);
        }
        $lines = [
            'Gambar diam (still frame) untuk film. Gaya: ' . self::style($p) . ' Rasio ' . $p['aspect_ratio'] . '.',
            '',
            'ADEGAN ' . (int) $s['scene_number'] . ' — ' . ($s['heading'] ?: $s['title']),
            'Yang terlihat: ' . trim((string) $s['visual_description']),
        ];
        $cast = self::castBlock($s, $assets['character'] ?? []);
        if ($cast !== '') {
            $lines[] = $cast;
        }
        $body = MotionCheck::promptBlock($s, $assets, 'image');
        if ($body !== '') {
            $lines[] = $body;
        }
        $sky = self::skyLine((string) ($s['heading'] ?? ''), (string) ($s['visual'] ?? $s['visual_description'] ?? ''));
        if ($sky !== '') {
            $lines[] = $sky;
        }
        $cont = self::continuityLine($p, $s);
        if ($cont !== '') {
            $lines[] = $cont;
        }
        $rules = self::propRules($assets['prop'] ?? []);
        if ($rules !== '') {
            $lines[] = $rules;
        }
        if ($s['camera']) {
            $lines[] = 'Komposisi/kamera: ' . $s['camera'];
        }
        if ($s['mood']) {
            $lines[] = 'Suasana: ' . $s['mood'];
        }
        $block = self::assetBlock($assets);
        if ($block !== '') {
            $lines[] = '';
            $lines[] = $block;
        }
        $lines[] = '';
        $lines[] = trim(self::lockedNote($assets) . ' Jangan menambah tulisan baru, subtitle, atau watermark; tulisan yang memang ada di foto referensi (mis. baliho, kaus) dipertahankan apa adanya. Gambar penuh sampai tepi kanvas (full bleed): tanpa bingkai, tanpa border atau margin putih, tanpa panel komik.');
        return implode("\n", $lines);
    }

    public static function video(array $p, array $s, array $assets): string
    {
        $assets['character'] = self::orderCast($assets['character'] ?? [], (string) $s['visual_description']);
        if (!empty($assets['prop'])) {
            $assets['prop'] = self::dedupe($assets['prop']);
        }
        $lines = [
            'Video ' . (int) $s['duration_sec'] . ' detik, rasio ' . $p['aspect_ratio'] . '. Gaya: ' . self::style($p),
            'Gunakan gambar referensi ADEGAN ' . (int) $s['scene_number'] . ' sebagai frame awal; pertahankan tampilan tokoh, ruangan, dan properti persis sama.',
            '',
            'Aksi: ' . trim((string) ($s['character_action'] ?: $s['visual_description'])),
        ];
        $cast = self::castBlock($s, $assets['character'] ?? []);
        if ($cast !== '') {
            $lines[] = $cast;
        }
        // Aset TETAP (lokasi & properti) ditaruh di awal, agar tidak terpotong saat prompt melebihi batas panjang (fit() memotong bagian belakang)
        $block = self::assetBlock($assets);
        if ($block !== '') {
            $lines[] = '';
            $lines[] = $block;
        }
        $body = MotionCheck::promptBlock($s, $assets, 'video');
        if ($body !== '') {
            $lines[] = $body;
        }
        $sky = self::skyLine((string) ($s['heading'] ?? ''), (string) ($s['visual'] ?? $s['visual_description'] ?? ''));
        if ($sky !== '') {
            $lines[] = $sky;
        }
        $cont = self::continuityLine($p, $s);
        if ($cont !== '') {
            $lines[] = $cont;
        }
        $rules = self::propRules($assets['prop'] ?? []);
        if ($rules !== '') {
            $lines[] = $rules;
        }
        if ($s['camera']) {
            $lines[] = 'Gerakan kamera: ' . $s['camera'];
        }
        if ($s['mood']) {
            $lines[] = 'Suasana: ' . $s['mood'];
        }
        $dlg = json_decode((string) $s['dialogue'], true) ?: [];
        if ($dlg) {
            $lines[] = '';
            $lines[] = 'Dialog (ucapkan PERSIS kata per kata, logat ' . (($p['language'] ?? '') === 'plm' ? 'Melayu Musi Banyuasin (Bayung Lencir), akhiran kata dibaca -e seperti tertulis: ape, kite, juge, ye — bukan -o gaya Palembang' : 'sesuai bahasa proyek') . '):';
            $onScreen = array_map(fn($k) => mb_strtolower((string) $k), array_keys(Asset::aliasMap($assets['character'] ?? [])));
            $off = [];
            foreach ($dlg as $d) {
                $lines[] = $d['speaker'] . ($d['emotion'] !== '' ? ' (' . $d['emotion'] . ')' : '') . ': "' . $d['line'] . '"';
                if (!in_array(mb_strtolower($d['speaker']), $onScreen, true)) {
                    $off[$d['speaker']] = true;
                }
            }
            if ($off) {
                $lines[] = 'SUARA DARI BALIK KAMERA: ' . implode(', ', array_keys($off)) . ' TIDAK terlihat di layar (sudut pandang kamera HP / POV) — hanya suaranya yang terdengar; jangan menggambar tokoh ini atau mulut yang berbicara.';
            }
        }
        if ($s['narration']) {
            $lines[] = 'Narasi: "' . $s['narration'] . '"';
        }
        if ($s['sound']) {
            $lines[] = 'Suara latar: ' . $s['sound'];
        }
        $lines[] = '';
        $lines[] = trim(self::lockedNote($assets) . ' Tanpa subtitle dan tanpa teks di layar.');
        return implode("\n", $lines);
    }
}
