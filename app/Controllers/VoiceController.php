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

/** PHASE 5: Voice Studio — suara dialog per baris (ElevenLabs atau rekaman sendiri). */
final class VoiceController
{
    public function show(string $uuid): void
    {
        $p = $this->project($uuid);
        $voices = [];
        $voiceError = null;
        if (ElevenLabs::configured()) {
            try {
                $voices = ElevenLabs::voices();
            } catch (\RuntimeException $e) {
                $voiceError = $e->getMessage();
            }
        }
        $lines = AudioLibrary::lines($p);
        $missing = array_filter($lines, fn($l) => !$l['fresh']);
        View::render('voice/show', [
            'title' => 'Voice Studio: ' . $p['title'],
            'p' => $p,
            'characters' => array_values(AudioLibrary::speakerMap($p)),
            'voices' => $voices,
            'voiceError' => $voiceError,
            'configured' => ElevenLabs::configured(),
            'lines' => $lines,
            'missingChars' => array_sum(array_map(fn($l) => mb_strlen($l['text']), array_filter($missing, fn($l) => $l['voice']))),
            'missingCount' => count($missing),
            'quota' => ElevenLabs::configured() ? ElevenLabs::quota() : null,
            'maxMb' => (int) Env::get('UPLOAD_MAX_AUDIO_MB', '30'),
        ]);
    }

    public function refreshVoices(string $uuid): void
    {
        $this->project($uuid);
        try {
            $n = count(ElevenLabs::voices(true));
            Flash::set('success', "$n suara dimuat dari akun ElevenLabs.");
        } catch (\RuntimeException $e) {
            Flash::set('error', $e->getMessage());
        }
        Http::redirect("/projects/$uuid/voice");
    }

    public function assign(string $uuid): void
    {
        $p = $this->project($uuid);
        $byId = [];
        foreach (ElevenLabs::configured() ? $this->safeVoices() : [] as $v) {
            $byId[$v['id']] = $v;
        }
        $chars = AudioLibrary::speakerMap($p);
        $n = 0;
        foreach ($chars as $a) {
            $vid = (string) ($_POST['voice'][$a['id']] ?? '');
            if ($vid === '') {
                AudioLibrary::setVoiceForAsset((int) $a['id'], null);
            } elseif (isset($byId[$vid])) {
                AudioLibrary::setVoiceForAsset((int) $a['id'], ['id' => $vid, 'name' => $byId[$vid]['name']]);
                $n++;
            }
        }
        Audit::log('settings_updated', 'project', (int) $p['id'], ['voices' => $n]);
        Flash::set('success', 'Suara karakter disimpan.');
        Http::redirect("/projects/$uuid/voice");
    }

    /** Buat suara satu baris dengan ElevenLabs. */
    public function generate(string $uuid, string $scene, string $index): void
    {
        $p = $this->project($uuid);
        [$s, $i, $voice] = $this->line($p, (int) $scene, (int) $index);
        if (!$voice) {
            Flash::set('error', 'Pilih dulu suara untuk karakter ' . $s['dlg'][$i]['speaker'] . '.');
            Http::redirect("/projects/$uuid/voice#l{$s['id']}_$i");
        }
        session_write_close();
        $err = $this->tts($p, $s, $i, $voice);
        session_start();
        Flash::set($err ? 'error' : 'success', $err ?: 'Suara Adegan ' . (int) $s['scene_number'] . ' baris ' . ($i + 1) . ' dibuat.');
        Http::redirect("/projects/$uuid/voice#l{$s['id']}_$i");
    }

