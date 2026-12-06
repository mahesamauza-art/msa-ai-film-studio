<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Asset;
use App\Models\Scene;

/**
 * Asisten Film: ide / keluhan Owner → susunan adegan (JSON format Impor susunan).
 * Hasilnya TIDAK langsung disimpan: ditampilkan di halaman Impor agar Owner
 * membaca, mengedit dialog, lalu menekan "Terapkan susunan" sendiri.
 */
final class FilmAssistant
{
    /** Perkiraan biaya teks Gemini per permintaan (Rp), dibulatkan ke atas. */
    public static function estimateIdr(): int
    {
        // gemini-2.5-flash ± $0,30/1 jt token masuk, $2,50/1 jt token keluar (termasuk "berpikir").
        $usd = 15000 * 0.30 / 1e6 + 20000 * 2.50 / 1e6;
        return (int) (ceil($usd * Gemini::usdRate() / 100) * 100);
    }

    private static function system(): string
    {
        return <<<TXT
Anda adalah sutradara dan penata adegan untuk MSA AI FILM STUDIO. Tugas Anda menyusun ADEGAN
untuk film pendek yang dibuat dengan AI: setiap adegan = SATU gambar diam (frame awal) lalu dijadikan
video ±8 detik di Google Flow (Veo). Patuhi aturan berikut dengan ketat:

GAMBAR (kolom "visual"):
- Satu gambar tunggal, satu momen, bukan komik/panel. Setiap tokoh muncul SATU kali.
- Sebut tempat & waktu di kalimat pertama. Tulis apa yang TERLIHAT: pose, posisi tangan kanan/kiri, benda yang digenggam, ekspresi.
- Setiap kali tokoh tetap muncul, tulis ulang ciri tetapnya persis seperti di DATA ADEGAN SAAT INI
  (pakaian, aksesori, kebiasaan seperti rokok/topi) — jangan dihilangkan, jangan diubah.
- Jumlah benda harus jelas (mis. "satu-satunya ikan"); jangan ada benda kembar yang tidak diminta.
- Jangan ada logo/merek dagang nyata atau tokoh terkenal.

AKSI (kolom "action") untuk video:
- Mulai dari pose di gambar. Paling banyak 2–3 gerakan wajar untuk ±8 detik.
- Bila benda berpindah (direbut, diletakkan, diambil) atau hewan/benda di latar harus bergerak
  (burung terbang, tawon beterbangan), TULIS JELAS di aksi — kalau tidak, AI video membuatnya diam.

DIALOG (kolom "dialogue"):
- Format persis: NAMA (emosi): "kalimat". Beberapa baris dipisah baris baru.
- Muat dalam durasi: ±2–3 kata per detik (8 detik ≈ maks 20 kata).
- Tulis kata lengkap untuk diucapkan (tulis "maaf", bukan "mf"; jangan singkatan chat).
- Kalimat yang ditulis Owner dalam tanda kutip dipakai apa adanya (hanya singkatan chat yang dipanjangkan).

LAIN-LAIN:
- "assets" hanya boleh berisi nama dari DAFTAR ASET (tulis persis). Masukkan semua aset yang terlihat.
- "comment_user"/"comment_text" = komentar penonton ASLI yang diberikan Owner (nama disingkat sopan, mis. "Bu Ainun").
  JANGAN mengarang komentar atau nama netizen; bila Owner tidak memberi komentar, kosongkan.
  "comment_until" = detik komentar hilang (mis. 5).
- Bahasa arahan: Bahasa Indonesia. Dialog: bahasa/logat proyek.
- Keluarkan HANYA JSON sesuai skema, tanpa kata pengantar.
TXT;
    }

    private static function assetList(array $assets): string
    {
        $lines = [];
        $label = ['character' => 'karakter', 'location' => 'lokasi', 'prop' => 'properti'];
        foreach ($assets as $type => $list) {
            foreach ($list as $a) {
                $lines[] = '- ' . $a['name'] . ' [' . $label[$type] . ($a['is_locked'] ? ', terkunci' : '') . ']: '
                    . Asset::clip((string) $a['summary'], 220);
            }
        }
        return $lines ? implode("\n", $lines) : '(belum ada aset)';
    }

    private static function sceneList(array $scenes, array $only = []): string
    {
        $out = [];
        foreach ($scenes as $s) {
            $n = (int) $s['scene_number'];
            if ($only && !in_array($n, $only, true)) {
                continue;
            }
            $names = array_map(fn($a) => $a['name'], array_merge(...array_values(Scene::assets($s))));
            $out[] = "ADEGAN $n — " . $s['title'] . ' (' . (int) $s['duration_sec'] . " dtk)\n"
                . 'heading: ' . ($s['heading'] ?? '') . "\n"
                . 'aset: ' . implode(', ', $names) . "\n"
                . 'visual: ' . ($s['visual_description'] ?? '') . "\n"
                . 'aksi: ' . ($s['character_action'] ?? '') . "\n"
                . 'kamera: ' . ($s['camera'] ?? '') . "\n"
                . "dialog:\n" . Scene::dialogueText(json_decode((string) $s['dialogue'], true) ?: []) . "\n"
                . (($s['comment_text'] ?? '') !== '' ? 'komentar: @' . $s['comment_user'] . ' "' . $s['comment_text'] . "\"\n" : '');
        }
        return $out ? implode("\n", $out) : '(belum ada adegan)';
    }

