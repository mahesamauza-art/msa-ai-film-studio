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
use App\Models\Script;
use App\Services\AssetAI;
use App\Services\Gemini;
use App\Services\GeminiException;

/** Character Studio, Location Studio, Prop Library (satu controller, tiga jenis aset). */
final class AssetController
{
    public function index(string $slug): void
    {
        $type = $this->type($slug);
        $archived = Http::input('view') === 'archived';
        $q = mb_substr(Http::input('q'), 0, 100);
        View::render('assets/index', [
            'title' => Asset::TYPES[$type]['studio'],
            'type' => $type, 'cfg' => Asset::TYPES[$type],
            'items' => Asset::list($type, $q, $archived),
            'q' => $q, 'archived' => $archived,
        ]);
    }

    public function create(string $slug): void
    {
        $type = $this->type($slug);
        View::render('assets/form', [
            'title' => 'Tambah ' . Asset::TYPES[$type]['label'],
            'type' => $type, 'cfg' => Asset::TYPES[$type], 'a' => null,
            'errors' => $this->pullErrors(),
            'projectId' => (int) Http::input('project'),
        ]);
    }

    public function store(string $slug): void
    {
        $type = $this->type($slug);
        [$data, $err] = Asset::validate($type, $_POST);
        if (!$err && Asset::findByName($type, $data['name'])) {
            $err['name'] = 'Nama ini sudah ada di perpustakaan. Gunakan aset yang ada atau beri nama lain.';
        }
        if ($err) {
            $_SESSION['_errors'] = $err;
            Flash::old($_POST);
            Flash::set('error', 'Periksa kembali isian formulir.');
            Http::redirect("/$slug/create");
        }
        $id = Asset::create($type, $data);
        if ($pid = (int) Http::input('project_id')) {
            if (Database::value('SELECT id FROM projects WHERE id = ?', [$pid])) {
                Asset::attach($pid, $id);
            }
        }
        Audit::log('asset_created', $type, $id, ['name' => $data['name']]);
        Flash::set('success', Asset::TYPES[$type]['label'] . ' "' . $data['name'] . '" dibuat. Tambahkan foto referensi, lalu kunci jika desain sudah final.');
        Http::redirect("/$slug/$id");
    }

