<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\Upload;
use App\Core\View;
use App\Models\Asset;
use App\Models\Project;
use App\Models\Scene;
use App\Models\Script;
use App\Services\Gemini;
use App\Services\FilmAssistant;
use App\Services\GeminiException;
use App\Services\ScenePrompt;
use App\Services\ScriptParser;

/** Storyboard, Scene Manager, Image Studio (PHASE 4). */
final class SceneController
{
    private const MODES = ['storyboard' => 'Storyboard', 'scenes' => 'Scene Manager', 'images' => 'Image Studio'];

    /** /storyboard, /scenes, /images → pilih proyek. */
    public function picker(string $mode): void
    {
        $projects = Database::all('SELECT p.*, (SELECT COUNT(*) FROM scenes s WHERE s.project_id = p.id) AS scene_count FROM projects p WHERE p.archived_at IS NULL ORDER BY p.updated_at DESC');
        if (count($projects) === 1) {
            Http::redirect('/projects/' . $projects[0]['uuid'] . '/' . ($mode === 'scenes' ? 'scenes' : 'storyboard'));
        }
        View::render('scenes/picker', ['title' => self::MODES[$mode], 'mode' => $mode, 'projects' => $projects]);
    }

    public function storyboard(string $uuid): void
    {
        $p = $this->project($uuid);
        $scenes = Scene::forProject((int) $p['id']);
        View::render('scenes/storyboard', [
            'title' => 'Storyboard: ' . $p['title'],
            'p' => $p,
            'scenes' => $scenes,
            'counts' => Scene::counts((int) $p['id']),
            'script' => Script::activeApproved((int) $p['id'], 'script'),
            'total' => array_sum(array_column($scenes, 'duration_sec')),
            'aiJobs' => array_column(Database::all("SELECT * FROM ai_jobs WHERE project_id = ? AND status IN ('pending','processing','done') ORDER BY id", [$p['id']]), null, 'scene_id'),
        ]);
    }

    public function index(string $uuid): void
    {
        $p = $this->project($uuid);
        $scenes = Scene::forProject((int) $p['id']);
        View::render('scenes/index', [
            'title' => 'Scene Manager: ' . $p['title'],
            'p' => $p,
            'scenes' => $scenes,
            'counts' => Scene::counts((int) $p['id']),
            'script' => Script::activeApproved((int) $p['id'], 'script'),
            'total' => array_sum(array_column($scenes, 'duration_sec')),
        ]);
    }

    /** Pecah naskah aktif menjadi scene (tanpa AI; dialog disalin persis). */
    public function breakdown(string $uuid): void
    {
        $p = $this->writable($uuid);
        $script = Script::activeApproved((int) $p['id'], 'script');
        if (!$script) {
            Flash::set('error', 'Setujui naskah di AI Scriptwriter terlebih dahulu.');
            Http::redirect("/projects/$uuid/storyboard");
        }
        $parsed = ScriptParser::parse($script['content']);
        if (!$parsed) {
            Flash::set('error', 'Tidak ada adegan yang dikenali. Pastikan naskah memakai format "ADEGAN 1 — LOKASI — WAKTU (8 detik)".');
            Http::redirect("/projects/$uuid/storyboard");
        }
        $assets = Asset::forProject((int) $p['id']);
        $existing = [];
        foreach (Scene::forProject((int) $p['id']) as $s) {
            $existing[(int) $s['scene_number']] = $s;
        }
        foreach ($existing as $ex) {
            if ($ex['script_id'] === null) {
                Flash::set('error', 'Ada adegan yang ditambahkan manual (Adegan ' . (int) $ex['scene_number'] . '), jadi nomor adegan tidak lagi sama dengan naskah. "Perbarui dari naskah" dimatikan agar adegan tidak tertimpa. Ubah adegan satu per satu lewat ✏️ Sunting.');
                Http::redirect("/projects/$uuid/storyboard");
            }
        }
        $made = $updated = $protected = 0;
        foreach ($parsed as $ps) {
            [$locId, $assetIds] = $this->matchAssets($ps, $assets);
            $data = [
                'script_id' => $script['id'],
                'title' => mb_substr(ScriptParser::title($ps), 0, 200),
                'heading' => mb_substr($ps['heading'], 0, 255),
                'duration_sec' => $ps['duration'],
                'location_asset_id' => $locId,
                'visual_description' => $ps['visual'],
                'character_action' => $ps['visual'],
                'camera' => $ps['camera'] ?: null,
                'sound' => $ps['sound'] ?: null,
                'narration' => $ps['narration'] ?: null,
                'dialogue' => json_encode($ps['dialogue'], JSON_UNESCAPED_UNICODE),
            ];
            $cur = $existing[$ps['number']] ?? null;
            if ($cur && !Scene::editable($cur)) {
                $protected++;
                continue;
            }
            if ($cur) {
                Scene::snapshot($cur, 'Sebelum diperbarui dari naskah v' . $script['version']);
                Database::update('scenes', $data + ['version' => (int) $cur['version'] + 1], 'id = ?', [$cur['id']]);
                $sid = (int) $cur['id'];
                $updated++;
            } else {
                $sid = Database::insert('scenes', $data + ['project_id' => $p['id'], 'scene_number' => $ps['number'], 'created_by' => Auth::id()]);
                $made++;
            }
            Scene::setAssets($sid, $assetIds);
            $this->rebuildPrompts($p, $sid);
        }
        $upd = [];
        if ((int) $p['current_step'] < 6) {
            $upd['current_step'] = 6;
        }
        if (in_array($p['status'], ['idea', 'scripting'], true)) {
            $upd['status'] = 'pre_production';
        }
        if ($upd) {
            Database::update('projects', $upd, 'id = ?', [$p['id']]);
        }
        Audit::log('scenes_breakdown', 'project', (int) $p['id'], ['script' => (int) $script['id'], 'created' => $made, 'updated' => $updated, 'protected' => $protected]);
        $msg = "Naskah v{$script['version']} dipecah: $made scene baru" . ($updated ? ", $updated scene draft diperbarui" : '') . ($protected ? ", $protected scene yang sudah disetujui/diproses TIDAK diubah" : '') . '. Dialog disalin persis dari naskah.';
        Flash::set('success', $msg);
        Http::redirect("/projects/$uuid/storyboard");
    }

