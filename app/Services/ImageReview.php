<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Pemeriksa Gambar AI — Gemini (model teks, bisa melihat gambar) memeriksa gambar adegan
 * SEBELUM video dibuat: jari, benda benar-benar digenggam, pembagian tangan, aksi tangan
 * yang tidak diminta (mis. membuka tutup panci), properti dobel, cacat wajah/tubuh.
 * Satu kali cek ±Rp puluhan (ditagih ke akun Gemini) — jauh lebih murah dari video gagal.
 */
final class ImageReview
{
    /** Tarif Gemini 2.5 Flash (ai.google.dev/pricing): USD per 1 juta token. */
    private const USD_IN = 0.30;
    private const USD_OUT = 2.50;
    private const EST_IN = 11500;  // gambar adegan + s.d. 6 gambar referensi + teks
    private const EST_OUT = 1500;  // jawaban + "berpikir" (dibatasi)

    public static function estimateIdr(): int
    {
        $usd = (self::EST_IN * self::USD_IN + self::EST_OUT * self::USD_OUT) / 1e6;
        return (int) (ceil($usd * Gemini::usdRate() / 10) * 10);
    }

    /** Hasil pemeriksaan gambar yang sedang dipakai adegan (null bila belum diperiksa). */
    public static function current(array $scene): ?array
    {
        if (empty($scene['image_id'])) {
            return null;
        }
        $r = Database::one('SELECT review_status, review_notes, review_cost_idr, reviewed_at FROM scene_images WHERE id = ? AND scene_id = ?', [$scene['image_id'], $scene['id']]);
        if (!$r || $r['review_status'] === null) {
            return null;
        }
        $notes = json_decode((string) $r['review_notes'], true) ?: [];
        return ['status' => $r['review_status'], 'issues' => $notes['issues'] ?? [], 'summary' => $notes['summary'] ?? '',
            'cost' => (int) $r['review_cost_idr'], 'at' => $r['reviewed_at']];
    }

    /** Peringatan untuk halaman konfirmasi video (kosong bila gambar lolos). */
    public static function videoWarnings(array $scene): array
    {
        $r = self::current($scene);
        if ($r === null) {
            return ['Gambar adegan ini belum diperiksa Pemeriksa Gambar AI (±Rp ' . number_format(self::estimateIdr(), 0, ',', '.') . '). Video mengikuti gambar — periksa dulu di halaman adegan agar tidak membayar video dari gambar yang cacat.'];
        }
        if ($r['status'] !== 'ok') {
            $out = [];
            foreach ($r['issues'] as $i) {
                $out[] = 'Pemeriksa Gambar AI: ' . $i;
            }
            return $out ?: ['Pemeriksa Gambar AI menandai gambar ini bermasalah.'];
        }
        return [];
    }