    public function show(string $slug, string $id): void
    {
        [$type, $a] = $this->asset($slug, $id);
        $imgs = Asset::images((int) $a['id']);
        $cartoonJobs = Database::all("SELECT * FROM ai_jobs WHERE asset_id = ? AND status IN ('pending','processing','done') ORDER BY id DESC", [$a['id']]);
        View::render('assets/show', [
            'cartoonJobs' => $cartoonJobs,
            'aiportReady' => \App\Services\AIport::configured(),
            'aiportPrice' => \App\Services\AIport::imagePrice(),
            'geminiImage' => \App\Services\Gemini::imageModel(),
            'title' => $a['name'],
            'type' => $type, 'cfg' => Asset::TYPES[$type], 'a' => $a,
            'images' => $imgs,
            'main' => $a['main_image_id'] ? array_values(array_filter($imgs, fn($i) => (int) $i['id'] === (int) $a['main_image_id']))[0] ?? null : null,
            'projects' => Asset::projects((int) $a['id']),
            'allProjects' => Database::all('SELECT id, title FROM projects WHERE archived_at IS NULL ORDER BY title'),
            'revisions' => Database::all('SELECT r.*, u.display_name FROM asset_revisions r LEFT JOIN users u ON u.id = r.created_by WHERE r.asset_id = ? ORDER BY r.id DESC LIMIT 10', [$a['id']]),
            'prompt' => Asset::promptBlock($a),
            'aiReady' => Gemini::configured(),
            'maxMb' => (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'),
        ]);
    }

    public function edit(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        View::render('assets/form', [
            'title' => 'Edit: ' . $a['name'],
            'type' => $type, 'cfg' => Asset::TYPES[$type], 'a' => $a,
            'errors' => $this->pullErrors(), 'projectId' => 0,
        ]);
    }

    public function update(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        [$data, $err] = Asset::validate($type, $_POST);
        $dup = $err ? null : Asset::findByName($type, $data['name']);
        if ($dup && (int) $dup['id'] !== (int) $a['id']) {
            $err['name'] = 'Nama ini sudah dipakai aset lain.';
        }
        if ($err) {
            $_SESSION['_errors'] = $err;
            Flash::old($_POST);
            Flash::set('error', 'Periksa kembali isian formulir.');
            Http::redirect("/$slug/{$a['id']}/edit");
        }
        if ($data['name'] === $a['name'] && $data['summary'] === $a['summary'] && $data['attributes'] === $a['attributes']) {
            Flash::set('info', 'Tidak ada perubahan.');
            Http::redirect("/$slug/{$a['id']}");
        }
        Asset::snapshot($a, 'Sebelum diedit');
        Database::update('assets', $data, 'id = ? AND is_locked = 0', [$a['id']]);
        Audit::log('asset_updated', $type, (int) $a['id']);
        Flash::set('success', 'Perubahan disimpan. Versi sebelumnya tersimpan di riwayat.');
        Http::redirect("/$slug/{$a['id']}");
    }

    public function uploadImage(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        Asset::ensureDir($type, (int) $a['id']);
        $res = Upload::store($_FILES['image'] ?? [], Upload::IMAGE, (int) Env::get('UPLOAD_MAX_IMAGE_MB', '10'), Asset::dir($type, (int) $a['id']));
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
            Http::redirect("/$slug/{$a['id']}");
        }
        $kind = Http::input('kind');
        $kind = isset(Asset::IMAGE_KINDS[$kind]) ? $kind : 'reference';
        $imgId = Database::insert('asset_images', [
            'asset_id' => $a['id'], 'kind' => $kind,
            'label' => mb_substr(Http::input('label'), 0, 120) ?: null,
            'path' => $res['name'], 'mime' => $res['mime'], 'created_by' => Auth::id(),
        ]);
        if ($kind === 'main' || !$a['main_image_id']) {
            Asset::snapshot($a, 'Sebelum foto utama diganti');
            Database::update('asset_images', ['kind' => 'reference'], "asset_id = ? AND kind = 'main' AND id <> ?", [$a['id'], $imgId]);
            Database::update('asset_images', ['kind' => 'main'], 'id = ?', [$imgId]);
            Database::update('assets', ['main_image_id' => $imgId], 'id = ?', [$a['id']]);
        }
        Audit::log('asset_image_uploaded', $type, (int) $a['id'], ['image' => $imgId]);
        Flash::set('success', 'Foto diunggah.');
        Http::redirect("/$slug/{$a['id']}");
    }

