<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Memecah naskah (format MSA) menjadi scene TANPA AI, sehingga dialog tersalin
 * persis huruf per huruf dan tidak memakai kuota.
 *
 * Format yang dikenali:
 *   ADEGAN 3 — INT. KAMAR RAKIT — MALAM (8 detik)
 *   [VISUAL] ...      [KAMERA] ...      [SUARA] ...      [NARASI] ...
 *   NAMA (emosi): "dialog"
 */
final class ScriptParser
{
    private const TAGS = ['VISUAL' => 'visual', 'KAMERA' => 'camera', 'SUARA' => 'sound', 'NARASI' => 'narration'];

    /** @return array<int, array{number:int, heading:string, location:string, time:string, duration:int, visual:string, camera:string, sound:string, narration:string, dialogue:array}> */
    public static function parse(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $scenes = [];
        $cur = null;
        $field = null;
        foreach (explode("\n", $text) as $raw) {
            $line = rtrim($raw);
            $trim = trim($line);
            if (preg_match('/^ADEGAN\s+(\d+)\b(.*)$/iu', $trim, $m)) {
                if ($cur) {
                    $scenes[] = self::finish($cur);
                }
                $rest = $m[2];
                $dur = preg_match('/(\d{1,3})\s*detik/iu', $rest, $dm) ? (int) $dm[1] : 8;
                $heading = trim(preg_replace('/\(?\s*±?\s*\d{1,3}\s*detik\s*\)?/iu', '', $rest), " \t—–-");
                $parts = array_values(array_filter(array_map('trim', preg_split('/\s+[—–-]\s+/u', $heading))));
                $cur = [
                    'number' => (int) $m[1],
                    'heading' => $heading,
                    'location' => trim(preg_replace('/^(INT|EXT|INT\.\/EXT|EXT\.\/INT)\.?\s*/iu', '', $parts[0] ?? '')),
                    'time' => $parts[1] ?? '',
                    'duration' => max(2, min(60, $dur)),
                    'visual' => '', 'camera' => '', 'sound' => '', 'narration' => '',
                    'dialogue' => [],
                ];
                $field = null;
                continue;
            }
            if (!$cur || $trim === '') {
                $field = $trim === '' ? null : $field;
                continue;
            }
            if (preg_match('/^\[(VISUAL|KAMERA|SUARA|NARASI)\]\s*(.*)$/iu', $trim, $m)) {
                $field = self::TAGS[strtoupper($m[1])];
                $cur[$field] = trim($cur[$field] . ' ' . $m[2]);
                continue;
            }
            // Dialog: NAMA (emosi): "isi" — isi disimpan persis apa adanya
            if (preg_match('/^([\p{Lu}][\p{Lu}\p{N} .\'\-]{0,40}?)\s*(?:\(([^)]*)\))?\s*:\s*["“](.*)["”]\s*$/u', $trim, $m)) {
                $cur['dialogue'][] = ['speaker' => trim($m[1]), 'emotion' => trim($m[2] ?? ''), 'line' => $m[3]];
                $field = null;
                continue;
            }
            if ($field) {
                $cur[$field] = trim($cur[$field] . ' ' . $trim);
            } else {
                $cur['visual'] = trim($cur['visual'] . ' ' . $trim);
            }
        }
        if ($cur) {
            $scenes[] = self::finish($cur);
        }
        usort($scenes, fn($a, $b) => $a['number'] <=> $b['number']);
        return $scenes;
    }

    private static function finish(array $s): array
    {
        return $s;
    }

    /** Judul pendek dari kalimat pertama visual. */
    public static function title(array $s): string
    {
        $first = preg_split('/(?<=[.!?])\s+/u', $s['visual'])[0] ?? '';
        $first = rtrim($first, '.');
        if (mb_strlen($first) > 70) {
            $first = rtrim(mb_substr($first, 0, 67)) . '…';
        }
        return $first !== '' ? $first : ('Adegan ' . $s['number']);
    }

    /** Kata kunci nama (untuk mencocokkan aset dengan teks scene). */
    public static function keywords(string $name): array
    {
        $stop = ['yang', 'dan', 'atau', 'dengan', 'untuk', 'dari', 'jaman', 'zaman', 'dulu', 'tua', 'lama'];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_filter($words, fn($w) => mb_strlen($w) >= 4 && !in_array($w, $stop, true)));
    }

    /** Cocokkan satu aset dengan teks scene. */
    public static function matches(string $assetName, string $haystack): bool
    {
        $h = mb_strtolower($haystack);
        if (str_contains($h, mb_strtolower(trim($assetName)))) {
            return true;
        }
        $kw = self::keywords($assetName);
        if (!$kw) {
            return false;
        }
        $hit = 0;
        foreach ($kw as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '\b/u', $h)) {
                $hit++;
            }
        }
        return $hit === count($kw) || ($hit >= 1 && count($kw) >= 2 && $hit / count($kw) >= 0.5);
    }
}
