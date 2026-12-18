<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Storage;
use App\Core\SystemCheck;
use App\Models\Asset;
use App\Models\Scene;
use App\Models\Setting;

/** Suara dialog per baris, musik latar, dan SFX per adegan (PHASE 5). */
final class AudioLibrary
{
    // ---------- Suara karakter ----------

    /** @return array{id:string,name:string}|null */
    public static function voiceForAsset(int $assetId): ?array
    {
        $v = json_decode(Setting::get('voice_asset_' . $assetId, ''), true);
        return is_array($v) && !empty($v['id']) ? $v : null;
    }

    public static function setVoiceForAsset(int $assetId, ?array $voice): void
    {
        Setting::set('voice_asset_' . $assetId, $voice ? json_encode($voice, JSON_UNESCAPED_UNICODE) : '');
    }

    /** Karakter proyek, dicocokkan dengan nama pembicara di dialog (huruf besar/kecil diabaikan). */
    public static function speakerMap(array $project): array
    {
        $map = [];
        foreach (Asset::forProject((int) $project['id'])['character'] ?? [] as $a) {
            $map[mb_strtoupper(trim($a['name']))] = $a;
        }
        return $map;
    }

    public static function hash(string $speaker, string $text): string
    {
        return sha1(mb_strtoupper(trim($speaker)) . "\n" . $text);
    }

    /** Semua baris dialog proyek + rekaman aktifnya. */
    public static function lines(array $project): array
    {
        $out = [];
        $rows = Database::all('SELECT * FROM voice_lines WHERE project_id = ? AND archived_at IS NULL ORDER BY id', [$project['id']]);
        $active = [];
        foreach ($rows as $r) {
            $active[$r['scene_id'] . ':' . $r['line_index']] = $r;
        }
        $speakers = Asset::aliasMap(array_values(self::speakerMap($project)));
        foreach (Scene::forProject((int) $project['id']) as $s) {
            foreach ($s['dlg'] as $i => $d) {
                $rec = $active[$s['id'] . ':' . $i] ?? null;
                $fresh = $rec && $rec['text_hash'] === self::hash($d['speaker'], $d['line']);
                $asset = $speakers[mb_strtoupper(trim($d['speaker']))] ?? null;
                $out[] = [
                    'scene' => $s, 'index' => $i, 'speaker' => $d['speaker'], 'emotion' => $d['emotion'] ?? '', 'text' => $d['line'],
                    'asset' => $asset, 'voice' => $asset ? self::voiceForAsset((int) $asset['id']) : null,
                    'rec' => $rec, 'fresh' => $fresh,
                ];
            }
        }
        return $out;
    }

    /** Rekaman aktif & masih cocok dengan teks untuk satu adegan, urut baris. */
    public static function sceneVoices(array $project, array $scene): array
    {
        $out = [];
        $rows = Database::all('SELECT * FROM voice_lines WHERE scene_id = ? AND archived_at IS NULL ORDER BY id', [$scene['id']]);
        $active = [];
        foreach ($rows as $r) {
            $active[(int) $r['line_index']] = $r;
        }
        foreach ($scene['dlg'] ?? [] as $i => $d) {
            $r = $active[$i] ?? null;
            if ($r && $r['text_hash'] === self::hash($d['speaker'], $d['line'])) {
                $path = Storage::resolve($project['uuid'], $r['path']);
                if ($path) {
                    $out[$i] = ['path' => $path, 'duration' => (float) $r['duration_sec'], 'text' => $d['line']];
                }
            }
        }
        return $out;
    }

    /** Simpan rekaman baru untuk satu baris (yang lama diarsipkan, tidak dihapus). */
    public static function saveLine(array $project, array $scene, int $index, string $source, string $absPath, ?string $voiceId, int $chars): int
    {
        $d = $scene['dlg'][$index];
        $rel = substr($absPath, strlen(Storage::projectDir($project['uuid'])) + 1);
        Database::query('UPDATE voice_lines SET archived_at = NOW() WHERE scene_id = ? AND line_index = ? AND archived_at IS NULL', [$scene['id'], $index]);
        $id = Database::insert('voice_lines', [
            'project_id' => $project['id'], 'scene_id' => $scene['id'], 'line_index' => $index, 'speaker' => mb_substr($d['speaker'], 0, 60),
            'text_hash' => self::hash($d['speaker'], $d['line']), 'source' => $source, 'voice_id' => $voiceId, 'path' => $rel,
            'duration_sec' => self::duration($absPath), 'chars' => $chars, 'created_by' => Auth::id(),
        ]);
        if ((int) $project['current_step'] < 9) {
            Database::update('projects', ['current_step' => 9], 'id = ?', [$project['id']]);
        }
        return $id;
    }

    public static function voiceDir(string $uuid, int $sceneId): string
    {
        return Storage::projectDir($uuid) . '/audio/voice/scene_' . $sceneId;
    }

    // ---------- Musik & SFX ----------

    public static function music(int $projectId): ?array
    {
        return Database::one("SELECT * FROM audio_tracks WHERE project_id = ? AND kind = 'music' AND archived_at IS NULL ORDER BY id DESC LIMIT 1", [$projectId]);
    }

    public static function sfx(int $sceneId): ?array
    {
        return Database::one("SELECT * FROM audio_tracks WHERE scene_id = ? AND kind = 'sfx' AND archived_at IS NULL ORDER BY id DESC LIMIT 1", [$sceneId]);
    }

    /** Deskripsi SFX adegan (bisa diubah Owner); bawaan dari kolom SUARA naskah. */
    public static function sfxPrompt(array $scene): string
    {
        $saved = Setting::get('sfx_prompt_' . (int) $scene['id']);
        if ($saved !== '') {
            return $saved;
        }
        $src = trim((string) ($scene['sound'] ?: ''));
        if ($src === '') {
            $src = 'suasana ' . mb_strtolower((string) ($scene['heading'] ?: 'malam yang tenang'));
        }
        return 'Ambient sound effect only, no music, no human voice, no speech. ' . $src;
    }

    public static function setSfxPrompt(int $sceneId, string $text): void
    {
        Setting::set('sfx_prompt_' . $sceneId, mb_substr(trim($text), 0, 600));
    }

    public static function addTrack(array $project, ?int $sceneId, string $kind, string $absPath, string $label, int $volume): int
    {
        $rel = substr($absPath, strlen(Storage::projectDir($project['uuid'])) + 1);
        $q = $kind === 'music'
            ? ["UPDATE audio_tracks SET archived_at = NOW() WHERE project_id = ? AND kind = 'music' AND archived_at IS NULL", [$project['id']]]
            : ["UPDATE audio_tracks SET archived_at = NOW() WHERE scene_id = ? AND kind = 'sfx' AND archived_at IS NULL", [$sceneId]];
        Database::query(...$q);
        return Database::insert('audio_tracks', [
            'project_id' => $project['id'], 'scene_id' => $sceneId, 'kind' => $kind, 'label' => mb_substr($label, 0, 150),
            'path' => $rel, 'volume' => max(0, min(100, $volume)), 'created_by' => Auth::id(),
        ]);
    }

    public static function duration(string $path): ?float
    {
        $probe = SystemCheck::ffmpegBinary('FFPROBE_PATH', 'ffprobe');
        $out = [];
        @exec(escapeshellarg($probe) . ' -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($path) . ' 2>/dev/null', $out);
        $d = (float) ($out[0] ?? 0);
        return $d > 0 ? round($d, 2) : null;
    }
}
