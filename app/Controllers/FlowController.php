<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\Upload;
use App\Core\View;
use App\Models\Project;
use App\Models\Scene;
use App\Services\AiProduction;
use App\Services\ScenePrompt;

/**
 * PHASE 6: Flow Assistant — semiotomatis & resmi: aplikasi menyiapkan prompt + gambar,
 * Owner membuat video di Google Flow (kredit langganan), lalu mengunggah hasilnya ke sini.
 */
final class FlowController
{
    public function show(string $uuid): void
    {
        $p = $this->project($uuid);
        $scenes = Scene::forProject((int) $p['id']);
        foreach ($scenes as &$s) {
            $s['flow_prompt'] = AiProduction::charsOnly((int) $p['id']) || !$s['video_prompt']
                ? ScenePrompt::video($p, $s, AiProduction::aiAssets($s))
                : $s['video_prompt'];
        }
        unset($s);
        View::render('flow/show', [
            'title' => 'Flow Assistant: ' . $p['title'],
            'p' => $p,
            'scenes' => $scenes,
            'maxMb' => (int) Env::get('UPLOAD_MAX_VIDEO_MB', '500'),
        ]);
    }

    public function upload(string $uuid, string $scene): void
    {
        $p = $this->project($uuid);
        $row = Database::one('SELECT * FROM scenes WHERE id = ? AND project_id = ?', [(int) $scene, $p['id']]);
        if (!$row) {
            http_response_code(404);
            exit;
        }
        $s = Scene::hydrate($row);
        @set_time_limit(300);
        $res = Upload::store($_FILES['video'] ?? [], Upload::VIDEO, (int) Env::get('UPLOAD_MAX_VIDEO_MB', '500'), Storage::projectDir($uuid) . '/video');
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
            Http::redirect("/projects/$uuid/flow#s{$s['id']}");
        }
        Scene::snapshot($s, 'Sebelum video dari Flow dipasang');
        $upd = ['video_path' => 'video/' . $res['name']];
        if (in_array($s['status'], ['approved', 'generating'], true)) {
            $upd['status'] = 'completed';
        }
        Database::update('scenes', $upd, 'id = ?', [$s['id']]);
        if ((int) $p['current_step'] < 10) {
            Database::update('projects', ['current_step' => 10, 'status' => 'production'], 'id = ?', [$p['id']]);
        }
        Audit::log('scene_video_upload', 'project', (int) $p['id'], ['scene' => (int) $s['scene_number']]);
        Flash::set('success', 'Video Adegan ' . (int) $s['scene_number'] . ' dari Flow dipasang.' . (isset($upd['status']) ? ' Status adegan: Selesai.' : ''));
        Http::redirect("/projects/$uuid/flow#s{$s['id']}");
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
