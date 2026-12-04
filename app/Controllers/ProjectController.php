<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Catalog;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\Upload;
use App\Core\View;
use App\Models\Project;
use App\Models\Setting;

final class ProjectController
{
    public function index(): void
    {
        $q = mb_substr(Http::input('q'), 0, 100);
        $status = Http::input('status');
        $type = Http::input('type');
        $archived = Http::input('view') === 'archived';
        $page = max(1, (int) Http::input('page', '1'));
        $result = Project::search($q, $status, $type, $archived, $page);
        View::render('projects/index', [
            'title' => $archived ? 'Arsip Proyek' : 'My Projects',
            'result' => $result,
            'filters' => compact('q', 'status', 'type', 'archived', 'page'),
        ]);
    }

    public function create(): void
    {
        View::render('projects/form', [
            'title' => 'New Film',
            'project' => null,
            'defaults' => [
                'aspect_ratio' => Setting::get('default_aspect_ratio', '16:9'),
                'language' => Setting::get('default_language', 'id'),
            ],
            'errors' => $_SESSION['_errors'] ?? [],
        ]);
        unset($_SESSION['_errors']);
    }

    public function store(): void
    {
        [$data, $errors] = Project::validate($_POST);
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Flash::old($_POST);
            Flash::set('error', 'Periksa kembali isian formulir.');
            Http::redirect('/projects/create');
        }
        $created = Project::create($data, (int) Auth::id());
        Audit::log('project_created', 'project', $created['id'], ['title' => $data['title']]);
        Flash::set('success', 'Proyek "' . $data['title'] . '" berhasil dibuat.');
        Http::redirect('/projects/' . $created['uuid']);
    }

    public function show(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        View::render('projects/show', [
            'title' => $p['title'],
            'p' => $p,
            'history' => Database::all(
                'SELECT a.*, u.display_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.id DESC LIMIT 15',
                ['project', $p['id']]
            ),
            'maxImageMb' => (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'),
            'assets' => \App\Models\Asset::forProject((int) $p['id']),
            'approvedOutline' => \App\Models\Script::activeApproved((int) $p['id'], 'outline'),
            'aiReady' => \App\Services\Gemini::configured(),
            'guide' => \App\Services\ProjectGuide::build($p),
            'attachable' => \App\Services\ProjectGuide::attachable((int) $p['id']),
        ]);
    }

    /** Pasang aset pustaka yang sudah ada ke proyek ini (tanpa pindah halaman). */
    public function attachAssets(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        $n = 0;
        foreach ((array) ($_POST['asset_ids'] ?? []) as $aid) {
            $a = \App\Models\Asset::find((int) $aid);
            if ($a && !$a['archived_at']) {
                \App\Models\Asset::attach((int) $p['id'], (int) $a['id']);
                Audit::log('asset_attached', 'project', (int) $p['id'], ['asset' => (int) $a['id']]);
                $n++;
            }
        }
        Flash::set($n ? 'success' : 'error', $n ? "$n aset dipasang ke proyek. Ketuk \"Perbarui dari naskah\" di Storyboard agar adegan ikut memakainya." : 'Pilih aset yang mau dipasang.');
        Http::redirect('/projects/' . $uuid . '#aset');
    }

    public function edit(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        View::render('projects/form', [
            'title' => 'Edit: ' . $p['title'],
            'project' => $p,
            'defaults' => [],
            'errors' => $_SESSION['_errors'] ?? [],
        ]);
        unset($_SESSION['_errors']);
    }

    public function update(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        [$data, $errors] = Project::validate($_POST);
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            Flash::old($_POST);
            Flash::set('error', 'Periksa kembali isian formulir.');
            Http::redirect("/projects/$uuid/edit");
        }
        $changed = [];
        foreach ($data as $k => $v) {
            if ((string) $p[$k] !== (string) $v) {
                $changed[] = $k;
            }
        }
        if ($changed) {
            $data['slug'] = slugify($data['title']);
            Database::update('projects', $data, 'id = ?', [$p['id']]);
            Audit::log('project_updated', 'project', (int) $p['id'], ['fields' => $changed]);
            Flash::set('success', 'Perubahan proyek disimpan.');
        } else {
            Flash::set('info', 'Tidak ada perubahan.');
        }
        Http::redirect("/projects/$uuid");
    }

    public function updateStep(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        $step = (int) Http::input('step');
        if (!isset(Catalog::STEPS[$step])) {
            Flash::set('error', 'Langkah tidak valid.');
            Http::redirect("/projects/$uuid");
        }
        Database::update('projects', ['current_step' => $step], 'id = ?', [$p['id']]);
        Audit::log('project_updated', 'project', (int) $p['id'], ['current_step' => $step]);
        Flash::set('success', 'Posisi alur produksi diperbarui ke langkah ' . $step . ': ' . Catalog::STEPS[$step][0] . '.');
        Http::redirect("/projects/$uuid");
    }

    public function uploadCover(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        Storage::ensureProjectDirs($uuid);
        $res = Upload::store($_FILES['cover'] ?? [], Upload::IMAGE, (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'), Storage::projectDir($uuid) . '/cover');
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
            Http::redirect("/projects/$uuid");
        }
        // cover lama disimpan (tidak dihapus) agar data tidak hilang
        Database::update('projects', ['cover_path' => 'cover/' . $res['name']], 'id = ?', [$p['id']]);
        Audit::log('project_cover_uploaded', 'project', (int) $p['id'], ['file' => $res['name']]);
        Flash::set('success', 'Cover proyek diperbarui.');
        Http::redirect("/projects/$uuid");
    }

    public function archive(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        Database::update('projects', ['archived_at' => date('Y-m-d H:i:s')], 'id = ?', [$p['id']]);
        Audit::log('project_archived', 'project', (int) $p['id']);
        Flash::set('success', 'Proyek diarsipkan. Semua file & data tetap tersimpan dan bisa dipulihkan.');
        Http::redirect('/projects');
    }

    public function restore(string $uuid): void
    {
        $p = $this->findOr404($uuid);
        Database::update('projects', ['archived_at' => null], 'id = ?', [$p['id']]);
        Audit::log('project_restored', 'project', (int) $p['id']);
        Flash::set('success', 'Proyek dipulihkan.');
        Http::redirect("/projects/$uuid");
    }

    private function findOr404(string $uuid): array
    {
        $p = Project::findByUuid($uuid);
        if (!$p) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Proyek tidak ditemukan']);
            exit;
        }
        return $p;
    }
}