    public function show(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        $s = $this->scene($p, $id);
        if (Scene::editable($s) && !$p['archived_at']) {
            // Prompt selalu mengikuti data terbaru (pemeran & aksi, aturan properti)
            $assets = \App\Services\AiProduction::aiAssets($s);
            $img = ScenePrompt::image($p, $s, $assets);
            $vid = ScenePrompt::video($p, $s, $assets);
            $upd = [];
            if (ScenePrompt::isAuto((string) $s['image_prompt'], 'image') && $img !== $s['image_prompt']) {
                $upd['image_prompt'] = $s['image_prompt'] = $img;
            }
            if (ScenePrompt::isAuto((string) $s['video_prompt'], 'video') && $vid !== $s['video_prompt']) {
                $upd['video_prompt'] = $s['video_prompt'] = $vid;
            }
            if ($upd) {
                Database::update('scenes', $upd, 'id = ?', [$s['id']]);
            }
        }
        $all = Scene::forProject((int) $p['id']);
        $idx = array_search((int) $s['id'], array_map(fn($x) => (int) $x['id'], $all), true);
        View::render('scenes/show', [
            'title' => 'Adegan ' . (int) $s['scene_number'] . ' — ' . $p['title'],
            'p' => $p, 's' => $s,
            'review' => \App\Services\ImageReview::current($s),
            'reviewEst' => \App\Services\ImageReview::estimateIdr(),
            'reviewReady' => Gemini::configured(),
            'prev' => $idx > 0 ? $all[$idx - 1] : null,
            'next' => $idx !== false && $idx < count($all) - 1 ? $all[$idx + 1] : null,
            'assets' => Scene::assets($s),
            'assetIds' => Scene::assetIds((int) $s['id']),
            'projectAssets' => Asset::forProject((int) $p['id']),
            'images' => Scene::images((int) $s['id']),
            'versions' => Database::all('SELECT v.id, v.version, v.reason, v.created_at, u.display_name FROM scene_versions v LEFT JOIN users u ON u.id = v.created_by WHERE v.scene_id = ? ORDER BY v.id DESC LIMIT 12', [$s['id']]),
            'editable' => Scene::editable($s) && !$p['archived_at'],
            'imageModel' => Gemini::configured() ? Gemini::imageModel() : '',
            'maxMb' => (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'),
            'aiJobs' => Database::all("SELECT * FROM ai_jobs WHERE scene_id = ? AND status IN ('pending','processing','done') ORDER BY id DESC", [$s['id']]),
        ]);
    }

    public function save(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->editableScene($p, $id);
        $dlgErrors = [];
        $dlg = Scene::parseDialogue((string) ($_POST['dialogue'] ?? ''), $dlgErrors);
        if ($dlgErrors) {
            Flash::set('error', implode(' ', $dlgErrors));
            Http::redirect("/projects/$uuid/scenes/{$s['id']}#edit");
        }
        $projectAssets = Asset::forProject((int) $p['id']);
        $allowed = [];
        foreach ($projectAssets as $list) {
            foreach ($list as $a) {
                $allowed[(int) $a['id']] = $a['type'];
            }
        }
        $loc = (int) Http::input('location_asset_id');
        $loc = ($loc && ($allowed[$loc] ?? '') === 'location') ? $loc : null;
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['asset_ids'] ?? [])), fn($i) => isset($allowed[$i]) && $allowed[$i] !== 'location'));
        $dur = (int) Http::input('duration_sec', '8');
        $txt = fn(string $k, int $max = 4000) => ($v = mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max)) === '' ? null : $v;
        $data = [
            'title' => mb_substr(Http::input('title'), 0, 200) ?: 'Adegan ' . $s['scene_number'],
            'heading' => isset($_POST['heading']) ? (mb_substr(trim((string) $_POST['heading']), 0, 255) ?: null) : $s['heading'],
            'duration_sec' => max(2, min(60, $dur)),
            'location_asset_id' => $loc,
            'visual_description' => $txt('visual_description'),
            'character_action' => $txt('character_action'),
            'camera' => $txt('camera', 1000),
            'mood' => $txt('mood', 200),
            'sound' => $txt('sound', 1000),
            'narration' => $txt('narration', 2000),
            'dialogue' => json_encode($dlg, JSON_UNESCAPED_UNICODE),
            'image_prompt' => $txt('image_prompt', 12000),
            'video_prompt' => $txt('video_prompt', 12000),
            'version' => (int) $s['version'] + 1,
        ];
        Scene::snapshot($s, 'Sebelum disunting');
        Database::update('scenes', $data, 'id = ?', [$s['id']]);
        Scene::setAssets((int) $s['id'], $ids);
        if (!empty($_POST['rebuild'])) {
            $this->rebuildPrompts($p, (int) $s['id']);
        }
        Audit::log('scene_updated', 'project', (int) $p['id'], ['scene' => (int) $s['scene_number']]);
        Flash::set('success', 'Adegan ' . (int) $s['scene_number'] . ' disimpan (versi ' . $data['version'] . '). Adegan lain tidak berubah.');
        Http::redirect("/projects/$uuid/scenes/{$s['id']}");
    }

    /** Buka kunci semua adegan yang disetujui (belum punya video) agar bisa dibuat ulang. */
    public function reopenAll(string $uuid): void
    {
        $p = $this->writable($uuid);
        $note = mb_substr(trim(Http::input('note')) ?: 'Dibuka untuk menyamakan ruangan & tokoh', 0, 1000);
        $n = 0;
        foreach (Scene::forProject((int) $p['id']) as $s) {
            if (in_array($s['status'], ['approved', 'waiting_approval'], true) && !$s['video_path']) {
                Scene::setStatus($s, 'revision_required', 'Diminta revisi: ' . $note, ['revision_note' => $note]);
                $n++;
            }
        }
        Audit::log('scene_status', 'project', (int) $p['id'], ['reopen_all' => $n]);
        Flash::set('success', $n ? "$n adegan dibuka kembali (Perlu revisi). Sekarang bisa dibuat ulang." : 'Tidak ada adegan disetujui yang perlu dibuka.');
        Http::redirect("/projects/$uuid/storyboard");
    }

    /**
     * Sisipkan adegan baru (Draft) setelah adegan nomor tertentu.
     * Adegan sesudahnya hanya digeser nomornya; isi, gambar, video, dan statusnya tidak berubah.
     * Lokasi & aset disalin dari adegan sebelumnya agar tampilan tetap konsisten.
     */
    public function insert(string $uuid): void
    {
        $p = $this->writable($uuid);
        $pid = (int) $p['id'];
        $all = Scene::forProject($pid);
        $max = $all ? (int) end($all)['scene_number'] : 0;
        $after = max(0, min($max, (int) Http::input('after', (string) $max)));
        $prev = null;
        foreach ($all as $x) {
            if ((int) $x['scene_number'] === $after) {
                $prev = $x;
            }
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Dua langkah agar UNIQUE (project_id, scene_number) tidak bentrok saat digeser.
            Database::query('UPDATE scenes SET scene_number = scene_number + 10000 WHERE project_id = ? AND scene_number > ?', [$pid, $after]);
            Database::query('UPDATE scenes SET scene_number = scene_number - 9999 WHERE project_id = ? AND scene_number > 10000', [$pid]);
            $num = $after + 1;
            $sid = Database::insert('scenes', [
                'project_id' => $pid,
                'script_id' => null, // tanda: adegan tambahan manual, bukan dari naskah
                'scene_number' => $num,
                'title' => 'Adegan baru',
                'duration_sec' => 8,
                'location_asset_id' => $prev['location_asset_id'] ?? null,
                'heading' => $prev['heading'] ?? null,
                'dialogue' => '[]',
                'created_by' => Auth::id(),
            ]);
            if ($prev) {
                Scene::setAssets($sid, Scene::assetIds((int) $prev['id']));
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        Audit::log('scene_inserted', 'project', $pid, ['scene' => $num]);
        Flash::set('success', "Adegan $num ditambahkan (Draft). Adegan sesudahnya bergeser nomor; isinya tidak berubah. Isi adegan baru di bawah lalu simpan.");
        Http::redirect("/projects/$uuid/scenes/$sid#edit");
    }

    /** Impor susunan adegan (JSON) — menyusun ulang banyak adegan sekaligus tanpa biaya AI. */
    public function importForm(string $uuid): void
    {
        $this->renderImport($this->writable($uuid));
    }

    private function renderImport(array $p, string $prefill = '', string $notes = '', array $ask = []): void
    {
        $names = [];
        foreach (Asset::forProject((int) $p['id']) as $list) {
            foreach ($list as $a) {
                $names[] = $a['name'];
            }
        }
        View::render('scenes/import', [
            'title' => 'Asisten Film & Impor adegan — ' . $p['title'], 'p' => $p, 'names' => $names,
            'scenes' => Scene::forProject((int) $p['id']), 'prefill' => $prefill ?? '', 'notes' => $notes ?? '',
            'ask' => $ask ?? [], 'geminiReady' => Gemini::configured(), 'estimate' => FilmAssistant::estimateIdr(),
        ]);
    }

    /** Asisten Film: ide/keluhan → JSON susunan adegan (ditampilkan, belum disimpan). */
    public function assistant(string $uuid): void
    {
        @set_time_limit(300);
        $p = $this->writable($uuid);
        $mode = array_key_exists($_POST['mode'] ?? '', FilmAssistant::MODES) ? $_POST['mode'] : 'fix';
        $request = trim((string) ($_POST['request'] ?? ''));
        preg_match_all('/\d+/', (string) ($_POST['numbers'] ?? ''), $m);
        $max = count(Scene::forProject((int) $p['id']));
        $numbers = array_values(array_unique(array_filter(array_map('intval', $m[0]), fn($n) => $n >= 1 && $n <= $max)));
        $ask = ['mode' => $mode, 'request' => $request, 'numbers' => implode(', ', $numbers)];
        $error = match (true) {
            empty($_POST['agree']) => 'Centang persetujuan biaya Gemini dulu.',
            mb_strlen($request) < 5 => 'Tulis ide atau keluhan Anda dulu.',
            $mode === 'fix' && !$numbers => 'Isi nomor adegan yang mau diperbaiki (mis. 14, 15).',
            default => '',
        };
        $prefill = '';
        $notes = '';
        if ($error === '') {
            try {
                $r = FilmAssistant::draft($p, $mode, $request, $numbers);
                $prefill = $r['json'];
                $notes = $r['notes'];
                Audit::log('film_assistant', 'project', (int) $p['id'], ['mode' => $mode, 'numbers' => $numbers, 'model' => $r['model']]);
                Flash::set('success', 'Asisten selesai. Periksa hasilnya di kotak Impor di bawah, edit bila perlu, lalu tekan "Terapkan susunan".');
            } catch (GeminiException $e) {
                $error = $e->getMessage();
            }
        }
        if ($error !== '') {
            Flash::set('error', $error);
        }
        $this->renderImport($p, $prefill, $notes, $ask);
    }

    public function import(string $uuid): void
    {
        $p = $this->writable($uuid);
        $pid = (int) $p['id'];
        $back = "/projects/$uuid/scenes/import";
        $data = json_decode((string) ($_POST['json'] ?? ''), true);
        $items = is_array($data) ? ($data['scenes'] ?? (array_is_list($data) ? $data : null)) : null;
        if (empty($_POST['agree']) || !is_array($items) || !$items) {
            Flash::set('error', empty($_POST['agree']) ? 'Centang persetujuan dulu.' : 'JSON tidak valid. Bentuknya {"scenes":[{...}]} .');
            Http::redirect($back);
        }
        $assets = [];
        foreach (Asset::forProject($pid) as $type => $list) {
            foreach ($list as $a) {
                $assets[] = ['id' => (int) $a['id'], 'type' => $type, 'key' => mb_strtolower(trim($a['name']))];
            }
        }
        $find = function (string $name, ?string $type = null) use ($assets): ?array {
            $k = mb_strtolower(trim($name));
            foreach ([fn($a) => $a['key'] === $k, fn($a) => str_starts_with($a['key'], $k), fn($a) => str_contains($a['key'], $k)] as $test) {
                foreach ($assets as $a) {
                    if (($type === null || $a['type'] === $type) && $test($a)) {
                        return $a;
                    }
                }
            }
            return null;
        };
        $errors = [];
        $done = [];
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($items as $i => $it) {
                $label = 'Item ' . ($i + 1);
                if (!is_array($it)) {
                    $errors[] = "$label bukan objek.";
                    continue;
                }
                $dlgErr = [];
                $dlg = Scene::parseDialogue((string) ($it['dialogue'] ?? ''), $dlgErr);
                if ($dlgErr) {
                    $errors[] = "$label: " . implode(' ', $dlgErr);
                    continue;
                }
                if (!empty($it['new'])) {
                    $all = Scene::forProject($pid);
                    $num = ($all ? (int) end($all)['scene_number'] : 0) + 1;
                    $sid = Database::insert('scenes', ['project_id' => $pid, 'script_id' => null, 'scene_number' => $num, 'title' => 'Adegan baru', 'duration_sec' => 8, 'dialogue' => '[]', 'created_by' => Auth::id()]);
                    $s = Scene::find($sid, $pid);
                } else {
                    $s = null;
                    foreach (Scene::forProject($pid) as $x) {
                        if ((int) $x['scene_number'] === (int) ($it['scene'] ?? 0)) {
                            $s = $x;
                        }
                    }
                    if (!$s) {
                        $errors[] = "$label: adegan nomor " . (int) ($it['scene'] ?? 0) . ' tidak ditemukan.';
                        continue;
                    }
                    Scene::setStatus($s, 'revision_required', 'Disusun ulang lewat impor', ['revision_note' => 'Disusun ulang lewat impor (konsep baru)']);
                }
                $ids = [];
                foreach ((array) ($it['assets'] ?? []) as $n) {
                    $a = $find((string) $n);
                    if ($a && $a['type'] !== 'location') {
                        $ids[] = $a['id'];
                    } elseif (!$a) {
                        $errors[] = "$label: aset \"$n\" tidak dikenal (dilewati).";
                    }
                }
                $loc = isset($it['location']) ? $find((string) $it['location'], 'location') : null;
                $txt = fn(string $k, int $max = 4000) => isset($it[$k]) && trim((string) $it[$k]) !== '' ? mb_substr(trim((string) $it[$k]), 0, $max) : null;
                $upd = [
                    'title' => $txt('title', 200) ?? ('Adegan ' . $s['scene_number']),
                    'heading' => $txt('heading', 255),
                    'duration_sec' => max(2, min(60, (int) ($it['duration'] ?? 8))),
                    'location_asset_id' => $loc['id'] ?? ($it['location'] ?? null ? null : $s['location_asset_id']),
                    'visual_description' => $txt('visual'),
                    'character_action' => $txt('action'),
                    'camera' => $txt('camera', 1000),
                    'mood' => $txt('mood', 200),
                    'sound' => $txt('sound', 1000),
                    'narration' => $txt('narration', 2000),
                    'dialogue' => json_encode($dlg, JSON_UNESCAPED_UNICODE),
                    'image_prompt' => null,
                    'video_prompt' => null,
                    'comment_user' => $txt('comment_text', 300) ? (ltrim((string) ($txt('comment_user', 80) ?? 'netizen'), '@')) : null,
                    'comment_text' => $txt('comment_text', 300),
                    'comment_until' => isset($it['comment_until']) && (float) $it['comment_until'] > 0 ? (float) $it['comment_until'] : null,
                    'version' => (int) $s['version'] + 1,
                ];
                Database::update('scenes', $upd, 'id = ?', [$s['id']]);
                Scene::setAssets((int) $s['id'], array_values(array_unique($ids)));
                $this->rebuildPrompts($p, (int) $s['id']);
                $done[] = (int) $s['scene_number'];
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            Flash::set('error', 'Impor dibatalkan, tidak ada yang berubah: ' . $e->getMessage());
            Http::redirect($back);
        }
        Audit::log('scenes_imported', 'project', $pid, ['scenes' => $done]);
        Flash::set($errors ? 'error' : 'success', 'Adegan ' . implode(', ', $done) . ' disusun ulang (status Perlu revisi).' . ($errors ? ' Catatan: ' . implode(' ', $errors) : ''));
        Http::redirect("/projects/$uuid/storyboard");
    }

    public function rebuild(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->editableScene($p, $id);
        Scene::snapshot($s, 'Sebelum prompt disusun ulang');
        $this->rebuildPrompts($p, (int) $s['id']);
        Flash::set('success', 'Prompt gambar & video disusun ulang dari data scene dan deskripsi aset terbaru.');
        Http::redirect("/projects/$uuid/scenes/{$s['id']}#prompts");
    }

    public function status(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->scene($p, $id);
        $action = Http::input('action');
        $note = mb_substr(Http::input('note'), 0, 1000);
        $n = (int) $s['scene_number'];
        $ok = match ($action) {
            'submit' => in_array($s['status'], ['draft', 'revision_required'], true),
            'approve' => in_array($s['status'], ['draft', 'waiting_approval', 'revision_required'], true),
            'revise' => in_array($s['status'], ['waiting_approval', 'approved', 'generating', 'completed'], true),
            'generating' => $s['status'] === 'approved',
            'cancel_generating' => $s['status'] === 'generating',
            default => false,
        };
        if (!$ok) {
            Flash::set('error', 'Perubahan status tidak diizinkan dari status saat ini.');
            Http::redirect("/projects/$uuid/scenes/{$s['id']}");
        }
        if ($action === 'revise' && mb_strlen($note) < 3) {
            Flash::set('error', 'Tulis catatan revisi (apa yang perlu diubah).');
            Http::redirect("/projects/$uuid/scenes/{$s['id']}");
        }
        [$to, $reason, $msg] = match ($action) {
            'submit' => ['waiting_approval', 'Diajukan untuk persetujuan', "Adegan $n diajukan."],
            'approve' => ['approved', 'Disetujui', "Adegan $n disetujui dan dikunci. Prompt-nya tidak akan berubah otomatis."],
            'revise' => ['revision_required', 'Diminta revisi: ' . $note, "Adegan $n ditandai perlu revisi. Hanya adegan ini yang terbuka untuk diedit."],
            'generating' => ['generating', 'Mulai dibuat di Google Flow', "Adegan $n ditandai sedang dibuat di Google Flow. Status Selesai hanya setelah video diunggah (PHASE 6)."],
            'cancel_generating' => ['approved', 'Batal pembuatan video', "Adegan $n kembali ke Disetujui."],
        };
        Scene::setStatus($s, $to, $reason, $action === 'revise' ? ['revision_note' => $note] : ($to === 'approved' ? ['revision_note' => null] : []));
        Audit::log('scene_status', 'project', (int) $p['id'], ['scene' => $n, 'from' => $s['status'], 'to' => $to]);
        Flash::set('success', $msg);
        Http::redirect(Http::input('back') === 'list' ? "/projects/$uuid/scenes" : "/projects/$uuid/scenes/{$s['id']}");
    }

    public function uploadImage(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->editableScene($p, $id);
        $dir = Scene::imageDir($uuid, (int) $s['id']);
        $res = Upload::store($_FILES['image'] ?? [], Upload::IMAGE, (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'), $dir);
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
            Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
        }
        $this->attachImage($p, $s, $res['name'], $res['mime'], 'upload', null);
        Flash::set('success', 'Gambar referensi adegan ' . (int) $s['scene_number'] . ' diunggah.');
        Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
    }

    public function generateImage(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->editableScene($p, $id);
        $legend = [];
        $refs = \App\Services\AiProduction::localRefs($s + ['project_id' => $p['id']], $legend);
        $prompt = \App\Services\AiProduction::imagePrompt($p, $s, $legend);
        @set_time_limit(200);
        session_write_close();
        try {
            $r = Gemini::generateImage($prompt, $refs, $p['aspect_ratio'], (int) $p['id']);
        } catch (GeminiException $e) {
            session_start();
            Flash::set('error', $e->getMessage());
            Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
        }
        session_start();
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$r['mime']] ?? 'png';
        $dir = Scene::imageDir($uuid, (int) $s['id']);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = date('Ymd_His') . '_ai_' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents("$dir/$name", $r['bytes']);
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file("$dir/$name") ?: '';
        if (!isset(Upload::IMAGE[$real])) {
            @unlink("$dir/$name");
            Flash::set('error', 'Hasil AI bukan gambar yang valid.');
            Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
        }
        $this->attachImage($p, $s, $name, $real, 'ai', $prompt);
        Flash::set('success', 'Gambar dibuat oleh ' . $r['model'] . ' dengan ' . count($refs) . ' foto referensi aset. Periksa konsistensinya sebelum menyetujui adegan.');
        Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
    }

    /** Pemeriksa Gambar AI: Owner menyetujui biaya kecil (tertulis di tombol), Gemini memeriksa gambar adegan. */
    public function reviewImage(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->scene($p, $id);
        $back = "/projects/$uuid/scenes/{$s['id']}#gambar";
        if (empty($_POST['agree_cost'])) {
            Flash::set('error', 'Setujui biaya pemeriksaan terlebih dahulu.');
            Http::redirect($back);
        }
        @set_time_limit(120);
        session_write_close();
        try {
            $r = \App\Services\ImageReview::run($p, $s);
        } catch (GeminiException $e) {
            session_start();
            Flash::set('error', 'Pemeriksa Gambar AI: ' . $e->getMessage());
            Http::redirect($back);
        }
        session_start();
        \App\Core\Audit::log('image_review', 'scene', (int) $s['id'], ['status' => $r['status'], 'cost_idr' => $r['cost']]);
        $cost = ' (biaya ±Rp ' . number_format($r['cost'], 0, ',', '.') . ')';
        if ($r['status'] === 'ok') {
            Flash::set('success', 'Pemeriksa Gambar AI: gambar lolos ✓' . $cost . '. Aman dibuat video.');
        } else {
            Flash::set('error', 'Pemeriksa Gambar AI menemukan ' . count($r['issues']) . ' masalah' . $cost . '. Lihat daftarnya di bawah gambar.');
        }
        Http::redirect($back);
    }

    /** Komentar netizen (pasca-produksi): boleh diubah walau adegan terkunci — tidak memengaruhi gambar/video AI. */
    public function comment(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->scene($p, $id);
        $user = trim(ltrim(mb_substr(trim((string) ($_POST['comment_user'] ?? '')), 0, 80), '@'));
        $text = mb_substr(trim((string) ($_POST['comment_text'] ?? '')), 0, 300);
        $until = (float) str_replace(',', '.', (string) ($_POST['comment_until'] ?? ''));
        $data = $text === ''
            ? ['comment_user' => null, 'comment_text' => null, 'comment_until' => null]
            : ['comment_user' => $user !== '' ? $user : 'netizen', 'comment_text' => $text, 'comment_until' => $until > 0 ? min(60, $until) : null];
        Database::update('scenes', $data, 'id = ?', [$s['id']]);
        Audit::log('scene_comment', 'scene', (int) $s['id'], ['set' => $text !== '']);
        Flash::set('success', $text === '' ? 'Komentar netizen dihapus.' : 'Komentar netizen disimpan. Gelembungnya ditempel saat "6. Jadi film".');
        Http::redirect("/projects/$uuid/scenes/{$s['id']}#komentar");
    }

    public function useImage(string $uuid, string $id, string $img): void
    {
        $p = $this->writable($uuid);
        $s = $this->editableScene($p, $id);
        $row = Database::one('SELECT id FROM scene_images WHERE id = ? AND scene_id = ? AND archived_at IS NULL', [(int) $img, $s['id']]);
        if ($row) {
            Scene::snapshot($s, 'Sebelum gambar utama diganti');
            Database::update('scenes', ['image_id' => $row['id']], 'id = ?', [$s['id']]);
            Flash::set('success', 'Gambar utama adegan diganti.');
        }
        Http::redirect("/projects/$uuid/scenes/{$s['id']}#gambar");
    }

    public function media(string $id, string $img): void
    {
        $row = Database::one('SELECT i.*, s.project_id, p.uuid FROM scene_images i JOIN scenes s ON s.id = i.scene_id JOIN projects p ON p.id = s.project_id WHERE i.id = ? AND s.id = ?', [(int) $img, (int) $id]);
        if (!$row) {
            http_response_code(404);
            exit;
        }
        $path = Storage::resolve($row['uuid'], 'images/scene_' . (int) $id . '/' . basename($row['path']));
        if (!$path) {
            http_response_code(404);
            exit;
        }
        Storage::stream($path, $row['mime'], Http::input('dl') === '1' ? 'adegan_' . (int) $id . '_' . basename($row['path']) : null);
    }

    // ------------------------------------------------------------------

    private function attachImage(array $p, array $s, string $name, string $mime, string $source, ?string $prompt): void
    {
        $imgId = Database::insert('scene_images', [
            'scene_id' => $s['id'], 'path' => $name, 'mime' => $mime, 'source' => $source,
            'prompt_used' => $prompt, 'created_by' => Auth::id(),
        ]);
        Scene::snapshot($s, 'Sebelum gambar referensi baru');
        Database::update('scenes', ['image_id' => $imgId], 'id = ?', [$s['id']]);
        if ((int) $p['current_step'] < 7) {
            Database::update('projects', ['current_step' => 7], 'id = ?', [$p['id']]);
        }
        Audit::log('scene_image', 'project', (int) $p['id'], ['scene' => (int) $s['scene_number'], 'source' => $source]);
    }

    private function rebuildPrompts(array $p, int $sceneId): void
    {
        $s = Scene::find($sceneId, (int) $p['id']);
        $assets = \App\Services\AiProduction::aiAssets($s);
        Database::update('scenes', [
            'image_prompt' => ScenePrompt::image($p, $s, $assets),
            'video_prompt' => ScenePrompt::video($p, $s, $assets),
        ], 'id = ?', [$sceneId]);
    }

    /** @return array{0:?int,1:int[]} [lokasi, karakter+properti] */
    private function matchAssets(array $ps, array $assets): array
    {
        $text = $ps['heading'] . ' ' . $ps['visual'] . ' ' . $ps['camera'];
        $speakers = array_map(fn($d) => mb_strtolower($d['speaker']), $ps['dialogue']);
        $ids = [];
        foreach ($assets['character'] as $a) {
            if (in_array(mb_strtolower($a['name']), $speakers, true) || ScriptParser::matches($a['name'], $text)) {
                $ids[] = (int) $a['id'];
            }
        }
        foreach ($assets['prop'] as $a) {
            if (ScriptParser::matches($a['name'], $text)) {
                $ids[] = (int) $a['id'];
            }
        }
        $loc = null;
        foreach ($assets['location'] as $a) {
            if (ScriptParser::matches($a['name'], $ps['heading'] . ' ' . $ps['location'])) {
                $loc = (int) $a['id'];
                break;
            }
        }
        if ($loc === null && count($assets['location']) === 1) {
            $loc = (int) $assets['location'][0]['id'];
        }
        if ($loc === null && $assets['location']) {
            // Pilih lokasi yang paling banyak kata kuncinya cocok dengan judul adegan (mis. "KAMAR RAKIT")
            $h = mb_strtolower($ps['heading'] . ' ' . $ps['location']);
            $best = 0;
            foreach ($assets['location'] as $a) {
                $hit = 0;
                foreach (ScriptParser::keywords($a['name']) as $w) {
                    $hit += preg_match('/\b' . preg_quote($w, '/') . '\b/u', $h) ? 1 : 0;
                }
                if ($hit > $best) {
                    $best = $hit;
                    $loc = (int) $a['id'];
                }
            }
        }
        return [$loc, $ids];
    }

    private function project(string $uuid): array
    {
        $p = Project::findByUuid($uuid);
        if (!$p) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Proyek tidak ditemukan']);
            exit;
        }
        return $p;
    }

    private function writable(string $uuid): array
    {
        $p = $this->project($uuid);
        if ($p['archived_at']) {
            Flash::set('error', 'Proyek diarsipkan. Pulihkan dulu.');
            Http::redirect("/projects/$uuid");
        }
        return $p;
    }

    private function scene(array $p, string $id): array
    {
        $s = ctype_digit($id) ? Scene::find((int) $id, (int) $p['id']) : null;
        if (!$s) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Adegan tidak ditemukan']);
            exit;
        }
        return $s;
    }

    /** Hanya scene draft / perlu revisi yang boleh diubah. */
    private function editableScene(array $p, string $id): array
    {
        $s = $this->scene($p, $id);
        if (!Scene::editable($s)) {
            Flash::set('error', 'Adegan ' . (int) $s['scene_number'] . ' berstatus "' . Scene::STATUSES[$s['status']][0] . '" dan terkunci. Klik "Minta revisi" bila memang perlu diubah.');
            Http::redirect('/projects/' . $p['uuid'] . '/scenes/' . $s['id']);
        }
        return $s;
    }
}
