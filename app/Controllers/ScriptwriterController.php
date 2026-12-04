<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\View;
use App\Models\Project;
use App\Models\Script;
use App\Services\Gemini;
use App\Services\GeminiException;
use App\Services\ScriptWriter;

final class ScriptwriterController
{
    public function index(): void
    {
        $projects = Database::all('SELECT * FROM projects WHERE archived_at IS NULL ORDER BY updated_at DESC');
        foreach ($projects as &$p) {
            $p['_summary'] = Script::summary((int) $p['id']);
        }
        View::render('scriptwriter/index', [
            'title' => 'AI Scriptwriter',
            'projects' => $projects,
            'configured' => Gemini::configured(),
            'model' => Gemini::textModel(),
        ]);
    }

    public function show(string $uuid): void
    {
        $p = $this->project($uuid);
        $tab = Http::input('tab', 'idea');
        if (!isset(Script::KINDS[$tab])) {
            $tab = 'idea';
        }
        $versions = Script::versions((int) $p['id'], $tab);
        $selected = null;
        $vid = (int) Http::input('v');
        if ($vid) {
            $selected = Script::find($vid, (int) $p['id']);
            if ($selected && $selected['kind'] !== $tab) {
                $selected = null;
            }
        }
        $selected ??= $versions[0] ?? null;

        $approved = [];
        foreach (array_keys(Script::KINDS) as $k) {
            $approved[$k] = Script::activeApproved((int) $p['id'], $k);
        }
        View::render('scriptwriter/show', [
            'title' => 'Scriptwriter: ' . $p['title'],
            'p' => $p,
            'tab' => $tab,
            'versions' => $versions,
            'selected' => $selected,
            'approved' => $approved,
            'counts' => Script::summary((int) $p['id']),
            'configured' => Gemini::configured(),
            'model' => Gemini::textModel(),
            'readonly' => $p['archived_at'] !== null,
        ]);
    }