    /** Buat semua baris yang belum bersuara (setelah Owner menyetujui jumlah karakter). */
    public function generateAll(string $uuid): void
    {
        $p = $this->project($uuid);
        if (empty($_POST['agree'])) {
            Flash::set('error', 'Centang persetujuan pemakaian kuota ElevenLabs terlebih dahulu.');
            Http::redirect("/projects/$uuid/voice");
        }
        @set_time_limit(290);
        session_write_close();
        $ok = 0;
        $errors = [];
        $started = time();
        foreach (AudioLibrary::lines($p) as $l) {
            if ($l['fresh'] || !$l['voice']) {
                continue;
            }
            if (time() - $started > 240) {
                $errors[] = 'Waktu habis — ketuk lagi untuk melanjutkan sisa baris.';
                break;
            }
            $err = $this->tts($p, $l['scene'], $l['index'], $l['voice']);
            if ($err) {
                $errors[] = 'Adegan ' . (int) $l['scene']['scene_number'] . ' baris ' . ($l['index'] + 1) . ': ' . $err;
                if (str_contains($err, 'Kuota') || str_contains($err, 'ditolak')) {
                    break;
                }
            } else {
                $ok++;
            }
        }
        session_start();
        if ($ok) {
            Flash::set('success', "$ok baris suara dibuat.");
        }
        foreach (array_slice($errors, 0, 3) as $e) {
            Flash::set('error', $e);
        }
        if (!$ok && !$errors) {
            Flash::set('error', 'Tidak ada baris yang perlu dibuat (semua sudah bersuara atau karakter belum punya suara).');
        }
        Http::redirect("/projects/$uuid/voice");
    }

    /** Unggah rekaman suara sendiri untuk satu baris. */
    public function upload(string $uuid, string $scene, string $index): void
    {
        $p = $this->project($uuid);
        [$s, $i] = $this->line($p, (int) $scene, (int) $index);
        $res = Upload::store($_FILES['audio'] ?? [], Upload::AUDIO, (int) Env::get('UPLOAD_MAX_AUDIO_MB', '30'), AudioLibrary::voiceDir($uuid, (int) $s['id']));
        if (!$res['ok']) {
            Flash::set('error', $res['error']);
        } else {
            AudioLibrary::saveLine($p, $s, $i, 'upload', $res['path'], null, 0);
            Audit::log('voice_line', 'project', (int) $p['id'], ['scene' => (int) $s['scene_number'], 'line' => $i + 1, 'source' => 'upload']);
            Flash::set('success', 'Rekaman Adegan ' . (int) $s['scene_number'] . ' baris ' . ($i + 1) . ' disimpan.');
        }
        Http::redirect("/projects/$uuid/voice#l{$s['id']}_$i");
    }

    /** Lokasi paket audio siap pakai (suara + SFX dari ElevenLabs) untuk proyek ini, bila ada. */
    public static function importPackDir(string $uuid): ?string
    {
        $dir = APP_ROOT . '/resources/imports/' . basename($uuid);
        return is_file($dir . '/manifest.json') ? $dir : null;
    }

