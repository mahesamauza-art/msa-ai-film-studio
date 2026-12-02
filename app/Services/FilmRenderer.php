<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\Core\Logger;
use App\Core\Storage;
use App\Core\SystemCheck;
use App\Models\Scene;

/**
 * PHASE 7 (awal): gabung semua adegan jadi satu MP4 dengan FFmpeg.
 * Tiap adegan dinormalkan (ukuran, fps, audio) → disambung tanpa encode ulang.
 * Video adegan dipakai bila ada; jika tidak, gambar adegan diam selama durasi adegan.
 */
final class FilmRenderer
{
    public const SIZES = ['9:16' => [720, 1280], '16:9' => [1280, 720], '1:1' => [1080, 1080], '4:5' => [864, 1080]];

    /** Rencana per adegan: sumber yang akan dipakai. */
    public static function plan(array $project): array
    {
        $out = [];
        foreach (Scene::forProject((int) $project['id']) as $s) {
            $video = $s['video_path'] ? Storage::resolve($project['uuid'], $s['video_path']) : null;
            $img = AiProduction::sceneImagePath($project, $s);
            $out[] = [
                'scene' => $s,
                'type' => $video ? 'video' : ($img ? 'image' : 'none'),
                'path' => $video ?: ($img[0] ?? null),
                'seconds' => max(1, (int) $s['duration_sec']),
            ];
        }
        return $out;
    }

    /** Mulai render di latar belakang (tidak menahan halaman). */
    public static function spawn(int $renderId): void
    {
        $php = is_file('/usr/bin/php') ? '/usr/bin/php' : 'php';
        $nice = (int) Env::get('FFMPEG_NICE', '15');
        $cmd = 'nohup nice -n ' . $nice . ' ' . escapeshellarg($php) . ' ' . escapeshellarg(dirname(__DIR__, 2) . '/bin/render.php') . ' ' . (int) $renderId . ' > /dev/null 2>&1 &';
        if (function_exists('exec')) {
            @exec($cmd);
        }
        // Bila exec diblokir, cron (bin/poll-jobs.php) mengambil render yang masih antre.
    }