    public function generateIdea(string $uuid): void
    {
        $p = $this->writable($uuid);
        $idea = mb_substr(Http::input('idea'), 0, 4000);
        $direction = mb_substr(Http::input('direction'), 0, 2000);
        if (mb_strlen($idea) < 10) {
            $this->back($p, 'idea', 'Tulis ide singkat minimal satu kalimat.', ['idea' => $idea, 'direction' => $direction]);
        }
        $r = $this->ai(fn() => ScriptWriter::idea($p, $idea, $direction), $p, 'idea', ['idea' => $idea, 'direction' => $direction]);
        $data = $r['data'];
        $data['_input'] = ['idea' => $idea, 'direction' => $direction];
        $id = Script::create((int) $p['id'], 'idea', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), [
            'direction' => $direction ?: null,
            'source' => 'ai',
            'model_used' => $r['model'],
            'ai_request_id' => $r['request_id'] ?: null,
            'created_by' => Auth::id(),
        ]);
        $this->markScripting($p);
        Audit::log('script_generated', 'project', (int) $p['id'], ['kind' => 'idea', 'script_id' => $id]);
        Flash::set('success', 'Konsep cerita dibuat. Pilih bagian yang ingin diterapkan ke proyek.');
        Http::redirect("/projects/$uuid/script?tab=idea&v=$id");
    }

    public function applyIdea(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = Script::find((int) $id, (int) $p['id']);
        $data = $s && $s['kind'] === 'idea' ? json_decode($s['content'], true) : null;
        if (!is_array($data)) {
            $this->back($p, 'idea', 'Konsep tidak ditemukan.');
        }
        $update = [];
        $t = Http::input('title_choice');
        if ($t !== '' && $t !== 'keep' && isset($data['title_options'][(int) $t])) {
            $update['title'] = mb_substr((string) $data['title_options'][(int) $t], 0, 200);
            $update['slug'] = slugify($update['title']);
        }
        if (!empty($_POST['apply_logline']) && !empty($data['logline'])) {
            $update['logline'] = mb_substr((string) $data['logline'], 0, 500);
        }
        if (!empty($_POST['apply_synopsis']) && !empty($data['synopsis'])) {
            $syn = (string) $data['synopsis'];
            if (!empty($data['characters']) && !empty($_POST['apply_characters'])) {
                $syn .= "\n\nTokoh:\n" . implode("\n", array_map(
                    fn($c) => '- ' . ($c['name'] ?? '') . ' — ' . ($c['role'] ?? '') . '; ' . ($c['description'] ?? ''),
                    $data['characters']
                ));
            }
            $update['synopsis'] = mb_substr($syn, 0, 20000);
        }
        if (!$update) {
            $this->back($p, 'idea', 'Pilih minimal satu bagian untuk diterapkan.', [], (int) $id);
        }
        Database::update('projects', $update, 'id = ?', [$p['id']]);
        if ($s['status'] !== 'approved') {
            Database::update('scripts', ['status' => 'approved', 'approved_at' => date('Y-m-d H:i:s'), 'approved_by' => Auth::id()], 'id = ?', [$s['id']]);
        }
        Audit::log('project_updated', 'project', (int) $p['id'], ['fields' => array_keys($update), 'from_idea' => (int) $id]);
        Flash::set('success', 'Konsep diterapkan ke proyek (' . implode(', ', array_keys($update)) . '). Lanjut buat outline.');
        Http::redirect("/projects/$uuid/script?tab=outline");
    }

    public function generate(string $uuid, string $kind): void
    {
        $p = $this->writable($uuid);
        if (!in_array($kind, ['outline', 'script'], true)) {
            $this->back($p, 'outline', 'Jenis tidak valid.');
        }
        $direction = mb_substr(Http::input('direction'), 0, 3000);
        $basedOn = null;
        if ($kind === 'outline') {
            if (empty($p['synopsis']) && empty($p['logline']) && $direction === '') {
                $this->back($p, 'outline', 'Isi sinopsis/logline proyek (atau kembangkan ide di tab Ide cerita), atau tulis arahan, sebelum membuat outline.');
            }
            $r = $this->ai(fn() => ScriptWriter::outline($p, $direction), $p, $kind, ['direction' => $direction]);
        } else {
            $outline = Script::activeApproved((int) $p['id'], 'outline');
            if (!$outline) {
                $this->back($p, 'script', 'Setujui salah satu versi outline terlebih dahulu. Naskah selalu dibuat dari outline yang disetujui.');
            }
            $basedOn = (int) $outline['id'];
            $r = $this->ai(fn() => ScriptWriter::script($p, $outline['content'], $direction), $p, $kind, ['direction' => $direction]);
        }
        $id = Script::create((int) $p['id'], $kind, $r['text'], [
            'direction' => $direction ?: null,
            'source' => 'ai',
            'based_on_id' => $basedOn,
            'model_used' => $r['model'],
            'ai_request_id' => $r['request_id'] ?: null,
            'created_by' => Auth::id(),
        ]);
        $this->markScripting($p);
        Audit::log('script_generated', 'project', (int) $p['id'], ['kind' => $kind, 'script_id' => $id]);
        if ($r['truncated']) {
            Flash::set('error', 'Jawaban AI terpotong karena terlalu panjang. Periksa bagian akhir, atau perpendek target durasi lalu buat ulang.');
        }
        Flash::set('success', Script::KINDS[$kind] . ' versi baru dibuat oleh AI. Periksa lalu setujui jika sudah sesuai.');
        Http::redirect("/projects/$uuid/script?tab=$kind&v=$id");
    }

    public function revise(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->version($p, $id, ['outline', 'script']);
        $instruction = mb_substr(Http::input('instruction'), 0, 2000);
        if (mb_strlen($instruction) < 5) {
            $this->back($p, $s['kind'], 'Tulis instruksi revisi yang jelas.', [], (int) $s['id']);
        }
        $r = $this->ai(fn() => ScriptWriter::revise($p, $s['kind'], $s['content'], $instruction), $p, $s['kind'], [], (int) $s['id']);
        $new = Script::create((int) $p['id'], $s['kind'], $r['text'], [
            'direction' => $instruction,
            'source' => 'revision',
            'based_on_id' => (int) $s['id'],
            'model_used' => $r['model'],
            'ai_request_id' => $r['request_id'] ?: null,
            'created_by' => Auth::id(),
        ]);
        Audit::log('script_revised', 'project', (int) $p['id'], ['kind' => $s['kind'], 'from' => (int) $s['id'], 'to' => $new]);
        Flash::set('success', 'Revisi dibuat sebagai versi baru. Versi v' . (int) $s['version'] . ' tetap tersimpan tanpa perubahan.');
        Http::redirect("/projects/$uuid/script?tab={$s['kind']}&v=$new");
    }

    public function save(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->version($p, $id, ['outline', 'script']);
        $content = trim((string) ($_POST['content'] ?? ''));
        $content = mb_substr(str_replace("\r\n", "\n", $content), 0, 200000);
        if ($content === '') {
            $this->back($p, $s['kind'], 'Isi tidak boleh kosong.', [], (int) $s['id']);
        }
        if ($s['status'] === 'approved') {
            // Versi disetujui terkunci: suntingan disimpan sebagai versi baru
            $new = Script::create((int) $p['id'], $s['kind'], $content, [
                'source' => 'manual', 'based_on_id' => (int) $s['id'], 'created_by' => Auth::id(),
            ]);
            Audit::log('script_edited', 'project', (int) $p['id'], ['kind' => $s['kind'], 'from' => (int) $s['id'], 'to' => $new]);
            Flash::set('success', 'Suntingan disimpan sebagai versi baru (draft). Versi yang disetujui tidak diubah.');
            Http::redirect("/projects/$uuid/script?tab={$s['kind']}&v=$new");
        }
        if ($content !== $s['content']) {
            Database::update('scripts', ['content' => $content], "id = ? AND status = 'draft'", [$s['id']]);
            Audit::log('script_edited', 'project', (int) $p['id'], ['kind' => $s['kind'], 'script_id' => (int) $s['id']]);
            Flash::set('success', 'Perubahan disimpan.');
        } else {
            Flash::set('info', 'Tidak ada perubahan.');
        }
        Http::redirect("/projects/$uuid/script?tab={$s['kind']}&v={$s['id']}");
    }

    /** Naskah/outline ditulis atau ditempel sendiri (tanpa AI) → versi baru (draft). */
    public function manual(string $uuid, string $kind): void
    {
        $p = $this->writable($uuid);
        if (!in_array($kind, ['outline', 'script'], true)) {
            $this->back($p, 'outline', 'Jenis tidak valid.');
        }
        $content = mb_substr(trim(str_replace("\r\n", "\n", (string) ($_POST['content'] ?? ''))), 0, 200000);
        if ($content === '') {
            $this->back($p, $kind, 'Isi tidak boleh kosong.');
        }
        $id = Script::create((int) $p['id'], $kind, $content, ['source' => 'manual', 'created_by' => Auth::id()]);
        Audit::log('script_edited', 'project', (int) $p['id'], ['kind' => $kind, 'to' => $id, 'manual' => true]);
        $n = $kind === 'script' ? count(\App\Services\ScriptParser::parse($content)) : 0;
        Flash::set('success', 'Disimpan sebagai versi baru (draft).' . ($kind === 'script' ? " Terbaca $n adegan. Periksa, lalu Setujui." : ''));
        Http::redirect("/projects/$uuid/script?tab=$kind&v=$id");
    }

    public function approve(string $uuid, string $id): void
    {
        $p = $this->writable($uuid);
        $s = $this->version($p, $id, ['outline', 'script']);
        if ($s['status'] === 'approved') {
            Http::redirect("/projects/$uuid/script?tab={$s['kind']}&v={$s['id']}");
        }
        Database::update('scripts', ['status' => 'approved', 'approved_at' => date('Y-m-d H:i:s'), 'approved_by' => Auth::id()], 'id = ?', [$s['id']]);
        // Majukan posisi alur produksi (tidak pernah mundur)
        $step = $s['kind'] === 'outline' ? 2 : 3;
        $upd = [];
        if ((int) $p['current_step'] < $step) {
            $upd['current_step'] = $step;
        }
        if ($s['kind'] === 'script' && in_array($p['status'], ['idea', 'scripting'], true)) {
            $upd['status'] = 'pre_production';
        }
        if ($upd) {
            Database::update('projects', $upd, 'id = ?', [$p['id']]);
        }
        Audit::log('script_approved', 'project', (int) $p['id'], ['kind' => $s['kind'], 'script_id' => (int) $s['id'], 'version' => (int) $s['version']]);
        $next = $s['kind'] === 'outline' ? ' Sekarang Anda bisa membuat naskah & dialog.' : ' Naskah siap untuk tahap Karakter & Scene (PHASE 3–4).';
        Flash::set('success', Script::KINDS[$s['kind']] . ' v' . (int) $s['version'] . ' disetujui dan dikunci.' . $next);
        Http::redirect("/projects/$uuid/script?tab=" . ($s['kind'] === 'outline' ? 'script' : 'script') . ($s['kind'] === 'script' ? "&v={$s['id']}" : ''));
    }

    public function download(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        $s = $this->version($p, $id, ['outline', 'script']);
        $name = slugify($p['title']) . '_' . $s['kind'] . '_v' . (int) $s['version'] . '.txt';
        $header = $p['title'] . ' — ' . Script::KINDS[$s['kind']] . ' v' . (int) $s['version']
            . ($s['status'] === 'approved' ? ' (DISETUJUI)' : ' (DRAFT)') . "\n" . str_repeat('=', 60) . "\n\n";
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        echo $header . $s['content'] . "\n";
        exit;
    }

    // ------------------------------------------------------------------

    /** Jalankan panggilan AI tanpa mengunci sesi; ubah error menjadi pesan untuk pengguna. */
    private function ai(callable $fn, array $p, string $tab, array $old = [], int $v = 0): array
    {
        @set_time_limit(240);
        session_write_close();
        try {
            $r = $fn();
        } catch (GeminiException $e) {
            session_start();
            $this->back($p, $tab, $e->getMessage(), $old, $v);
        }
        session_start();
        return $r;
    }

    private function markScripting(array $p): void
    {
        if ($p['status'] === 'idea') {
            Database::update('projects', ['status' => 'scripting'], 'id = ?', [$p['id']]);
        }
    }

    private function back(array $p, string $tab, string $msg, array $old = [], int $v = 0): never
    {
        if ($old) {
            Flash::old($old);
        }
        Flash::set('error', $msg);
        Http::redirect('/projects/' . $p['uuid'] . '/script?tab=' . $tab . ($v ? "&v=$v" : ''));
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
        if ($p['archived_at'] !== null) {
            Flash::set('error', 'Proyek diarsipkan. Pulihkan dulu untuk mengubah naskah.');
            Http::redirect("/projects/$uuid");
        }
        return $p;
    }

    private function version(array $p, string $id, array $kinds): array
    {
        $s = ctype_digit($id) ? Script::find((int) $id, (int) $p['id']) : null;
        if (!$s || !in_array($s['kind'], $kinds, true)) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Versi tidak ditemukan']);
            exit;
        }
        return $s;
    }
}
