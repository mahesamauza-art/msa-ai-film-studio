<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Storage;
use App\Models\Asset;
use App\Models\Scene;
use App\Models\Setting;

/**
 * Produksi otomatis gambar & video adegan lewat AIport, dengan:
 * - estimasi rupiah & persetujuan Owner sebelum setiap pembuatan,
 * - batas anggaran per proyek (wajib diisi),
 * - tidak membuat ulang hasil yang sudah ada tanpa persetujuan eksplisit.
 */
final class AiProduction
{
    public static function budget(int $projectId): int
    {
        return (int) Setting::get('aiport_budget_p' . $projectId, '0');
    }

    public static function setBudget(int $projectId, int $idr): void
    {
        Setting::set('aiport_budget_p' . $projectId, (string) max(0, $idr));
    }

    /** Batas anggaran minimal agar perkiraan ini muat (dibulatkan ke atas per Rp 1.000). */
    public static function budgetNeeded(int $spent, int $total): int
    {
        return (int) (ceil(($spent + $total) / 1000) * 1000);
    }

    /** Biaya terpakai: biaya asli bila sudah diketahui, estimasi untuk job yang masih berjalan. */
    public static function spent(int $projectId): int
    {
        return (int) Database::value(
            "SELECT COALESCE(SUM(CASE
                WHEN refunded = 1 THEN 0
                WHEN credits_used IS NOT NULL THEN credits_used
                WHEN status IN ('pending','processing') THEN estimated_idr
                ELSE 0 END), 0) FROM ai_jobs WHERE project_id = ?",
            [$projectId]
        );
    }

    public static function activeJobs(int $sceneId): array
    {
        return Database::all("SELECT * FROM ai_jobs WHERE scene_id = ? AND status IN ('pending','processing','done') ORDER BY id DESC", [$sceneId]);
    }

    public static function sceneHasResult(int $sceneId, string $kind): bool
    {
        return (bool) Database::value("SELECT COUNT(*) FROM ai_jobs WHERE scene_id = ? AND kind = ? AND status IN ('pending','processing','done','imported')", [$sceneId, $kind]);
    }

    /** Foto utama aset di adegan → URL AIport (diunggah sekali, gratis). */
    public static function assetRefUrls(array $scene, ?array &$legend = null): array
    {
        $urls = [];
        $legend = [];
        $names = ['character' => 'karakter', 'location' => 'lokasi', 'prop' => 'properti'];
        if ($m = self::masterImage($scene)) {
            $urls[] = AIport::uploadImage($m[0], $m[1]);
            $legend[] = 'Gambar referensi 1 = MASTER LATAR (gambar adegan ' . $m[2] . ')';
        }
        // Karakter dulu, lalu lokasi, lalu properti — urutan sama dengan keterangan di prompt
        foreach (['character', 'location', 'prop'] as $type) {
            foreach (self::aiAssets($scene)[$type] ?? [] as $a) {
                if (!$a['main_image_id']) {
                    continue;
                }
                $img = Database::one('SELECT * FROM asset_images WHERE id = ?', [$a['main_image_id']]);
                $path = $img ? Asset::imagePath($a, $img) : null;
                if ($path && count($urls) < 6) {
                    $urls[] = AIport::uploadImage($path, $img['mime']);
                    $legend[] = 'Gambar referensi ' . count($urls) . ' = ' . $names[$type] . ' ' . mb_strtoupper($a['name']);
                }
            }
        }
        return $urls;
    }

    /** Adegan yang gambarnya jadi MASTER RUANGAN (contoh tata letak untuk semua adegan lain). */
    public static function masterSceneId(int $projectId): int
    {
        return (int) Setting::get('ai_master_p' . $projectId, '0');
    }

    public static function setMasterScene(int $projectId, int $sceneId): void
    {
        Setting::set('ai_master_p' . $projectId, (string) max(0, $sceneId));
    }

    /** Gambar master ruangan [path, mime, nomor adegan] — bukan untuk adegan master itu sendiri. */
    public static function masterImage(array $scene): ?array
    {
        $mid = self::masterSceneId((int) $scene['project_id']);
        if (!$mid || $mid === (int) $scene['id']) {
            return null;
        }
        $m = Database::one('SELECT s.*, p.uuid FROM scenes s JOIN projects p ON p.id = s.project_id WHERE s.id = ? AND s.project_id = ?', [$mid, $scene['project_id']]);
        if (!$m || !$m['image_id']) {
            return null;
        }
        // Master beda waktu (mis. master sore, adegan magrib/malam) → AI cenderung menyalin cahayanya. Lewati.
        $dark = fn(string $h) => (bool) preg_match('/\b(magrib|maghrib|malam|dini hari|subuh)\b/iu', $h);
        if ($dark((string) $m['heading']) !== $dark((string) ($scene['heading'] ?? ''))) {
            return null;
        }
        $img = self::sceneImagePath(['uuid' => $m['uuid']], $m);
        return $img ? [$img[0], $img[1], (int) $m['scene_number']] : null;
    }

    /** Tokoh/properti yang selalu ada di setiap adegan: [asset_id => keadaan bila tidak disebut]. */
    public static function alwaysMap(int $projectId): array
    {
        $m = json_decode(Setting::get('ai_always_p' . $projectId, '{}'), true);
        return is_array($m) ? array_map('strval', $m) : [];
    }

    public static function setAlwaysMap(int $projectId, array $map): void
    {
        Setting::set('ai_always_p' . $projectId, json_encode($map, JSON_UNESCAPED_UNICODE));
    }

    /** Mode "hanya karakter": lokasi & properti tidak dikirim ke AI (latar bebas sesuai judul adegan). */
    public static function charsOnly(int $projectId): bool
    {
        return Setting::get('ai_chars_only_p' . $projectId) === '1';
    }

    public static function setCharsOnly(int $projectId, bool $on): void
    {
        Setting::set('ai_chars_only_p' . $projectId, $on ? '1' : '0');
    }

    /** Aset yang dipakai AI untuk adegan ini (memperhatikan mode "hanya karakter"). */
    public static function aiAssets(array $scene): array
    {
        $a = Scene::assets($scene);
        // Tokoh & properti "selalu ada" (mis. Cucung tidur di samping Mikwo, lampu gantung)
        $always = self::alwaysMap((int) $scene['project_id']);
        if ($always) {
            $have = [];
            foreach ($a as $list) {
                foreach ($list as $x) {
                    $have[(int) $x['id']] = true;
                }
            }
            foreach ($always as $id => $note) {
                if (!isset($have[(int) $id]) && ($x = Asset::find((int) $id)) && !$x['archived_at'] && $x['type'] !== 'location') {
                    $a[$x['type']][] = $x;
                }
            }
            foreach ($a as $t => $list) {
                foreach ($list as $i => $x) {
                    $a[$t][$i]['always_note'] = $always[(int) $x['id']] ?? '';
                }
            }
        }
        // Tokoh yang beraksi (disebut lebih dulu di "Yang terlihat") dikirim & dijelaskan lebih dulu
        $a['character'] = ScenePrompt::orderCast($a['character'], (string) ($scene['visual_description'] ?? ''));
        if (self::charsOnly((int) $scene['project_id'])) {
            $a['location'] = [];
            $a['prop'] = [];
        }
        return $a;
    }

    /** Batas panjang prompt yang dikirim ke penyedia AI (prompt kepanjangan → "Provider failed"). */
    public const MAX_PROMPT = 3800;

    /**
     * Prompt selalu disusun ulang dari data terbaru (adegan + aset) saat dikirim ke AI,
     * agar perbaikan konsistensi berlaku juga untuk adegan lama tanpa klik "Susun ulang".
     */
    public static function imagePrompt(array $project, array $scene, array $legend): string
    {
        $stored = (string) ($scene['image_prompt'] ?? '');
        $base = ScenePrompt::isAuto($stored, 'image') || self::charsOnly((int) $project['id'])
            ? ScenePrompt::compact(fn() => ScenePrompt::image($project, $scene, self::aiAssets($scene)))
            : $stored; // prompt tulisan Owner dipakai apa adanya
        return self::fit($base, self::castRules($scene, $legend));
    }

    public static function videoPrompt(array $project, array $scene): string
    {
        $stored = (string) ($scene['video_prompt'] ?? '');
        return ScenePrompt::isAuto($stored, 'video') || self::charsOnly((int) $project['id'])
            ? ScenePrompt::compact(fn() => ScenePrompt::video($project, $scene, self::aiAssets($scene)))
            : Asset::clip($stored, 3000);
    }

    /** Gabung prompt + aturan; potong bagian prompt bila total melebihi batas (aturan selalu utuh). */
    public static function fit(string $base, string $rules, int $max = self::MAX_PROMPT): string
    {
        $room = $max - mb_strlen($rules);
        if (mb_strlen($base) > $room) {
            $base = Asset::clip($base, max(800, $room));
        }
        return $base . $rules;
    }

    /** Foto aset lokal (untuk Gemini): [[mime, path], ...] + keterangan, urutan karakter → lokasi → properti. */
    public static function localRefs(array $scene, ?array &$legend = null): array
    {
        $refs = [];
        $legend = [];
        $names = ['character' => 'karakter', 'location' => 'lokasi', 'prop' => 'properti'];
        if ($m = self::masterImage($scene)) {
            $refs[] = [$m[1], $m[0]];
            $legend[] = 'Gambar referensi 1 = MASTER LATAR (gambar adegan ' . $m[2] . ')';
        }
        $assets = self::aiAssets($scene);
        foreach (['character', 'location', 'prop'] as $type) {
            foreach ($assets[$type] ?? [] as $a) {
                if (!$a['main_image_id'] || count($refs) >= 6) {
                    continue;
                }
                $img = Database::one('SELECT * FROM asset_images WHERE id = ?', [$a['main_image_id']]);
                $path = $img ? Asset::imagePath($a, $img) : null;
                if ($path) {
                    $refs[] = [$img['mime'], $path];
                    $legend[] = 'Gambar referensi ' . count($refs) . ' = ' . $names[$type] . ' ' . mb_strtoupper($a['name']);
                }
            }
        }
        return $refs;
    }

    /** Video Gemini (Veo) dari gambar adegan; biaya ditagih Google — perkiraan rupiah dicatat. */
    public static function submitGeminiVideo(array $project, array $scene, int $estimate): int
    {
        $img = self::sceneImagePath($project, $scene);
        if (!$img) {
            throw new GeminiException('Adegan ini belum punya gambar. Buat/unggah gambar dulu.');
        }
        $seconds = Gemini::videoSeconds((int) $scene['duration_sec']);
        $prompt = self::videoPrompt($project, $scene);
        $prompt = 'Gambar terlampir adalah frame pertama adegan — pertahankan tokoh, wajah, pakaian, dan latarnya persis.' . "\n" . $prompt;
        $op = Gemini::submitVideo($prompt, $img[0], $img[1], $seconds, $project['aspect_ratio'], (int) $project['id']);
        $id = Database::insert('ai_jobs', [
            'project_id' => $project['id'], 'scene_id' => $scene['id'], 'provider' => 'gemini', 'kind' => 'video',
            'model' => Gemini::videoModel(), 'remote_job_id' => $op, 'status' => 'processing', 'estimated_idr' => $estimate,
            'params' => json_encode(['seconds' => $seconds, 'resolution' => Gemini::videoResolution()]), 'created_by' => Auth::id(),
        ]);
        Audit::log('ai_job_submitted', 'project', (int) $project['id'], ['scene' => (int) $scene['scene_number'], 'kind' => 'video', 'provider' => 'gemini', 'estimate_idr' => $estimate]);
        if ($scene['status'] === 'approved') {
            Scene::setStatus($scene, 'generating', 'Video sedang dibuat otomatis (Gemini Veo)');
        }
        return $id;
    }

    /** Gaya kartun bersama (sama untuk semua karakter agar seragam). */
    public static function cartoonStyle(): string
    {
        return Setting::get('cartoon_style', '') ?: '2D cartoon animation style, clean bold outlines, warm cel shading, consistent proportions';
    }

    /** Prompt foto asli → kartun 2D. $mode: sheet | portrait */
    public static function cartoonPrompt(array $asset, string $mode): string
    {
        $type = ['character' => 'character', 'location' => 'location', 'prop' => 'object'][$asset['type']] ?? 'subject';
        $desc = trim((string) ($asset['summary'] ?? ''));
        $style = self::cartoonStyle();
        if ($asset['type'] !== 'character') {
            return "Redraw the $type in the reference photo as a $style illustration. Keep its real shape, materials, colors and proportions recognizable. "
                . ($desc !== '' ? "Notes: $desc. " : '')
                . ($mode === 'sheet' ? 'Show it from front, side and three-quarter angles on a plain cream background. ' : 'Single clear view on a plain cream background. ')
                . 'No people, no text, no watermark.';
        }
        $who = mb_strtoupper($asset['name']);
        $attr = $asset['attr'] ?? (json_decode((string) ($asset['attributes'] ?? ''), true) ?: []);
        $outfit = trim((string) ($attr['outfit'] ?? ''));
        $base = "Turn the real person in the reference photo into a cartoon character named $who. $style. "
            . 'Keep the real face recognizable: same face shape, eyes, nose, mouth, skin tone, hairstyle and hair color, approximate age and body build'
            . ($outfit !== ''
                ? ". CLOTHING: do NOT copy the clothes in the photo; dress the character exactly in this outfit: $outfit. "
                : ', and the same clothing and colors. ')
            . ($desc !== '' ? "Character notes: $desc. " : '');
        return $base . ($mode === 'sheet'
            ? 'Layout as a character design sheet: first row full body front view, side view, back view; second row 6 facial expressions (happy, laughing, surprised, annoyed, confused, sad). Same character in every view. Plain cream background, no other characters, no text labels, no watermark.'
            : 'Single full-body front view, neutral friendly pose, plain cream background, no other characters, no text, no watermark.');
    }

    /** Kirim foto aset ke AIport untuk dijadikan kartun 2D (hasil masuk galeri aset). */
    public static function submitCartoon(array $asset, array $img, string $mode, int $estimate): int
    {
        if (!Asset::imagePath($asset, $img)) {
            throw new AIportException('Foto sumber tidak ditemukan.');
        }
        if (AIport::IMAGE_MODELS[AIport::imageModel()][1] !== 'img2img') {
            throw new AIportException('Model gambar AIport saat ini tidak memakai foto referensi. Pilih model "dengan referensi" di API Connections.');
        }
        return self::queue(null, null, $asset, 'image', AIport::imageModel(), $estimate, ['cartoon' => $mode, 'source_image' => (int) $img['id']]);
    }
    /** Simpan gambar kartun ke galeri aset (bukan foto utama — Owner yang memilih). */
    public static function saveAssetImage(array $asset, string $bytesOrPath, string $mime, string $label, bool $isPath = false): int
    {
        Asset::ensureDir($asset['type'], (int) $asset['id']);
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? 'png';
        $name = date('Ymd_His') . '_kartun_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $dest = Asset::dir($asset['type'], (int) $asset['id']) . '/' . $name;
        $isPath ? rename($bytesOrPath, $dest) : file_put_contents($dest, $bytesOrPath);
        return Database::insert('asset_images', ['asset_id' => $asset['id'], 'kind' => 'reference', 'label' => mb_substr($label, 0, 120), 'path' => $name, 'mime' => $mime, 'created_by' => Auth::id()]);
    }

    /** Antrekan gambar Gemini (diproses satu per satu oleh pemantau/cron). */
    public static function queueGemini(array $project, array $scene): int
    {
        $id = Database::insert('ai_jobs', [
            'project_id' => $project['id'], 'scene_id' => $scene['id'], 'provider' => 'gemini', 'kind' => 'image',
            'model' => Gemini::imageModel(), 'remote_job_id' => null, 'status' => 'pending', 'estimated_idr' => 0,
            'params' => json_encode(['queued' => true]), 'created_by' => Auth::id(),
        ]);
        Audit::log('ai_job_submitted', 'project', (int) $project['id'], ['scene' => (int) $scene['scene_number'], 'kind' => 'image', 'provider' => 'gemini']);
        return $id;
    }

    private static function processGemini(array $job): array
    {
        $scene = Database::one('SELECT s.*, p.uuid FROM scenes s JOIN projects p ON p.id = s.project_id WHERE s.id = ?', [$job['scene_id']]);
        $project = Database::one('SELECT * FROM projects WHERE id = ?', [$job['project_id']]);
        if (!$scene || !$project) {
            return ['status' => 'failed', 'error' => 'Adegan tidak ditemukan.'];
        }
        if (!in_array($scene['status'], Scene::EDITABLE, true)) {
            return ['status' => 'failed', 'error' => 'Adegan sudah disetujui/terkunci; gambar tidak dibuat.'];
        }
        Database::update('ai_jobs', ['status' => 'processing'], 'id = ?', [$job['id']]);
        $legend = [];
        $refs = self::localRefs($scene, $legend);
        $prompt = self::imagePrompt($project, $scene, $legend);
        @set_time_limit(240);
        try {
            $r = Gemini::generateImage($prompt, $refs, $project['aspect_ratio'], (int) $project['id']);
        } catch (GeminiException $e) {
            return ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)];
        }
        $dir = Scene::imageDir($scene['uuid'], (int) $scene['id']);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$r['mime']] ?? 'png';
        $name = date('Ymd_His') . '_gemini_' . (int) $job['id'] . '.' . $ext;
        file_put_contents("$dir/$name", $r['bytes']);
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file("$dir/$name") ?: '';
        if (!in_array($real, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            @unlink("$dir/$name");
            return ['status' => 'failed', 'error' => 'Hasil Gemini bukan gambar yang valid.'];
        }
        $imgId = Database::insert('scene_images', ['scene_id' => $scene['id'], 'path' => $name, 'mime' => $real, 'source' => 'ai', 'prompt_used' => $prompt, 'created_by' => $job['created_by']]);
        $fresh = Database::one('SELECT * FROM scenes WHERE id = ?', [$scene['id']]);
        if ($fresh && in_array($fresh['status'], Scene::EDITABLE, true)) {
            Scene::snapshot(Scene::hydrate($fresh), 'Sebelum gambar Gemini dipasang');
            Database::update('scenes', ['image_id' => $imgId], 'id = ?', [$scene['id']]);
        }
        if ((int) $project['current_step'] < 7) {
            Database::update('projects', ['current_step' => 7], 'id = ?', [$project['id']]);
        }
        return ['status' => 'imported', 'error' => null, 'model' => $r['model'] ?? $job['model'], 'local_path' => 'images/scene_' . (int) $scene['id'] . '/' . $name];
    }

    /** Aturan tambahan agar model tidak menggandakan/menukar tokoh. */
    public static function castRules(array $scene, array $legend): string
    {
        $chars = array_map(fn($a) => mb_strtoupper($a['name']) . ($a['summary'] ? ' (' . rtrim(mb_substr(trim($a['summary']), 0, 80), '. ') . ')' : ''), self::aiAssets($scene)['character'] ?? []);
        $out = [];
        $hasMaster = $legend && str_contains($legend[0], 'MASTER LATAR');
        if ($hasMaster) {
            $out[] = 'MASTER LATAR (paling penting): gambar referensi 1 = tempat yang SAMA. Tiru persis desain bangunan, warna cat, atap, tiang, dinding, jendela, lantai, perabot, sungai, desa seberang, dan papan nama — jangan pindah, tambah, atau hapus. Bila sudut kamera adegan ini sama dengan master, tiru juga tata letaknya. Sudut kamera, waktu, langit, dan PENCAHAYAAN mengikuti adegan ini (bukan master). Tokoh yang ada di master hanya digambar bila tokoh itu disebut di adegan ini.';
        }
        if ($legend) {
            $out[] = 'KETERANGAN GAMBAR REFERENSI: ' . implode('; ', $legend) . '. Tiru wajah, rambut, pakaian, dan bentuk persis dari referensinya masing-masing.';
            $out[] = $hasMaster
                ? 'Referensi karakter/properti adalah lembar desain — pakai hanya untuk desain tokoh & benda, jangan salin pose, latar polos, atau tulisannya. Latar = master latar.'
                : 'PENTING: referensi karakter adalah LEMBAR DESAIN (character sheet) — pakai hanya untuk desain tokohnya. JANGAN menyalin tata letak, deretan pose, latar polos, atau tulisan dari lembar itu. Buat ADEGAN BARU sesuai "Yang terlihat", dengan latar sesuai judul adegan (bukan latar polos).';
        }
        if (!$chars) {
            $out[] = 'TANPA ORANG: adegan ini sudut pandang kamera HP (POV) — TIDAK ADA orang, tokoh, punggung, kepala, atau tangan siapa pun di gambar. Hanya tempat, benda, dan pemandangan.';
        }
        if ($chars) {
            $out[] = 'JUMLAH ORANG DI GAMBAR: maksimal ' . count($chars) . ' — ' . implode(', ', $chars) . '. Setiap tokoh hanya muncul SATU kali. Jangan menggandakan tokoh, jangan menambah orang lain, jangan menukar usia atau jenis kelamin tokoh.';
            if (count($chars) > 1) {
                $out[] = 'IKUTI "PEMERAN & AKSI": aksi, pose, ekspresi, dan benda yang dipegang setiap tokoh persis seperti tertulis untuk tokoh itu — jangan dipindah ke tokoh lain.';
            }
        }
        $out[] = 'JANGAN menambah orang, hewan, atau benda lain yang tidak disebut di adegan ini (mis. kucing, teko, senter, korek, obat nyamuk) — kecuali sudah ada di master latar sebagai bagian bangunan/perabot.';
        $out[] = 'FORMAT: satu gambar tunggal penuh (satu adegan, satu sudut kamera) — BUKAN kolase, bukan panel komik, bukan grid, bukan character sheet. Gaya gambar sama dengan gambar referensi.';
        return "\n\n" . implode("\n", $out);
    }

    public static function sceneImagePath(array $project, array $scene): ?array
    {
        if (!$scene['image_id']) {
            return null;
        }
        $img = Database::one('SELECT * FROM scene_images WHERE id = ? AND scene_id = ?', [$scene['image_id'], $scene['id']]);
        if (!$img) {
            return null;
        }
        $path = Storage::resolve($project['uuid'], 'images/scene_' . (int) $scene['id'] . '/' . basename($img['path']));
        return $path ? [$path, $img['mime']] : null;
    }

    /** Antrekan gambar adegan AIport (dikirim di latar belakang, halaman tidak menunggu). */
    public static function submitImage(array $project, array $scene, int $estimate): int
    {
        return self::queue($project, $scene, null, 'image', AIport::imageModel(), $estimate, ['resolution' => AIport::imageResolution()]);
    }
    /** Antrekan video adegan AIport. */
    public static function submitVideo(array $project, array $scene, int $estimate): int
    {
        if (!self::sceneImagePath($project, $scene)) {
            throw new AIportException('Adegan ini belum punya gambar referensi. Buat/unggah gambar dulu.');
        }
        $id = self::queue($project, $scene, null, 'video', AIport::videoModel(), $estimate, ['seconds' => AIport::videoSeconds((int) $scene['duration_sec']), 'resolution' => AIport::videoResolution()]);
        if ($scene['status'] === 'approved') {
            Scene::setStatus($scene, 'generating', 'Video sedang dibuat otomatis (AIport)');
        }
        return $id;
    }

    private static function queue(?array $project, ?array $scene, ?array $asset, string $kind, string $model, int $estimate, array $params): int
    {
        $id = Database::insert('ai_jobs', [
            'project_id' => $project['id'] ?? null, 'scene_id' => $scene['id'] ?? null, 'asset_id' => $asset['id'] ?? null,
            'provider' => 'aiport', 'kind' => $kind, 'model' => $model, 'remote_job_id' => null, 'status' => 'pending',
            'estimated_idr' => $estimate, 'params' => json_encode($params), 'created_by' => Auth::id(),
        ]);
        Audit::log('ai_job_submitted', $project ? 'project' : ($asset['type'] ?? 'asset'), (int) ($project['id'] ?? $asset['id'] ?? 0), ['job' => $id, 'kind' => $kind, 'scene' => $scene ? (int) $scene['scene_number'] : null, 'estimate_idr' => $estimate]);
        return $id;
    }

    /** Kirim job yang masih antre ke AIport (unggah referensi + permintaan). Satu per satu agar tidak kena limit. */
    private static function sendQueued(array $job): array
    {
        // Job antre yang tidak terkirim > 20 menit dianggap macet (belum dikirim = tidak ada biaya) agar tidak menahan antrean
        Database::query("UPDATE ai_jobs SET status = 'failed', error = 'Antrean macet (tidak terkirim ke AIport, tanpa biaya). Silakan coba lagi.' WHERE provider = 'aiport' AND status = 'pending' AND remote_job_id IS NULL AND updated_at < (NOW() - INTERVAL 20 MINUTE)");
        if ((string) Database::value('SELECT status FROM ai_jobs WHERE id = ?', [$job['id']]) !== 'pending') {
            return [];
        }
        $oldest = (int) Database::value("SELECT MIN(id) FROM ai_jobs WHERE provider = 'aiport' AND status = 'pending' AND remote_job_id IS NULL");
        if ($oldest !== (int) $job['id'] || !(int) Database::value("SELECT GET_LOCK('msa_aiport_send', 0)")) {
            return [];
        }
        try {
            @set_time_limit(280);
            $p = json_decode((string) $job['params'], true) ?: [];
            if (!empty($job['asset_id'])) {
                $asset = Database::one('SELECT * FROM assets WHERE id = ?', [$job['asset_id']]);
                $img = $asset ? Database::one('SELECT * FROM asset_images WHERE id = ? AND asset_id = ?', [(int) ($p['source_image'] ?? 0), $asset['id']]) : null;
                $path = ($asset && $img) ? Asset::imagePath($asset, $img) : null;
                if (!$path) {
                    return ['status' => 'failed', 'error' => 'Foto sumber tidak ditemukan.'];
                }
                $url = AIport::uploadImage($path, $img['mime']);
                [$rid, $model] = AIport::submitImage(self::cartoonPrompt($asset, $p['cartoon'] ?? 'sheet'), [$url], ($p['cartoon'] ?? 'sheet') === 'sheet' ? '16:9' : '9:16');
                return ['remote_job_id' => $rid, 'model' => $model];
            }
            $project = Database::one('SELECT * FROM projects WHERE id = ?', [$job['project_id']]);
            $row = Database::one('SELECT * FROM scenes WHERE id = ?', [$job['scene_id']]);
            if (!$project || !$row) {
                return ['status' => 'failed', 'error' => 'Adegan tidak ditemukan.'];
            }
            $scene = Scene::hydrate($row);
            if ($job['kind'] === 'image') {
                $legend = [];
                $refs = AIport::IMAGE_MODELS[AIport::imageModel()][1] === 'img2img' ? self::assetRefUrls($scene, $legend) : [];
                [$rid, $model] = AIport::submitImage(self::imagePrompt($project, $scene, $legend), $refs, $project['aspect_ratio']);
                return ['remote_job_id' => $rid, 'model' => $model, 'params' => json_encode($p + ['refs' => count($refs)])];
            }
            $img = self::sceneImagePath($project, $scene);
            if (!$img) {
                return ['status' => 'failed', 'error' => 'Adegan belum punya gambar.'];
            }
            $sceneUrl = AIport::uploadImage($img[0], $img[1]);
            $legend = [];
            $extra = AIport::videoModel() === 'minimax-h3-multimodal' ? self::assetRefUrls($scene, $legend) : [];
            $prompt = self::videoPrompt($project, $scene);
            if ($extra) {
                $legend = array_map(fn($l) => preg_replace_callback('/^Gambar referensi (\d+)/', fn($m) => 'Gambar referensi ' . ((int) $m[1] + 1), $l), $legend);
                array_unshift($legend, 'Gambar referensi 1 = gambar adegan (komposisi & frame awal)');
            }
            $prompt = self::fit($prompt, self::castRules($scene, $legend));
            $rid = AIport::submitVideo($prompt, $sceneUrl, $extra, (int) ($p['seconds'] ?? AIport::videoSeconds((int) $scene['duration_sec'])), $project['aspect_ratio']);
            return ['remote_job_id' => $rid];
        } catch (AIportException $e) {
            self::onFailed($job);
            return ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)];
        } catch (\Throwable $e) {
            // Galat apa pun tidak boleh menahan antrean selamanya
            Logger::error('Kirim job AIport #' . $job['id'] . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            self::onFailed($job);
            return ['status' => 'failed', 'error' => 'Galat aplikasi saat mengirim: ' . mb_substr($e->getMessage(), 0, 300)];
        } finally {
            Database::value("SELECT RELEASE_LOCK('msa_aiport_send')");
        }
    }
    /**
     * Cek status job di AIport; bila selesai, unduh hasil & pasang ke adegan.
     * Aman dipanggil berulang (dari browser maupun cron) — memakai kunci per job.
     */
    public static function refresh(array $job): array
    {
        if (!in_array($job['status'], ['pending', 'processing', 'done'], true)) {
            return $job;
        }
        $lock = 'msa_aijob_' . (int) $job['id'];
        if (!(int) Database::value('SELECT GET_LOCK(?, 0)', [$lock])) {
            return $job;
        }
        try {
            $job = Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
            if (!in_array($job['status'], ['pending', 'processing', 'done'], true)) {
                return $job;
            }
            if ($job['provider'] === 'aiport' && $job['remote_job_id'] === null) {
                $upd = self::sendQueued($job);
                if ($upd) {
                    Database::update('ai_jobs', $upd, 'id = ?', [$job['id']]);
                }
                return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
            }
            if ($job['provider'] === 'gemini' && $job['kind'] === 'video') {
                try {
                    $op = Gemini::videoOperation((string) $job['remote_job_id']);
                    if (!$op['done']) {
                        $upd = ['status' => 'processing'];
                    } elseif ($op['error'] || !$op['uri']) {
                        $upd = ['status' => 'failed', 'error' => $op['error'] ?: 'Video tidak dihasilkan.'];
                        self::onFailed($job);
                    } else {
                        $scene = Database::one('SELECT s.*, p.uuid FROM scenes s JOIN projects p ON p.id = s.project_id WHERE s.id = ?', [$job['scene_id']]);
                        $rel = 'video/scene_' . (int) $job['scene_id'] . '_job' . (int) $job['id'] . '.mp4';
                        Gemini::downloadVideo($op['uri'], Storage::projectDir($scene['uuid']) . '/' . $rel);
                        self::attachVideo($scene, $rel, 'Sebelum video Gemini dipasang');
                        $upd = ['status' => 'imported', 'error' => null, 'local_path' => $rel, 'result_url' => mb_substr($op['uri'], 0, 1000), 'credits_used' => (int) $job['estimated_idr']];
                    }
                } catch (GeminiException $e) {
                    $upd = ['error' => mb_substr($e->getMessage(), 0, 500)];
                }
                Database::update('ai_jobs', $upd, 'id = ?', [$job['id']]);
                return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
            }
            if ($job['provider'] === 'gemini') {
                // Satu per satu (antrean): hanya job Gemini tertua yang dikerjakan, agar tidak kena limit
                $oldest = (int) Database::value("SELECT MIN(id) FROM ai_jobs WHERE provider = 'gemini' AND status IN ('pending','processing')");
                if ($oldest !== (int) $job['id'] || !(int) Database::value("SELECT GET_LOCK('msa_gemini_queue', 0)")) {
                    return $job;
                }
                try {
                    try {
                        $res = self::processGemini($job);
                    } catch (\Throwable $e) {
                        Logger::error('Antrean Gemini #' . $job['id'] . ': ' . $e->getMessage());
                        $res = ['status' => 'failed', 'error' => 'Kesalahan saat membuat gambar Gemini. Lihat log.'];
                    }
                    Database::update('ai_jobs', $res, 'id = ?', [$job['id']]);
                } finally {
                    Database::value("SELECT RELEASE_LOCK('msa_gemini_queue')");
                }
                return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
            }
            $r = AIport::job($job['remote_job_id']);
            $upd = ['credits_used' => $r['credits_used'], 'refunded' => $r['refunded'] ? 1 : 0];
            $params = json_decode((string) $job['params'], true) ?: [];
            if ($r['status'] === 'failed' && empty($params['retried']) && preg_match('/provider failed|try again|timeout|temporar/i', (string) $r['error'])) {
                // Gangguan sementara di penyedia: kirim ulang SEKALI dengan unggahan referensi baru (job gagal di AIport tidak ditagih)
                Database::query('DELETE FROM aiport_uploads');
                Database::update('ai_jobs', ['status' => 'pending', 'remote_job_id' => null, 'error' => 'Percobaan pertama gagal di penyedia (' . mb_substr((string) $r['error'], 0, 80) . ') — dicoba ulang otomatis.', 'params' => json_encode($params + ['retried' => 1, 'first_remote' => $job['remote_job_id']])], 'id = ?', [$job['id']]);
                Logger::error('AIport job #' . $job['id'] . ' gagal (' . $r['error'] . ') — dicoba ulang sekali');
                return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
            }
            if ($r['status'] === 'failed') {
                $upd += ['status' => 'failed', 'error' => $r['error'] ?: 'Gagal di AIport'];
                self::onFailed($job);
            } elseif ($r['status'] === 'done' && $r['result_url']) {
                $upd += ['status' => 'done', 'result_url' => $r['result_url']];
                Database::update('ai_jobs', $upd, 'id = ?', [$job['id']]);
                $job = array_merge($job, $upd);
                $upd = self::import($job);
            } else {
                $upd += ['status' => $r['status'] === 'processing' ? 'processing' : 'pending'];
            }
            Database::update('ai_jobs', $upd, 'id = ?', [$job['id']]);
            return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
        } catch (AIportException $e) {
            Database::update('ai_jobs', ['error' => mb_substr($e->getMessage(), 0, 500)], 'id = ?', [$job['id']]);
            return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
        } catch (\Throwable $e) {
            Logger::error('Pantau job #' . $job['id'] . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            Database::update('ai_jobs', ['error' => 'Galat aplikasi: ' . mb_substr($e->getMessage(), 0, 300)], 'id = ?', [$job['id']]);
            return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
        } finally {
            Database::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /**
     * Pasang ulang hasil job yang sudah jadi di AIport tetapi gagal dipasang (mis. unduhan putus).
     * TANPA biaya baru: memakai result_url yang sudah dibayar; tidak memanggil AIport untuk membuat ulang.
     */
    public static function reimport(array $job): array
    {
        if ($job['status'] !== 'done' || empty($job['result_url'])) {
            throw new \RuntimeException('Hasil job ini tidak perlu dipasang ulang.');
        }
        $upd = self::import($job);
        Database::update('ai_jobs', $upd + ['error' => null], 'id = ?', [$job['id']]);
        return Database::one('SELECT * FROM ai_jobs WHERE id = ?', [$job['id']]);
    }

    private static function import(array $job): array
    {
        if (!empty($job['asset_id'])) {
            $asset = Database::one('SELECT * FROM assets WHERE id = ?', [$job['asset_id']]);
            if (!$asset) {
                return ['status' => 'imported', 'error' => 'Aset tidak ditemukan; hasil tidak dipasang.'];
            }
            $tmp = Storage::root() . '/tmp/cartoon_' . (int) $job['id'] . '.img';
            $mime = AIport::download($job['result_url'], $tmp, ['image/png', 'image/jpeg', 'image/webp'], 40);
            $p = json_decode((string) $job['params'], true) ?: [];
            self::saveAssetImage($asset, $tmp, $mime, ($p['cartoon'] ?? '') === 'sheet' ? 'Kartun 2D – character sheet (AIport)' : 'Kartun 2D (AIport)', true);
            return ['status' => 'imported', 'error' => null];
        }
        $scene = Database::one('SELECT s.*, p.uuid FROM scenes s JOIN projects p ON p.id = s.project_id WHERE s.id = ?', [$job['scene_id']]);
        if (!$scene) {
            return ['status' => 'imported', 'error' => 'Adegan tidak ditemukan; hasil tidak dipasang.'];
        }
        $uuid = $scene['uuid'];
        if ($job['kind'] === 'image') {
            $dir = Scene::imageDir($uuid, (int) $scene['id']);
            $name = date('Ymd_His') . '_aiport_' . (int) $job['id'] . '.img';
            $mime = AIport::download($job['result_url'], "$dir/$name", ['image/png', 'image/jpeg', 'image/webp'], 40);
            $final = preg_replace('/\.img$/', '.' . ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime], $name);
            rename("$dir/$name", "$dir/$final");
            $imgId = Database::insert('scene_images', ['scene_id' => $scene['id'], 'path' => $final, 'mime' => $mime, 'source' => 'ai', 'prompt_used' => $scene['image_prompt'], 'created_by' => $job['created_by']]);
            if (in_array($scene['status'], Scene::EDITABLE, true)) {
                Scene::snapshot(Scene::hydrate($scene), 'Sebelum gambar AIport dipasang');
                Database::update('scenes', ['image_id' => $imgId], 'id = ?', [$scene['id']]);
            }
            return ['status' => 'imported', 'error' => null, 'local_path' => 'images/scene_' . (int) $scene['id'] . '/' . $final];
        }
        $rel = 'video/scene_' . (int) $scene['id'] . '_job' . (int) $job['id'] . '.mp4';
        AIport::download($job['result_url'], Storage::projectDir($uuid) . '/' . $rel, ['video/mp4', 'video/quicktime', 'video/webm'], 400);
        self::attachVideo($scene, $rel, 'Sebelum video AIport dipasang');
        return ['status' => 'imported', 'error' => null, 'local_path' => $rel];
    }

    private static function attachVideo(array $scene, string $rel, string $reason): void
    {
        Scene::snapshot(Scene::hydrate($scene), $reason);
        $upd = ['video_path' => $rel];
        if (in_array($scene['status'], ['approved', 'generating'], true)) {
            $upd['status'] = 'completed';
        }
        Database::update('scenes', $upd, 'id = ?', [$scene['id']]);
        $p = Database::one('SELECT id, current_step FROM projects WHERE id = ?', [$scene['project_id']]);
        if ($p && (int) $p['current_step'] < 10) {
            Database::update('projects', ['current_step' => 10, 'status' => 'production'], 'id = ?', [$p['id']]);
        }
    }

    private static function onFailed(array $job): void
    {
        if ($job['kind'] === 'video') {
            $s = Database::one('SELECT * FROM scenes WHERE id = ?', [$job['scene_id']]);
            if ($s && $s['status'] === 'generating') {
                Scene::setStatus(Scene::hydrate($s), 'approved', 'Video AIport gagal — kembali ke Disetujui');
            }
        }
        $p = json_decode((string) ($job['params'] ?? ''), true) ?: [];
        Logger::error('AIport job gagal #' . (int) $job['id'] . ' (' . $job['kind'] . ', model ' . $job['model'] . ', referensi ' . ($p['refs'] ?? '-') . ')');
    }
}
