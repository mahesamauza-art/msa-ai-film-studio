<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Catalog;

/**
 * Prompt AI Scriptwriter. Semua teks yang dihasilkan disimpan sebagai versi baru;
 * fungsi di sini tidak pernah mengubah versi yang sudah disetujui.
 */
final class ScriptWriter
{
    private const LANG = [
        'id' => 'Bahasa Indonesia',
        'en' => 'English',
        'ms' => 'Bahasa Melayu',
        'plm' => 'Bahasa Palembang / Melayu Musi (dialek lokal Musi Banyuasin, Sumatera Selatan) untuk dialog; arahan adegan tetap Bahasa Indonesia',
    ];

    private static function system(): string
    {
        return <<<TXT
Anda adalah penulis skenario dan sutradara film profesional untuk MSA AI FILM STUDIO.
Anda menulis cerita orisinal yang hangat, visual, dan mudah diproduksi dengan AI video (Google Flow / Veo),
di mana setiap klip video berdurasi sekitar 8 detik. Prinsip:
- Tulis adegan yang bisa difilmkan: jelaskan apa yang TERLIHAT dan TERDENGAR, bukan pikiran tokoh.
- Pertahankan nama, ciri, dan latar tokoh secara konsisten dari awal sampai akhir.
- Hormati budaya lokal; hindari stereotip, kekerasan berlebihan, dan konten tidak pantas untuk keluarga kecuali diminta.
- Jangan meniru karya berhak cipta, tokoh terkenal, atau merek.
- Ikuti format keluaran persis seperti yang diminta, tanpa kata pengantar atau penutup.
TXT;
    }

    private static function projectBrief(array $p): string
    {
        $lines = [
            'Judul kerja: ' . $p['title'],
            'Jenis film: ' . (Catalog::FILM_TYPES[$p['film_type']] ?? $p['film_type']),
            'Rasio: ' . $p['aspect_ratio'],
            'Target durasi total: ' . (int) $p['target_duration_sec'] . ' detik',
            'Bahasa: ' . (self::LANG[$p['language']] ?? $p['language']),
        ];
        foreach (['genre' => 'Genre', 'logline' => 'Logline', 'visual_style' => 'Gaya visual', 'synopsis' => 'Sinopsis / ide'] as $k => $label) {
            if (!empty($p[$k])) {
                $lines[] = "$label: " . $p[$k];
            }
        }
        return implode("\n", $lines);
    }

    private static function sceneHint(array $p): string
    {
        $dur = (int) $p['target_duration_sec'];
        $n = max(1, (int) round($dur / 8));
        return "Buat kira-kira $n adegan (±8 detik per adegan, boleh 5–10 detik) sehingga total mendekati $dur detik.";
    }