    /** @throws GeminiException */
    public static function run(array $project, array $scene): array
    {
        $img = AiProduction::sceneImagePath($project, $scene);
        if (!$img) {
            throw new GeminiException('Adegan ini belum punya gambar.');
        }
        [$path, $mime] = $img;
        // Referensi: master ruangan (gambar adegan lain di lokasi sama) + foto utama tokoh/lokasi/properti
        $legend = [];
        $refs = AiProduction::localRefs($scene + ['project_id' => $project['id']], $legend);
        $assets = AiProduction::aiAssets($scene);
        $mc = MotionCheck::check($scene, $assets, 'image');

        $plan = [];
        foreach ($mc['hands'] as $who => $h) {
            $plan[] = "- $who: tangan kanan " . ($h['kanan'] ?? ($h['fixed_kanan'] ?? 'bebas')) . ', tangan kiri ' . ($h['kiri'] ?? ($h['fixed_kiri'] ?? 'bebas'));
        }
        $chars = array_map(fn($c) => '- ' . $c['name'] . ': ' . $c['summary'], $assets['character'] ?? []);
        $props = array_map(fn($p) => '- ' . $p['name'], $assets['prop'] ?? []);
        $text = mb_strtolower(($scene['visual_description'] ?? '') . ' ' . ($scene['character_action'] ?? ''));
        $lidOk = (bool) preg_match('/\b(membuka|menutup|menyingkap|mengangkat)\s+(\S+\s+){0,2}tutup/u', $text);

        $prompt = "GAMBAR TERAKHIR yang terlampir adalah gambar adegan yang diperiksa (frame awal video kartun)."
            . ($refs ? " Gambar sebelumnya adalah REFERENSI yang sudah final:\n" . implode("\n", $legend) : '') . "\n\n"
            . "ISI ADEGAN (yang seharusnya terlihat):\n" . trim((string) $scene['visual_description']) . "\n\n"
            . "TOKOH:\n" . implode("\n", $chars ?: ['- (tidak ada)']) . "\n\n"
            . "PROPERTI YANG BOLEH ADA (masing-masing paling banyak satu):\n" . implode("\n", $props ?: ['- (tidak ada)']) . "\n\n"
            . "RENCANA PEMBAGIAN TANGAN:\n" . implode("\n", $plan ?: ['- (tidak ada benda yang dipegang)']) . "\n\n"
            . "DAFTAR PERIKSA (laporkan HANYA yang benar-benar salah dan terlihat jelas):\n"
            . "1. Jumlah jari tiap tangan tidak lima, jari menyatu/bengkok aneh, atau ada tangan/lengan tambahan atau hilang.\n"
            . "2. Benda yang seharusnya dipegang tidak benar-benar digenggam: melayang, menembus tangan, atau menempel tanpa jari melingkar.\n"
            . "3. Pembagian tangan tidak sesuai rencana, atau satu tangan memegang dua benda.\n"
            . "4. Tangan melakukan aksi yang tidak disebut di isi adegan.\n"
            . ($lidOk ? '' : "5. Tutup panci/periuk terbuka atau sedang diangkat padahal adegan tidak memintanya.\n")
            . "6. Properti muncul lebih dari satu kali, atau ada benda/hewan menonjol yang tidak disebut.\n"
            . "7. Wajah/tubuh cacat (mata, mulut, leher, kaki melayang atau menembus lantai).\n"
            . "8. Ada teks, subtitle, atau watermark (papan nama yang disebut di adegan boleh).\n"
            . ($refs ? "9. LATAR BELAKANG tidak konsisten dengan referensi lokasi / master latar: warna atau bentuk rumah rakit, atap, dinding, jendela, desa seberang sungai, papan nama, atau pohon berubah (beda waktu, langit, pencahayaan, atau sudut kamera BUKAN masalah).\n"
                . "10. Tokoh tidak sama dengan referensi karakter (wajah, rambut, pakaian, warna HP/properti berubah).\n" : '')
            . "Bila semuanya wajar, verdict = \"ok\" dan issues kosong. Tulis issues dalam bahasa Indonesia singkat, sebut tangan/benda yang salah.";

        $schema = ['type' => 'OBJECT', 'properties' => [
            'verdict' => ['type' => 'STRING', 'enum' => ['ok', 'warn']],
            'issues' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            'summary' => ['type' => 'STRING'],
        ], 'required' => ['verdict', 'issues', 'summary']];

        $r = Gemini::generate(
            'Kamu pemeriksa mutu (QC) gambar animasi yang teliti dan jujur. Nilai hanya yang terlihat di gambar. Jangan mengarang masalah; jangan melewatkan cacat tangan yang jelas.',
            $prompt,
            ['json' => true, 'schema' => $schema, 'temperature' => 0.1, 'max_tokens' => 2048, 'thinking_budget' => 1024,
             'images' => array_merge($refs, [[$mime, $path]]), 'project_id' => (int) $project['id'], 'purpose' => 'image_review']
        );
        $data = json_decode((string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', $r['text']), true);
        if (!is_array($data) || !isset($data['verdict'])) {
            throw new GeminiException('Jawaban pemeriksa bukan JSON yang valid. Coba lagi.');
        }
        $issues = array_values(array_filter(array_map('strval', (array) ($data['issues'] ?? [])), fn($x) => trim($x) !== ''));
        $status = ($data['verdict'] === 'ok' && !$issues) ? 'ok' : 'warn';
        $u = $r['usage'];
        $cost = (int) ceil((($u['input'] ?? 0) * self::USD_IN + (($u['output'] ?? 0) + ($u['thoughts'] ?? 0)) * self::USD_OUT) / 1e6 * Gemini::usdRate());
        Database::update('scene_images', [
            'review_status' => $status,
            'review_notes' => json_encode(['issues' => $issues, 'summary' => (string) ($data['summary'] ?? ''), 'model' => $r['model']], JSON_UNESCAPED_UNICODE),
            'review_cost_idr' => max(1, $cost),
            'reviewed_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', [$scene['image_id']]);
        return ['status' => $status, 'issues' => $issues, 'summary' => (string) ($data['summary'] ?? ''), 'cost' => max(1, $cost)];
    }
}