    public static function run(int $renderId): void
    {
        if (!(int) Database::value("SELECT GET_LOCK('msa_render', 0)")) {
            return; // render lain sedang berjalan; cron akan mencoba lagi
        }
        $r = Database::one('SELECT * FROM renders WHERE id = ?', [$renderId]);
        if (!$r || $r['status'] !== 'queued') {
            Database::value("SELECT RELEASE_LOCK('msa_render')");
            return;
        }
        $project = Database::one('SELECT * FROM projects WHERE id = ?', [$r['project_id']]);
        Database::update('renders', ['status' => 'running', 'progress' => 'menyiapkan'], 'id = ?', [$renderId]);
        $tmp = Storage::projectDir($project['uuid']) . '/render/tmp_' . $renderId;
        try {
            self::render($r, $project, $tmp);
        } catch (\Throwable $e) {
            Logger::error('Render #' . $renderId . ': ' . $e->getMessage());
            Database::update('renders', ['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)], 'id = ?', [$renderId]);
        } finally {
            self::rmdir($tmp);
            Database::value("SELECT RELEASE_LOCK('msa_render')");
        }
    }

    private static function render(array $r, array $project, string $tmp): void
    {
        $opt = json_decode((string) $r['options'], true) ?: [];
        $subs = !empty($opt['subtitles']);
        $skipEmpty = !empty($opt['skip_empty']);
        [$w, $h] = self::SIZES[$project['aspect_ratio']] ?? self::SIZES['9:16'];
        $ff = SystemCheck::ffmpegBinary('FFMPEG_PATH', 'ffmpeg');
        if (!is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        chdir($tmp); // nama file relatif → filter subtitles aman tanpa escape path

        $plan = array_values(array_filter(self::plan($project), fn($p) => !($skipEmpty && $p['type'] === 'none')));
        if (!$plan) {
            throw new \RuntimeException('Tidak ada adegan untuk dirender.');
        }
        $font = self::fontDir();
        $list = '';
        $srt = [];
        $t = 0.0;
        $vf = "scale=$w:$h:force_original_aspect_ratio=decrease,pad=$w:$h:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1,fps=30,format=yuv420p";
        foreach ($plan as $i => $p) {
            $n = $i + 1;
            Database::update('renders', ['progress' => 'adegan ' . $n . '/' . count($plan)], 'id = ?', [$r['id']]);
            $dur = $p['type'] === 'video' ? (self::duration($p['path']) ?: $p['seconds']) : $p['seconds'];
            $segSrt = self::sceneSrt($p['scene'], $dur);
            $filter = $vf;
            if ($subs && $segSrt !== '') {
                file_put_contents("s$n.srt", $segSrt);
                $style = 'FontName=DejaVu Sans,FontSize=' . ($w < $h ? 9 : 14) . ',PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BorderStyle=1,Outline=1.5,Shadow=0,MarginV=' . ($w < $h ? 38 : 18) . ',WrapStyle=0';
                $filter .= ",subtitles=s$n.srt" . ($font ? ':fontsdir=' . $font : '') . ":force_style='" . $style . "'";
            }
            $args = [$ff, '-y', '-hide_banner', '-loglevel', 'error'];
            if ($p['type'] === 'video') {
                $hasAudio = self::hasAudio($p['path']);
                array_push($args, '-i', $p['path'], '-f', 'lavfi', '-t', (string) $dur, '-i', 'anullsrc=r=44100:cl=stereo',
                    '-map', '0:v:0', '-map', $hasAudio ? '0:a:0' : '1:a:0', '-t', (string) $dur);
            } elseif ($p['type'] === 'image') {
                array_push($args, '-loop', '1', '-t', (string) $dur, '-i', $p['path'], '-f', 'lavfi', '-t', (string) $dur, '-i', 'anullsrc=r=44100:cl=stereo',
                    '-map', '0:v:0', '-map', '1:a:0', '-t', (string) $dur);
            } else {
                array_push($args, '-f', 'lavfi', '-t', (string) $dur, '-i', "color=c=black:s={$w}x{$h}:r=30", '-f', 'lavfi', '-t', (string) $dur, '-i', 'anullsrc=r=44100:cl=stereo',
                    '-map', '0:v:0', '-map', '1:a:0', '-t', (string) $dur);
            }
            array_push($args, '-vf', $filter, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-r', '30',
                '-c:a', 'aac', '-b:a', '128k', '-ar', '44100', '-ac', '2', "seg$n.mp4");
            self::exec($args, 'Adegan ' . (int) $p['scene']['scene_number']);
            $real = self::duration("seg$n.mp4") ?: $dur;
            foreach (self::cues($p['scene'], $real) as [$a, $b, $text]) {
                $srt[] = [$t + $a, $t + $b, $text];
            }
            $t += $real;
            $list .= "file 'seg$n.mp4'\n";
        }
        file_put_contents('list.txt', $list);
        Database::update('renders', ['progress' => 'menggabungkan'], 'id = ?', [$r['id']]);
        $outDir = Storage::projectDir($project['uuid']) . '/render';
        $name = 'film_' . (int) $r['id'] . '_' . date('Ymd_His') . '.mp4';
        self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', 'list.txt', '-c', 'copy', '-movflags', '+faststart', "$outDir/$name"], 'Penggabungan');
        $srtName = preg_replace('/\.mp4$/', '.srt', $name);
        file_put_contents("$outDir/$srtName", self::srtText($srt));
        Database::update('renders', [
            'status' => 'done', 'progress' => 'selesai', 'error' => null,
            'output_path' => 'render/' . $name, 'srt_path' => 'render/' . $srtName,
            'duration_sec' => round(self::duration("$outDir/$name") ?: $t, 2), 'size_bytes' => filesize("$outDir/$name"),
        ], 'id = ?', [$r['id']]);
        if ((int) $project['current_step'] < 11) {
            Database::update('projects', ['current_step' => 11], 'id = ?', [$project['id']]);
        }
    }

    /** Dialog adegan dibagi rata sepanjang durasi (belum ada timing suara). Teks persis naskah. */
    private static function cues(array $scene, float $dur): array
    {
        $lines = array_values(array_filter(array_map(fn($d) => trim((string) ($d['line'] ?? '')), $scene['dlg'] ?? []), 'strlen'));
        if (!$lines) {
            return [];
        }
        $slot = $dur / count($lines);
        $out = [];
        foreach ($lines as $i => $l) {
            $out[] = [$i * $slot + 0.1, ($i + 1) * $slot - 0.1, $l];
        }
        return $out;
    }

    private static function sceneSrt(array $scene, float $dur): string
    {
        return self::srtText(self::cues($scene, $dur));
    }

    private static function srtText(array $cues): string
    {
        $out = '';
        foreach ($cues as $i => [$a, $b, $text]) {
            $out .= ($i + 1) . "\n" . self::ts($a) . ' --> ' . self::ts($b) . "\n" . $text . "\n\n";
        }
        return $out;
    }

    private static function ts(float $s): string
    {
        $ms = (int) round($s * 1000);
        return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }

    private static function duration(string $path): ?float
    {
        $probe = SystemCheck::ffmpegBinary('FFPROBE_PATH', 'ffprobe');
        $out = [];
        @exec(escapeshellarg($probe) . ' -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($path) . ' 2>/dev/null', $out);
        $d = (float) ($out[0] ?? 0);
        return $d > 0 ? $d : null;
    }

    private static function hasAudio(string $path): bool
    {
        $probe = SystemCheck::ffmpegBinary('FFPROBE_PATH', 'ffprobe');
        $out = [];
        @exec(escapeshellarg($probe) . ' -v error -select_streams a -show_entries stream=index -of csv=p=0 ' . escapeshellarg($path) . ' 2>/dev/null', $out);
        return trim(implode('', $out)) !== '';
    }

    private static function fontDir(): ?string
    {
        foreach (['/usr/share/fonts/truetype/dejavu', '/usr/share/fonts/TTF', '/usr/share/fonts'] as $d) {
            if (is_dir($d)) {
                return $d;
            }
        }
        return null;
    }

    private static function exec(array $args, string $what): void
    {
        $cmd = implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1';
        $out = [];
        $code = 0;
        exec($cmd, $out, $code);
        if ($code !== 0) {
            throw new \RuntimeException($what . ' gagal dirender: ' . mb_substr(implode(' | ', array_slice($out, -6)), 0, 800));
        }
    }

    private static function rmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