    /**
     * Satu kotak teks: asisten menentukan sendiri adegan mana yang diubah / ditambah.
     * @return array{json:string, notes:string, model:string, items:array}
     * @throws GeminiException
     */
    public static function draft(array $p, string $request): array
    {
        $pid = (int) $p['id'];
        $assets = Asset::forProject($pid);
        $scenes = Scene::forProject($pid);
        $count = count($scenes);
        $task = $count
            ? "Film ini sudah punya $count adegan (nomor 1..$count). Tentukan sendiri dari permintaan Owner:\n"
                . "- Bila Owner mengeluhkan / ingin mengubah adegan tertentu: kembalikan HANYA adegan itu dengan \"scene\" = nomornya. "
                . "Ubah hanya yang perlu; bagian lain (termasuk dialog yang tidak dikeluhkan) tetap sama persis.\n"
                . "- Bila Owner ingin menambah adegan: item baru diberi \"new\": true (tanpa \"scene\"), menyambung cerita.\n"
                . "- Bila Owner minta film/cerita baru atau susun ulang semua: isi adegan 1..$count dengan \"scene\" = nomornya, "
                . "kelebihannya diberi \"new\": true.\n"
                . "Bila Owner menyebut adegan dengan isi/judulnya (bukan nomor), cocokkan dengan DATA ADEGAN SAAT INI."
            : 'Film ini belum punya adegan. BUAT film dari ide Owner; setiap item diberi "new": true.';
        $dur = (int) ($p['target_duration_sec'] ?? 60);
        $prompt = "DATA PROYEK:\nJudul: {$p['title']}\nRasio: {$p['aspect_ratio']}\nTarget durasi: $dur detik\n"
            . 'Bahasa dialog: ' . (($p['language'] ?? '') === 'plm' ? 'Palembang / Melayu Musi (boleh campur Indonesia sehari-hari)' : ($p['language'] ?? 'id')) . "\n"
            . (!empty($p['visual_style']) ? 'Gaya visual: ' . $p['visual_style'] . "\n" : '')
            . "\nDAFTAR ASET (nama persis):\n" . self::assetList($assets) . "\n\n"
            . "DATA ADEGAN SAAT INI:\n" . self::sceneList($scenes) . "\n\n"
            . "TUGAS:\n$task\n\nPERMINTAAN OWNER:\n" . $request . "\n\n"
            . 'Isi "notes" dengan 1–3 kalimat Bahasa Indonesia sederhana: apa yang Anda ubah/buat dan aset apa yang sebaiknya ditambah Owner bila belum ada.';

        $str = ['type' => 'STRING'];
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'notes' => $str,
                'scenes' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'scene' => ['type' => 'INTEGER'], 'new' => ['type' => 'BOOLEAN'],
                    'title' => $str, 'heading' => $str, 'duration' => ['type' => 'INTEGER'], 'location' => $str,
                    'assets' => ['type' => 'ARRAY', 'items' => $str],
                    'visual' => $str, 'action' => $str, 'camera' => $str, 'mood' => $str, 'sound' => $str, 'dialogue' => $str,
                    'comment_user' => $str, 'comment_text' => $str, 'comment_until' => ['type' => 'NUMBER'],
                ], 'required' => ['title', 'heading', 'duration', 'assets', 'visual', 'action', 'camera', 'dialogue']]],
            ],
            'required' => ['notes', 'scenes'],
        ];
        $r = Gemini::generateJson(self::system(), $prompt, [
            'schema' => $schema, 'temperature' => 0.7, 'max_tokens' => 16384, 'thinking_budget' => 2048,
            'project_id' => $pid, 'purpose' => 'film_assistant',
        ]);
        $items = [];
        foreach ((array) ($r['data']['scenes'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $n = (int) ($it['scene'] ?? 0);
            if (!empty($it['new']) || $n < 1 || $n > $count) {
                unset($it['scene']);
                $it['new'] = true;
            } else {
                unset($it['new']);
            }
            $items[] = array_filter($it, fn($v) => $v !== '' && $v !== null && $v !== []);
        }
        if (!$items) {
            throw new GeminiException('Asisten tidak menghasilkan adegan. Tulis permintaan lebih jelas lalu coba lagi.');
        }
        return [
            'json' => json_encode(['scenes' => $items], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'notes' => trim((string) ($r['data']['notes'] ?? '')),
            'model' => $r['model'],
            'items' => $items,
        ];
    }
}