    /**
     * Pasang paket audio siap pakai: suara dialog per adegan + SFX per adegan,
     * dan matikan suara asli video (suara Mikwo dari ElevenLabs yang dipakai).
     * Tanpa biaya: file sudah dibuat sebelumnya.
     */
    public function importPack(string $uuid): void
    {
        $p = $this->project($uuid);
        $dir = self::importPackDir($uuid);
        $man = $dir ? json_decode((string) file_get_contents($dir . '/manifest.json'), true) : null;
        if (!is_array($man) || empty($man['scenes'])) {
            Flash::set('error', 'Paket audio untuk film ini tidak ditemukan.');
            Http::redirect("/projects/$uuid/voice");
        }
        $ok = [];
        $err = [];
        foreach ($man['scenes'] as $num => $item) {
            $row = Database::one('SELECT * FROM scenes WHERE project_id = ? AND scene_number = ?', [$p['id'], (int) $num]);
            if (!$row) {
                $err[] = "Adegan $num tidak ada";
                continue;
            }
            $s = Scene::hydrate($row);
            if (!empty($item['voice']) && is_file($dir . '/' . basename($item['voice']))) {
                if (!isset($s['dlg'][0])) {
                    $err[] = "Adegan $num belum punya dialog";
                } else {
                    $vdir = AudioLibrary::voiceDir($uuid, (int) $s['id']);
                    if (!is_dir($vdir)) {
                        mkdir($vdir, 0775, true);
                    }
                    $dst = $vdir . '/' . date('Ymd_His') . '_paket_l1_' . bin2hex(random_bytes(3)) . '.mp3';
                    copy($dir . '/' . basename($item['voice']), $dst);
                    AudioLibrary::saveLine($p, $s, 0, 'upload', $dst, null, 0);
                }
            }
            if (!empty($item['sfx']) && is_file($dir . '/' . basename($item['sfx']))) {
                $sdir = Storage::projectDir($uuid) . '/audio/sfx';
                if (!is_dir($sdir)) {
                    mkdir($sdir, 0775, true);
                }
                $dst = $sdir . '/' . date('Ymd_His') . '_paket_s' . (int) $num . '_' . bin2hex(random_bytes(3)) . '.mp3';
                copy($dir . '/' . basename($item['sfx']), $dst);
                AudioLibrary::addTrack($p, (int) $s['id'], 'sfx', $dst, (string) ($item['sfx_label'] ?? 'Paket SFX'), (int) ($item['sfx_volume'] ?? 60));
            }
            if (isset($item['video_volume'])) {
                Database::update('scenes', ['video_volume' => max(0, min(100, (int) $item['video_volume']))], 'id = ?', [$s['id']]);
            }
            $ok[] = (int) $num;
        }
        Audit::log('voice_import_pack', 'project', (int) $p['id'], ['scenes' => $ok]);
        Flash::set($err ? 'error' : 'success', 'Paket suara & SFX dipasang ke adegan ' . implode(', ', $ok) . '.' . ($err ? ' Catatan: ' . implode('; ', $err) . '.' : ''));
        Http::redirect("/projects/$uuid/voice");
    }

    public function media(string $id): void
    {
        $r = Database::one('SELECT v.path, p.uuid FROM voice_lines v JOIN projects p ON p.id = v.project_id WHERE v.id = ?', [(int) $id]);
        $path = $r ? Storage::resolve($r['uuid'], $r['path']) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        Storage::stream($path, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'audio/mpeg');
    }

    // ------------------------------------------------------------------

    private function tts(array $p, array $s, int $i, array $voice): ?string
    {
        $text = $s['dlg'][$i]['line'];
        try {
            $mp3 = ElevenLabs::tts($voice['id'], $text);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $dir = AudioLibrary::voiceDir($p['uuid'], (int) $s['id']);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Ymd_His') . '_l' . ($i + 1) . '_' . bin2hex(random_bytes(3)) . '.mp3';
        file_put_contents($file, $mp3);
        if (!in_array((new \finfo(FILEINFO_MIME_TYPE))->file($file), ['audio/mpeg', 'audio/mp3', 'application/octet-stream'], true)) {
            @unlink($file);
            return 'ElevenLabs tidak mengembalikan audio yang valid.';
        }
        AudioLibrary::saveLine($p, $s, $i, 'elevenlabs', $file, $voice['id'], mb_strlen($text));
        Audit::log('voice_line', 'project', (int) $p['id'], ['scene' => (int) $s['scene_number'], 'line' => $i + 1, 'source' => 'elevenlabs', 'chars' => mb_strlen($text)]);
        return null;
    }

    private function line(array $p, int $sceneId, int $i): array
    {
        $row = Database::one('SELECT * FROM scenes WHERE id = ? AND project_id = ?', [$sceneId, $p['id']]);
        $s = $row ? Scene::hydrate($row) : null;
        if (!$s || !isset($s['dlg'][$i])) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Baris dialog tidak ditemukan']);
            exit;
        }
        $asset = \App\Models\Asset::aliasMap(array_values(AudioLibrary::speakerMap($p)))[mb_strtoupper(trim($s['dlg'][$i]['speaker']))] ?? null;
        return [$s, $i, $asset ? AudioLibrary::voiceForAsset((int) $asset['id']) : null];
    }

    private function safeVoices(): array
    {
        try {
            return ElevenLabs::voices();
        } catch (\RuntimeException) {
            return [];
        }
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
