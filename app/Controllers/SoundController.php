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
use App\Services\AudioLibrary;
use App\Services\ElevenLabs;

/** PHASE 5: Sound Studio — musik latar proyek, SFX per adegan, volume suara asli video. */
final class SoundController
{
    public function show(string $uuid): void
    {
        $p = $this->project($uuid);
        $scenes = Scene::forProject((int) $p['id']);
        View::render('sound/show', [
            'title' => 'Sound Studio: ' . $p['title'],
            'p' => $p,
            'music' => AudioLibrary::music((int) $p['id']),
            'scenes' => array_map(fn($s) => $s + ['sfx' => AudioLibrary::sfx((int) $s['id']), 'sfx_prompt' => AudioLibrary::sfxPrompt($s)], $scenes),
            'elevenlabs' => ElevenLabs::configured(),
            'quota' => ElevenLabs::configured() ? ElevenLabs::quota() : null,
            'maxMb' => (int) Env::get('UPLOAD_MAX_AUDIO_MB', '30'),
        ]);
    }

    public function uploadMusic(string $uuid): void
    {
        $p = $this->project($uuid);
        $res = Upload::store($_FILES['audio'] ?? [], Upload::AUDIO, (int) Env::get('UPLOAD_MAX_AUDIO_MB', '30'), Storage::projectDir($uuid) . '/audio/music');
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
        } else {
            AudioLibrary::addTrack($p, null, 'music', $res['path'], (string) ($_FILES['audio']['name'] ?? 'musik'), (int) Http::input('volume') ?: 25);
            Audit::log('audio_track', 'project', (int) $p['id'], ['kind' => 'music']);
            Flash::set('success', 'Musik latar disimpan. Pastikan musiknya milik Anda atau berlisensi.');
        }
        Http::redirect("/projects/$uuid/sound");
    }

    public function uploadSfx(string $uuid, string $scene): void
    {
        $p = $this->project($uuid);
        $s = $this->scene($p, (int) $scene);
        $res = Upload::store($_FILES['audio'] ?? [], Upload::AUDIO, (int) Env::get('UPLOAD_MAX_AUDIO_MB', '30'), Storage::projectDir($uuid) . '/audio/sfx');
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
        } else {
            AudioLibrary::addTrack($p, (int) $s['id'], 'sfx', $res['path'], (string) ($_FILES['audio']['name'] ?? 'sfx'), (int) Http::input('volume') ?: 60);
            Audit::log('audio_track', 'project', (int) $p['id'], ['kind' => 'sfx', 'scene' => (int) $s['scene_number']]);
            Flash::set('success', 'Efek suara Adegan ' . (int) $s['scene_number'] . ' disimpan.');
        }
        Http::redirect("/projects/$uuid/sound#s{$s['id']}");
    }

    /** Buat SFX satu adegan otomatis (ElevenLabs sound-generation). */
    public function generateSfx(string $uuid, string $scene): void
    {
        $p = $this->project($uuid);
        $s = $this->scene($p, (int) $scene);
        if (Http::input('prompt') !== '') {
            AudioLibrary::setSfxPrompt((int) $s['id'], Http::input('prompt'));
        }
        session_write_close();
        $err = $this->makeSfx($p, $s);
        session_start();
        Flash::set($err ? 'error' : 'success', $err ?: 'Efek suara Adegan ' . (int) $s['scene_number'] . ' dibuat otomatis.');
        Http::redirect("/projects/$uuid/sound#g{$s['id']}");
    }

    /** Buat SFX untuk semua adegan yang belum punya (setelah disetujui). */
    public function generateAllSfx(string $uuid): void
    {
        $p = $this->project($uuid);
        if (empty($_POST['agree'])) {
            Flash::set('error', 'Centang persetujuan pemakaian kuota ElevenLabs terlebih dahulu.');
            Http::redirect("/projects/$uuid/sound");
        }
        @set_time_limit(290);
        session_write_close();
        $ok = 0;
        $errors = [];
        $started = time();
        foreach (Scene::forProject((int) $p['id']) as $s) {
            if (AudioLibrary::sfx((int) $s['id'])) {
                continue;
            }
            if (time() - $started > 230) {
                $errors[] = 'Waktu habis — ketuk lagi untuk melanjutkan.';
                break;
            }
            $err = $this->makeSfx($p, $s);
            if ($err) {
                $errors[] = 'Adegan ' . (int) $s['scene_number'] . ': ' . $err;
                break;
            }
            $ok++;
        }
        session_start();
        if ($ok) {
            Flash::set('success', "$ok efek suara adegan dibuat otomatis.");
        }
        foreach ($errors as $e) {
            Flash::set('error', $e);
        }
        if (!$ok && !$errors) {
            Flash::set('error', 'Semua adegan sudah punya efek suara.');
        }
        Http::redirect("/projects/$uuid/sound");
    }

    private function makeSfx(array $p, array $s): ?string
    {
        try {
            [$mp3, $cost] = ElevenLabs::soundEffect(AudioLibrary::sfxPrompt($s), (float) max(1, (int) $s['duration_sec']));
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $dir = Storage::projectDir($p['uuid']) . '/audio/sfx';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Ymd_His') . '_auto_s' . (int) $s['id'] . '_' . bin2hex(random_bytes(3)) . '.mp3';
        file_put_contents($file, $mp3);
        if (!in_array((new \finfo(FILEINFO_MIME_TYPE))->file($file), ['audio/mpeg', 'audio/mp3', 'application/octet-stream'], true)) {
            @unlink($file);
            return 'ElevenLabs tidak mengembalikan audio yang valid.';
        }
        AudioLibrary::addTrack($p, (int) $s['id'], 'sfx', $file, 'Otomatis (ElevenLabs)' . ($cost ? " · $cost kredit" : ''), 50);
        Audit::log('audio_track', 'project', (int) $p['id'], ['kind' => 'sfx', 'scene' => (int) $s['scene_number'], 'source' => 'elevenlabs', 'cost' => $cost]);
        return null;
    }

    /** Simpan semua volume sekaligus. */
    public function volumes(string $uuid): void
    {
        $p = $this->project($uuid);
        $clamp = fn($v) => max(0, min(100, (int) $v));
        if (isset($_POST['music_volume']) && ($m = AudioLibrary::music((int) $p['id']))) {
            Database::update('audio_tracks', ['volume' => $clamp($_POST['music_volume'])], 'id = ?', [$m['id']]);
        }
        foreach (Scene::forProject((int) $p['id']) as $s) {
            if (isset($_POST['video_volume'][$s['id']])) {
                Database::update('scenes', ['video_volume' => $clamp($_POST['video_volume'][$s['id']])], 'id = ?', [$s['id']]);
            }
            if (isset($_POST['sfx_volume'][$s['id']]) && ($x = AudioLibrary::sfx((int) $s['id']))) {
                Database::update('audio_tracks', ['volume' => $clamp($_POST['sfx_volume'][$s['id']])], 'id = ?', [$x['id']]);
            }
        }
        Flash::set('success', 'Volume disimpan. Render ulang di Film Editor untuk mendengar hasilnya.');
        Http::redirect("/projects/$uuid/sound");
    }

    /** Lepas musik/SFX (diarsipkan, file tidak dihapus). */
    public function remove(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        Database::query('UPDATE audio_tracks SET archived_at = NOW() WHERE id = ? AND project_id = ?', [(int) $id, $p['id']]);
        Flash::set('success', 'Audio dilepas dari proyek (file tetap tersimpan).');
        Http::redirect("/projects/$uuid/sound");
    }

    public function media(string $id): void
    {
        $r = Database::one('SELECT t.path, p.uuid FROM audio_tracks t JOIN projects p ON p.id = t.project_id WHERE t.id = ?', [(int) $id]);
        $path = $r ? Storage::resolve($r['uuid'], $r['path']) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        Storage::stream($path, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'audio/mpeg');
    }

    private function scene(array $p, int $id): array
    {
        $s = Database::one('SELECT * FROM scenes WHERE id = ? AND project_id = ?', [$id, $p['id']]);
        if (!$s) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Adegan tidak ditemukan']);
            exit;
        }
        return $s;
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