    public function setMain(string $slug, string $id, string $img): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        $row = Database::one('SELECT * FROM asset_images WHERE id = ? AND asset_id = ? AND archived_at IS NULL', [(int) $img, $a['id']]);
        if ($row) {
            Asset::snapshot($a, 'Sebelum foto utama diganti');
            Database::update('asset_images', ['kind' => 'reference'], "asset_id = ? AND kind = 'main'", [$a['id']]);
            Database::update('asset_images', ['kind' => 'main'], 'id = ?', [$row['id']]);
            Database::update('assets', ['main_image_id' => $row['id']], 'id = ?', [$a['id']]);
            Audit::log('asset_updated', $type, (int) $a['id'], ['main_image' => (int) $row['id']]);
            Flash::set('success', 'Foto utama diganti.');
        }
        Http::redirect("/$slug/{$a['id']}");
    }

    public function hideImage(string $slug, string $id, string $img): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        if ((int) $img === (int) $a['main_image_id']) {
            Flash::set('error', 'Foto utama tidak bisa disembunyikan. Pilih foto utama lain dulu.');
            Http::redirect("/$slug/{$a['id']}");
        }
        Database::update('asset_images', ['archived_at' => date('Y-m-d H:i:s')], 'id = ? AND asset_id = ?', [(int) $img, $a['id']]);
        Audit::log('asset_updated', $type, (int) $a['id'], ['hidden_image' => (int) $img]);
        Flash::set('success', 'Foto disembunyikan dari galeri (file tetap tersimpan di server).');
        Http::redirect("/$slug/{$a['id']}");
    }

    public function lock(string $slug, string $id): void
    {
        [$type, $a] = $this->asset($slug, $id);
        if (!$a['is_locked']) {
            Asset::snapshot($a, 'Dikunci');
            Database::update('assets', ['is_locked' => 1, 'locked_at' => date('Y-m-d H:i:s'), 'locked_by' => Auth::id()], 'id = ?', [$a['id']]);
            Audit::log('asset_locked', $type, (int) $a['id']);
            Flash::set('success', '🔒 ' . $a['name'] . ' dikunci. Desain, foto utama, dan deskripsinya tidak bisa diubah AI maupun formulir sampai Anda membuka kunci.');
        }
        Http::redirect("/$slug/{$a['id']}");
    }

    public function unlock(string $slug, string $id): void
    {
        [$type, $a] = $this->asset($slug, $id);
        $reason = mb_substr(Http::input('reason'), 0, 200);
        if (mb_strlen($reason) < 3) {
            Flash::set('error', 'Tulis alasan membuka kunci (dicatat di riwayat).');
            Http::redirect("/$slug/{$a['id']}");
        }
        if ($a['is_locked']) {
            Asset::snapshot($a, 'Dibuka: ' . $reason);
            Database::update('assets', ['is_locked' => 0, 'locked_at' => null, 'locked_by' => null], 'id = ?', [$a['id']]);
            Audit::log('asset_unlocked', $type, (int) $a['id'], ['reason' => $reason]);
            Flash::set('success', 'Kunci dibuka. Jangan lupa kunci lagi setelah selesai mengubah.');
        }
        Http::redirect("/$slug/{$a['id']}");
    }

    public function archive(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        Database::update('assets', ['archived_at' => date('Y-m-d H:i:s')], 'id = ?', [$a['id']]);
        Audit::log('asset_archived', $type, (int) $a['id']);
        Flash::set('success', $a['name'] . ' diarsipkan (data & foto tetap tersimpan).');
        Http::redirect("/$slug");
    }

    public function restore(string $slug, string $id): void
    {
        [$type, $a] = $this->asset($slug, $id);
        Database::update('assets', ['archived_at' => null], 'id = ?', [$a['id']]);
        Audit::log('asset_restored', $type, (int) $a['id']);
        Flash::set('success', $a['name'] . ' dipulihkan.');
        Http::redirect("/$slug/{$a['id']}");
    }

    public function attach(string $slug, string $id): void
    {
        [$type, $a] = $this->asset($slug, $id);
        $pid = (int) Http::input('project_id');
        $p = Database::one('SELECT id, title FROM projects WHERE id = ?', [$pid]);
        if ($p) {
            Asset::attach($pid, (int) $a['id']);
            Audit::log('asset_attached', 'project', $pid, ['asset' => (int) $a['id']]);
            Flash::set('success', $a['name'] . ' dipakai di proyek "' . $p['title'] . '".');
        }
        Http::redirect("/$slug/{$a['id']}");
    }

    /** Isi deskripsi dari foto referensi dengan Gemini (hanya aset tidak terkunci). */
    public function describe(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        $img = Database::one('SELECT * FROM asset_images WHERE id = ? AND asset_id = ? AND archived_at IS NULL', [(int) Http::input('image_id'), $a['id']]);
        $path = $img ? Asset::imagePath($a, $img) : null;
        if (!$path) {
            Flash::set('error', 'Pilih foto referensi terlebih dahulu.');
            Http::redirect("/$slug/{$a['id']}");
        }
        @set_time_limit(180);
        session_write_close();
        try {
            $r = AssetAI::describeImage($a, $path, $img['mime']);
        } catch (GeminiException $e) {
            session_start();
            Flash::set('error', $e->getMessage());
            Http::redirect("/$slug/{$a['id']}");
        }
        session_start();
        $overwrite = !empty($_POST['overwrite']);
        $attr = $a['attr'];
        $filled = 0;
        foreach (Asset::TYPES[$type]['fields'] as $k => $_) {
            $v = trim((string) ($r['data'][$k] ?? ''));
            if ($v !== '' && ($overwrite || empty($attr[$k]))) {
                $attr[$k] = \App\Models\Asset::clip($v, 300); // cegah deskripsi AI yang kepanjangan
                $filled++;
            }
        }
        $summary = $a['summary'];
        if (($overwrite || !$summary) && !empty($r['data']['summary'])) {
            $summary = mb_substr((string) $r['data']['summary'], 0, 300);
        }
        Asset::snapshot($a, 'Sebelum diisi AI dari foto');
        Database::update('assets', ['attributes' => json_encode($attr, JSON_UNESCAPED_UNICODE), 'summary' => $summary], 'id = ? AND is_locked = 0', [$a['id']]);
        Audit::log('asset_ai_described', $type, (int) $a['id'], ['image' => (int) $img['id'], 'fields' => $filled]);
        Flash::set('success', "AI membaca foto dan mengisi $filled field. Periksa hasilnya, sunting bila perlu, lalu kunci.");
        Http::redirect("/$slug/{$a['id']}");
    }

    /** Foto asli → kartun 2D (Gemini langsung, atau AIport dengan persetujuan rupiah). */
    public function cartoon(string $slug, string $id): void
    {
        [$type, $a] = $this->unlocked($slug, $id);
        $img = Database::one('SELECT * FROM asset_images WHERE id = ? AND asset_id = ? AND archived_at IS NULL', [(int) Http::input('image_id'), $a['id']]);
        $mode = Http::input('mode') === 'portrait' ? 'portrait' : 'sheet';
        $provider = Http::input('provider') === 'gemini' ? 'gemini' : 'aiport';
        if (!$img) {
            Flash::set('error', 'Pilih foto sumber.');
            Http::redirect("/$slug/{$a['id']}#kartun");
        }
        if ($provider === 'aiport') {
            if (empty($_POST['agree'])) {
                Flash::set('error', 'Centang persetujuan biaya AIport terlebih dahulu.');
                Http::redirect("/$slug/{$a['id']}#kartun");
            }
            $price = \App\Services\AIport::imagePrice();
            try {
                $bal = \App\Services\AIport::balance()['balance'];
                if ($bal < $price) {
                    throw new \App\Services\AIportException('Saldo AIport tidak cukup (Rp ' . number_format($bal, 0, ',', '.') . ').');
                }
                \App\Services\AiProduction::submitCartoon($a, $img, $mode, $price);
                Flash::set('success', 'Foto dikirim ke AIport. Hasil kartun masuk ke galeri ini dalam beberapa menit (halaman memperbarui sendiri).');
            } catch (\App\Services\AIportException $e) {
                Flash::set('error', $e->getMessage());
            }
            Http::redirect("/$slug/{$a['id']}#kartun");
        }
        $path = Asset::imagePath($a, $img);
        @set_time_limit(200);
        session_write_close();
        try {
            $r = \App\Services\Gemini::generateImage(\App\Services\AiProduction::cartoonPrompt($a, $mode), [[$img['mime'], $path]], $mode === 'sheet' ? '16:9' : '9:16', null);
            \App\Services\AiProduction::saveAssetImage($a, $r['bytes'], $r['mime'], $mode === 'sheet' ? 'Kartun 2D – character sheet (Gemini)' : 'Kartun 2D (Gemini)');
            session_start();
            Audit::log('asset_cartoon', $type, (int) $a['id'], ['provider' => 'gemini', 'mode' => $mode]);
            Flash::set('success', 'Kartun 2D jadi dan masuk galeri. Ketuk "Jadikan utama" bila sudah cocok, lalu Kunci.');
        } catch (\App\Services\GeminiException $e) {
            session_start();
            Flash::set('error', $e->getMessage());
        }
        Http::redirect("/$slug/{$a['id']}#kartun");
    }

    public function media(string $id, string $img): void
    {
        $a = Asset::find((int) $id);
        $row = $a ? Database::one('SELECT * FROM asset_images WHERE id = ? AND asset_id = ?', [(int) $img, $a['id']]) : null;
        $path = $row ? Asset::imagePath($a, $row) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        Storage::stream($path, $row['mime']);
    }

    // ---------- Aset di level proyek ----------

    /** Impor tokoh/lokasi/properti dari outline disetujui → aset baru (tidak terkunci) + dipasang ke proyek. */
    public function importFromOutline(string $uuid): void
    {
        $p = Project::findByUuid($uuid);
        if (!$p || $p['archived_at']) {
            Http::redirect('/projects');
        }
        $outline = Script::activeApproved((int) $p['id'], 'outline');
        if (!$outline) {
            Flash::set('error', 'Setujui outline di AI Scriptwriter terlebih dahulu.');
            Http::redirect("/projects/$uuid");
        }
        @set_time_limit(200);
        session_write_close();
        try {
            $r = AssetAI::importFromOutline($p, $outline['content']);
        } catch (GeminiException $e) {
            session_start();
            Flash::set('error', $e->getMessage());
            Http::redirect("/projects/$uuid");
        }
        session_start();
        $made = $linked = 0;
        $map = ['characters' => 'character', 'locations' => 'location', 'props' => 'prop'];
        foreach ($map as $key => $type) {
            foreach (array_slice($r['data'][$key] ?? [], 0, 15) as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $existing = Asset::findByName($type, $name);
                if ($existing) {
                    // Aset yang sudah ada (apalagi terkunci) TIDAK diubah — hanya dipasang ke proyek
                    Asset::attach((int) $p['id'], (int) $existing['id']);
                    $linked++;
                    continue;
                }
                [$data] = Asset::validate($type, $item);
                $id = Asset::create($type, $data, 'outline');
                Asset::attach((int) $p['id'], $id);
                $made++;
            }
        }
        Audit::log('asset_imported', 'project', (int) $p['id'], ['created' => $made, 'linked' => $linked, 'outline' => (int) $outline['id']]);
        Flash::set('success', "Dari outline v{$outline['version']}: $made aset baru dibuat" . ($linked ? ", $linked aset yang sudah ada dipasang (tidak diubah)" : '') . '. Periksa, tambahkan foto, lalu kunci.');
        Http::redirect("/projects/$uuid#aset");
    }

    public function detach(string $uuid, string $id): void
    {
        $p = Project::findByUuid($uuid);
        if ($p) {
            Database::query('DELETE FROM project_assets WHERE project_id = ? AND asset_id = ?', [$p['id'], (int) $id]);
            Audit::log('asset_detached', 'project', (int) $p['id'], ['asset' => (int) $id]);
            Flash::set('success', 'Aset dilepas dari proyek (aset tetap ada di perpustakaan).');
        }
        Http::redirect("/projects/$uuid#aset");
    }

    // ------------------------------------------------------------------

    private function type(string $slug): string
    {
        $t = Asset::typeBySlug($slug);
        if (!$t) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Halaman tidak ditemukan']);
            exit;
        }
        return $t;
    }

    /** @return array{0:string,1:array} */
    private function asset(string $slug, string $id): array
    {
        $type = $this->type($slug);
        $a = ctype_digit($id) ? Asset::find((int) $id) : null;
        if (!$a || $a['type'] !== $type) {
            http_response_code(404);
            View::render('errors/404', ['title' => Asset::TYPES[$type]['label'] . ' tidak ditemukan']);
            exit;
        }
        return [$type, $a];
    }

    /** Tolak perubahan pada aset terkunci (LOCK). */
    private function unlocked(string $slug, string $id): array
    {
        [$type, $a] = $this->asset($slug, $id);
        if ($a['is_locked']) {
            Flash::set('error', '🔒 ' . $a['name'] . ' terkunci. Buka kunci dulu (dengan alasan) jika memang ingin mengubah.');
            Http::redirect("/$slug/{$a['id']}");
        }
        return [$type, $a];
    }

    private function pullErrors(): array
    {
        $e = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return $e;
    }
}
