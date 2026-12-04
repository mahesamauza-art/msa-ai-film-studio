<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Catalog;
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

    private static function assetBlock(array $assets): string
    {
        $out = [];
        $limits = ['character' => [160, 650], 'location' => [120, 380], 'prop' => [80, 200]];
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
                $out[] = '- ' . (self::$compact ? Asset::promptBlock($a, $limits[$t][0], $limits[$t][1]) : Asset::promptBlock($a));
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
        $lines = [
            'Gambar diam (still frame) untuk film. Gaya: ' . self::style($p) . ' Rasio ' . $p['aspect_ratio'] . '.',
            '',
            'ADEGAN ' . (int) $s['scene_number'] . ' — ' . ($s['heading'] ?: $s['title']),
            'Yang terlihat: ' . trim((string) $s['visual_description']),
        ];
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
        $lines[] = trim(self::lockedNote($assets) . ' Tanpa teks, tanpa subtitle, tanpa watermark.');
        return implode("\n", $lines);
    }

    public static function video(array $p, array $s, array $assets): string
    {
        $lines = [
            'Video ' . (int) $s['duration_sec'] . ' detik, rasio ' . $p['aspect_ratio'] . '. Gaya: ' . self::style($p),
            'Gunakan gambar referensi ADEGAN ' . (int) $s['scene_number'] . ' sebagai frame awal; pertahankan tampilan tokoh, ruangan, dan properti persis sama.',
            '',
            'Aksi: ' . trim((string) ($s['character_action'] ?: $s['visual_description'])),
        ];
        if ($s['camera']) {
            $lines[] = 'Gerakan kamera: ' . $s['camera'];
        }
        if ($s['mood']) {
            $lines[] = 'Suasana: ' . $s['mood'];
        }
        $dlg = json_decode((string) $s['dialogue'], true) ?: [];
        if ($dlg) {
            $lines[] = '';
            $lines[] = 'Dialog (ucapkan PERSIS kata per kata, logat ' . (($p['language'] ?? '') === 'plm' ? 'Melayu Musi / Palembang' : 'sesuai bahasa proyek') . '):';
            foreach ($dlg as $d) {
                $lines[] = $d['speaker'] . ($d['emotion'] !== '' ? ' (' . $d['emotion'] . ')' : '') . ': "' . $d['line'] . '"';
            }
        }
        if ($s['narration']) {
            $lines[] = 'Narasi: "' . $s['narration'] . '"';
        }
        if ($s['sound']) {
            $lines[] = 'Suara latar: ' . $s['sound'];
        }
        $block = self::assetBlock($assets);
        if ($block !== '') {
            $lines[] = '';
            $lines[] = $block;
        }
        $lines[] = '';
        $lines[] = trim(self::lockedNote($assets) . ' Tanpa subtitle dan tanpa teks di layar.');
        return implode("\n", $lines);
    }
}
