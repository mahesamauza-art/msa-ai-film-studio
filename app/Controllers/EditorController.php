<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\SystemCheck;
use App\Core\View;
use App\Models\Project;
use App\Services\FilmRenderer;

/** PHASE 7 (awal): Film Editor — gabung adegan + subtitle → MP4. */
final class EditorController
{
    private const MODES = ['editor' => 'Film Editor', 'voice' => 'Voice Studio', 'sound' => 'Sound Studio', 'flow' => 'Flow Assistant', 'export' => 'Export Studio'];

    /** /editor, /voice, /sound, /flow, /export → pilih proyek. */
    public function picker(string $mode = 'editor'): void
    {
        $mode = isset(self::MODES[$mode]) ? $mode : 'editor';
        $projects = Database::all('SELECT p.*, (SELECT COUNT(*) FROM scenes s WHERE s.project_id = p.id) AS scene_count FROM projects p WHERE p.archived_at IS NULL ORDER BY p.updated_at DESC');
        if (count($projects) === 1) {
            Http::redirect('/projects/' . $projects[0]['uuid'] . '/' . $mode);
        }
        View::render('editor/picker', ['title' => self::MODES[$mode], 'mode' => $mode, 'projects' => $projects]);
    }

    /** PHASE 8: Export Studio. */
    public function exports(string $uuid): void
    {
        $p = $this->project($uuid);
        $all = Database::all('SELECT * FROM renders WHERE project_id = ? ORDER BY id DESC LIMIT 30', [$p['id']]);
        $films = array_values(array_filter($all, fn($r) => $r['status'] === 'done' && !str_contains((string) $r['options'], '"type":"export"')));
        $exports = array_values(array_filter($all, fn($r) => str_contains((string) $r['options'], '"type":"export"')));
        View::render('export/show', ['title' => 'Export Studio: ' . $p['title'], 'p' => $p, 'films' => $films, 'exports' => $exports]);
    }

    public function export(string $uuid): void
    {
        $p = $this->project($uuid);
        $src = (int) Http::input('source');
        $preset = Http::input('preset');
        if (!isset(FilmRenderer::PRESETS[$preset]) || !Database::value("SELECT COUNT(*) FROM renders WHERE id = ? AND project_id = ? AND status = 'done'", [$src, $p['id']])) {
            Flash::set('error', 'Pilih hasil render dan preset yang valid.');
            Http::redirect("/projects/$uuid/export");
        }
        if (Database::value("SELECT COUNT(*) FROM renders WHERE project_id = ? AND status IN ('queued','running')", [$p['id']])) {
            Flash::set('error', 'Masih ada render/ekspor yang berjalan. Tunggu sampai selesai.');
            Http::redirect("/projects/$uuid/export");
        }
        $id = Database::insert('renders', ['project_id' => $p['id'], 'status' => 'queued', 'options' => json_encode(['type' => 'export', 'source' => $src, 'preset' => $preset]), 'progress' => 'antre', 'created_by' => Auth::id()]);
        Audit::log('export_started', 'project', (int) $p['id'], ['render' => $id, 'preset' => $preset]);
        FilmRenderer::spawn($id);
        Flash::set('success', 'Ekspor dimulai: ' . FilmRenderer::PRESETS[$preset][0] . '.');
        Http::redirect("/projects/$uuid/export");
    }

    public function show(string $uuid): void
    {
        $p = $this->project($uuid);
        $plan = FilmRenderer::plan($p);
        View::render('editor/show', [
            'title' => 'Film Editor: ' . $p['title'],
            'p' => $p,
            'plan' => $plan,
            'renders' => Database::all("SELECT * FROM renders WHERE project_id = ? AND (options IS NULL OR options NOT LIKE '%\"type\":\"export\"%') ORDER BY id DESC LIMIT 10", [$p['id']]),
            'music' => \App\Services\AudioLibrary::music((int) $p['id']),
            'voiceCount' => array_column(Database::all('SELECT scene_id, COUNT(*) n FROM voice_lines WHERE project_id = ? AND archived_at IS NULL GROUP BY scene_id', [$p['id']]), 'n', 'scene_id'),
            'ffmpeg' => SystemCheck::ffmpegVersion(),
            'size' => FilmRenderer::SIZES[$p['aspect_ratio']] ?? FilmRenderer::SIZES['9:16'],
        ]);
    }

    public function render(string $uuid): void
    {
        $p = $this->project($uuid);
        if (SystemCheck::ffmpegVersion() === null) {
            Flash::set('error', 'FFmpeg tidak ditemukan di server.');
            Http::redirect("/projects/$uuid/editor");
        }
        if (Database::value("SELECT COUNT(*) FROM renders WHERE project_id = ? AND status IN ('queued','running')", [$p['id']])) {
            Flash::set('error', 'Masih ada render yang berjalan. Tunggu sampai selesai.');
            Http::redirect("/projects/$uuid/editor");
        }
        $opt = ['subtitles' => !empty($_POST['subtitles']), 'skip_empty' => !empty($_POST['skip_empty']), 'music' => !empty($_POST['music'])];
        $id = Database::insert('renders', ['project_id' => $p['id'], 'status' => 'queued', 'options' => json_encode($opt), 'progress' => 'antre', 'created_by' => Auth::id()]);
        Audit::log('render_started', 'project', (int) $p['id'], ['render' => $id] + $opt);
        FilmRenderer::spawn($id);
        Flash::set('success', 'Render dimulai. Biasanya 1–3 menit; halaman ini memperbarui diri sendiri.');
        Http::redirect("/projects/$uuid/editor");
    }

    /** Status render (JSON) — bentuk sama dengan status job AI agar bisa dipantau oleh JS yang sama. */
    public function status(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        $r = Database::one('SELECT status, progress, error FROM renders WHERE id = ? AND project_id = ?', [(int) $id, $p['id']]);
        header('Content-Type: application/json');
        echo json_encode([
            'status' => $r ? ($r['status'] === 'running' ? 'merender ' . $r['progress'] : $r['status']) : 'failed',
            'done' => !$r || in_array($r['status'], ['done', 'failed'], true),
            'error' => $r['error'] ?? null,
        ]);
    }

    public function media(string $id): void
    {
        $r = Database::one('SELECT r.*, p.uuid, p.title FROM renders r JOIN projects p ON p.id = r.project_id WHERE r.id = ?', [(int) $id]);
        $srt = Http::input('srt') === '1';
        $rel = $r ? ($srt ? $r['srt_path'] : $r['output_path']) : null;
        $path = $rel ? Storage::resolve($r['uuid'], $rel) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        $slug = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $r['title']), '-') ?: 'film';
        $ext = $srt ? 'srt' : strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $download = Http::input('dl') === '1' || $srt ? $slug . '_' . (int) $r['id'] . '.' . $ext : null;
        Storage::stream($path, $srt ? 'application/x-subrip' : ($ext === 'mp3' ? 'audio/mpeg' : 'video/mp4'), $download);
    }

    private function project(string $uuid): array
    {
        $p = Project::findByUuid($uuid);
        if (!$p || $p['archived_at']) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Proyek tidak ditemukan']);
            exit;
        }
        return $p;
    }
}