    /** Ide singkat → judul, logline, sinopsis, tokoh (JSON). */
    public static function idea(array $p, string $idea, string $direction): array
    {
        $prompt = "Kembangkan ide film berikut menjadi konsep cerita.\n\n"
            . "DATA PROYEK:\n" . self::projectBrief($p) . "\n\n"
            . "IDE SINGKAT DARI OWNER:\n" . $idea . "\n"
            . ($direction !== '' ? "\nARAHAN TAMBAHAN:\n$direction\n" : '')
            . "\nBerikan 3 usulan judul, satu logline (1 kalimat), sinopsis 1–2 paragraf yang sesuai durasi target, "
            . "daftar tokoh utama (nama, peran, deskripsi visual singkat yang konsisten), dan tema.";
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'title_options' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'logline' => ['type' => 'STRING'],
                'synopsis' => ['type' => 'STRING'],
                'characters' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'name' => ['type' => 'STRING'],
                    'role' => ['type' => 'STRING'],
                    'description' => ['type' => 'STRING'],
                ], 'required' => ['name', 'role', 'description']]],
                'themes' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['title_options', 'logline', 'synopsis', 'characters'],
        ];
        return Gemini::generateJson(self::system(), $prompt, [
            'schema' => $schema, 'temperature' => 0.9, 'max_tokens' => 4096,
            'project_id' => (int) $p['id'], 'purpose' => 'script_idea',
        ]);
    }

    /** Data proyek → outline adegan (teks). */
    public static function outline(array $p, string $direction): array
    {
        $prompt = "Susun OUTLINE ADEGAN untuk film berikut.\n\n"
            . "DATA PROYEK:\n" . self::projectBrief($p) . "\n"
            . ($direction !== '' ? "\nARAHAN OWNER:\n$direction\n" : '')
            . "\n" . self::sceneHint($p) . "\n\n"
            . "FORMAT KELUARAN (teks biasa, tanpa markdown tebal/miring):\n"
            . "JUDUL: ...\nLOGLINE: ...\n\nTOKOH:\n- NAMA — peran; ciri visual tetap (wajah, rambut, pakaian, usia)\n\n"
            . "LOKASI:\n- Nama lokasi — deskripsi visual tetap\n\n"
            . "ADEGAN:\nADEGAN 1 — LOKASI — WAKTU — ±8 detik\nRingkasan: apa yang terjadi\nTujuan: fungsi adegan dalam cerita\n\n"
            . "(ulangi untuk setiap adegan)\n\nTOTAL DURASI: ... detik";
        return Gemini::generate(self::system(), $prompt, [
            'temperature' => 0.8, 'max_tokens' => 8192,
            'project_id' => (int) $p['id'], 'purpose' => 'script_outline',
        ]);
    }

    /** Outline disetujui → naskah lengkap dengan dialog (teks). */
    public static function script(array $p, string $outline, string $direction): array
    {
        $prompt = "Tulis NASKAH LENGKAP dengan dialog berdasarkan OUTLINE yang sudah disetujui Owner.\n"
            . "Ikuti outline: jumlah adegan, urutan, nama tokoh, dan lokasi jangan diubah.\n\n"
            . "DATA PROYEK:\n" . self::projectBrief($p) . "\n\n"
            . "OUTLINE DISETUJUI:\n" . $outline . "\n"
            . ($direction !== '' ? "\nARAHAN OWNER:\n$direction\n" : '')
            . "\nAturan dialog: panjang dialog harus muat dalam durasi adegan (±2–3 kata per detik). "
            . "Dialog ditulis dalam bahasa proyek; arahan adegan dalam Bahasa Indonesia.\n\n"
            . "FORMAT KELUARAN (teks biasa):\n"
            . "ADEGAN 1 — EXT./INT. LOKASI — WAKTU (±8 detik)\n"
            . "[VISUAL] apa yang terlihat di layar\n"
            . "[KAMERA] sudut & gerakan kamera\n"
            . "NAMA TOKOH (emosi): \"dialog\"\n"
            . "[NARASI] teks narator (jika ada)\n"
            . "[SUARA] ambience / efek suara\n\n"
            . "(ulangi untuk setiap adegan, pisahkan dengan satu baris kosong)";
        return Gemini::generate(self::system(), $prompt, [
            'temperature' => 0.75, 'max_tokens' => 16384,
            'project_id' => (int) $p['id'], 'purpose' => 'script_full',
        ]);
    }

    /** Revisi teks sesuai instruksi Owner → teks lengkap versi baru. */
    public static function revise(array $p, string $kind, string $current, string $instruction): array
    {
        $label = $kind === 'outline' ? 'OUTLINE ADEGAN' : 'NASKAH';
        $prompt = "Revisi $label berikut sesuai instruksi Owner. Ubah HANYA bagian yang diminta; "
            . "bagian lain (termasuk dialog yang tidak disebut) harus tetap sama persis. "
            . "Kembalikan $label lengkap dalam format yang sama.\n\n"
            . "DATA PROYEK:\n" . self::projectBrief($p) . "\n\n"
            . "INSTRUKSI REVISI:\n" . $instruction . "\n\n"
            . "$label SAAT INI:\n" . $current;
        return Gemini::generate(self::system(), $prompt, [
            'temperature' => 0.4, 'max_tokens' => $kind === 'outline' ? 8192 : 16384,
            'project_id' => (int) $p['id'], 'purpose' => 'script_revise_' . $kind,
        ]);
    }
}
