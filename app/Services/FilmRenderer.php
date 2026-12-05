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
    /** Preset Export Studio. */
    public const PRESETS = [
        'tiktok' => ['TikTok / Reels / Shorts (9:16, 1080×1920)', 1080, 1920, 20, 'mp4'],
        'wa' => ['WhatsApp / Status (9:16 kecil, 720×1280)', 720, 1280, 28, 'mp4'],
        'youtube' => ['YouTube / Facebook (16:9, 1920×1080, latar blur)', 1920, 1080, 21, 'mp4'],
        'square' => ['Instagram Feed (1:1, 1080×1080, latar blur)', 1080, 1080, 21, 'mp4'],
        'audio' => ['Audio saja (MP3)', 0, 0, 0, 'mp3'],
    ];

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
            $o = json_decode((string) $r['options'], true) ?: [];
            ($o['type'] ?? '') === 'export' ? self::export($r, $project, $o) : self::render($r, $project, $tmp);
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
        foreach ($plan as $i => $p) {
            $n = $i + 1;
            $scene = $p['scene'];
            Database::update('renders', ['progress' => 'adegan ' . $n . '/' . count($plan)], 'id = ?', [$r['id']]);
            $srcDur = $p['type'] === 'video' ? (self::duration($p['path']) ?: $p['seconds']) : $p['seconds'];
            // Suara dialog: diletakkan berurutan mulai 0,4 dtk, jeda 0,3 dtk
            $voices = AudioLibrary::sceneVoices($project, $scene);
            $placed = [];
            $cursor = 0.4;
            foreach ($scene['dlg'] as $li => $d) {
                if (isset($voices[$li]) && $voices[$li]['duration'] > 0) {
                    $placed[$li] = [$cursor, $voices[$li]];
                    $cursor += $voices[$li]['duration'] + 0.3;
                }
            }
            $dur = max($srcDur, $placed ? $cursor + 0.3 : 0);
            $cues = self::cues($scene, $dur, $placed);
            if ($subs && $cues) {
                file_put_contents("s$n.srt", self::srtText($cues));
            }
            $sfx = AudioLibrary::sfx((int) $scene['id']);
            $sfxPath = $sfx ? Storage::resolve($project['uuid'], $sfx['path']) : null;

            $args = [$ff, '-y', '-hide_banner', '-loglevel', 'error'];
            if ($p['type'] === 'video') {
                array_push($args, '-i', $p['path']);
            } elseif ($p['type'] === 'image') {
                array_push($args, '-loop', '1', '-t', (string) $dur, '-i', $p['path']);
            } else {
                array_push($args, '-f', 'lavfi', '-t', (string) $dur, '-i', "color=c=black:s={$w}x{$h}:r=30");
            }
            array_push($args, '-f', 'lavfi', '-t', (string) $dur, '-i', 'anullsrc=r=44100:cl=stereo');
            $idx = 2;
            $vf = "[0:v]scale=$w:$h:force_original_aspect_ratio=decrease,pad=$w:$h:(ow-iw)/2:(oh-ih)/2:color=black,setsar=1,fps=30";
            if ($p['type'] === 'video' && $dur > $srcDur + 0.05) {
                $vf .= ',tpad=stop_mode=clone:stop_duration=' . round($dur - $srcDur + 0.1, 2); // bekukan frame terakhir bila suara lebih panjang
            }
            if ($subs && $cues) {
                $style = 'FontName=DejaVu Sans,FontSize=' . ($w < $h ? 9 : 14) . ',PrimaryColour=&H00FFFFFF,OutlineColour=&H00000000,BorderStyle=1,Outline=1.5,Shadow=0,MarginV=' . ($w < $h ? 38 : 18) . ',WrapStyle=0';
                $vf .= ",subtitles=s$n.srt" . ($font ? ':fontsdir=' . $font : '') . ":force_style='" . $style . "'";
            }
            $vf .= self::commentFilter($scene, $n, $w, $h, $dur);
            $vf .= ',format=yuv420p[v]';
            $mix = ['[1:a]anull[base]'];
            $labels = ['[base]'];
            if ($p['type'] === 'video' && self::hasAudio($p['path'])) {
                $vol = max(0, min(100, (int) ($scene['video_volume'] ?? 100))) / 100;
                $mix[] = "[0:a]aresample=44100,aformat=channel_layouts=stereo,volume={$vol}[orig]";
                $labels[] = '[orig]';
            }
            foreach ($placed as $li => [$at, $v]) {
                array_push($args, '-i', $v['path']);
                $ms = (int) round($at * 1000);
                $mix[] = "[$idx:a]aresample=44100,aformat=channel_layouts=stereo,adelay=$ms|$ms,volume=1.6[vo$li]";
                $labels[] = "[vo$li]";
                $idx++;
            }
            if ($sfxPath) {
                array_push($args, '-i', $sfxPath);
                $mix[] = "[$idx:a]aresample=44100,aformat=channel_layouts=stereo,volume=" . ((int) $sfx['volume'] / 100) . '[sfx]';
                $labels[] = '[sfx]';
                $idx++;
            }
            $mix[] = implode('', $labels) . 'amix=inputs=' . count($labels) . ':duration=first:normalize=0[a]';
            array_push($args, '-filter_complex', $vf . ';' . implode(';', $mix), '-map', '[v]', '-map', '[a]', '-t', (string) $dur,
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-r', '30',
                '-c:a', 'aac', '-b:a', '128k', '-ar', '44100', '-ac', '2', "seg$n.mp4");
            self::exec($args, 'Adegan ' . (int) $scene['scene_number']);
            $real = self::duration("seg$n.mp4") ?: $dur;
            foreach ($cues as [$a, $b, $text]) {
                $srt[] = [$t + $a, $t + $b, $text];
            }
            $t += $real;
            $list .= "file 'seg$n.mp4'\n";
        }
        file_put_contents('list.txt', $list);
        Database::update('renders', ['progress' => 'menggabungkan'], 'id = ?', [$r['id']]);
        $outDir = Storage::projectDir($project['uuid']) . '/render';
        $name = 'film_' . (int) $r['id'] . '_' . date('Ymd_His') . '.mp4';
        $music = AudioLibrary::music((int) $project['id']);
        $musicPath = ($music && !empty($opt['music'])) ? Storage::resolve($project['uuid'], $music['path']) : null;
        if (!is_dir($outDir)) {
            mkdir($outDir, 0775, true);
        }
        if ($musicPath) {
            self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', 'list.txt', '-c', 'copy', 'joined.mp4'], 'Penggabungan');
            Database::update('renders', ['progress' => 'menambah musik'], 'id = ?', [$r['id']]);
            $total = self::duration('joined.mp4') ?: $t;
            $mv = (int) $music['volume'] / 100;
            $fade = max(0, round($total - 2, 2));
            self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-i', 'joined.mp4', '-stream_loop', '-1', '-i', $musicPath,
                '-filter_complex', "[1:a]aresample=44100,aformat=channel_layouts=stereo,volume=$mv,afade=t=in:d=1,afade=t=out:st=$fade:d=2[m];[0:a][m]amix=inputs=2:duration=first:normalize=0[a]",
                '-map', '0:v', '-map', '[a]', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', (string) $total, '-movflags', '+faststart', "$outDir/$name"], 'Musik latar');
        } else {
            self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', 'list.txt', '-c', 'copy', '-movflags', '+faststart', "$outDir/$name"], 'Penggabungan');
        }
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

    /** Export Studio: ubah hasil render ke rasio/ukuran lain (latar blur, tanpa memotong gambar) atau MP3. */
    private static function export(array $r, array $project, array $o): void
    {
        $src = Database::one("SELECT * FROM renders WHERE id = ? AND project_id = ? AND status = 'done'", [(int) ($o['source'] ?? 0), $project['id']]);
        $in = $src ? Storage::resolve($project['uuid'], $src['output_path']) : null;
        $preset = self::PRESETS[$o['preset'] ?? ''] ?? null;
        if (!$in || !$preset) {
            throw new \RuntimeException('Sumber render atau preset tidak ditemukan.');
        }
        [, $w, $h, $crf, $ext] = $preset;
        $ff = SystemCheck::ffmpegBinary('FFMPEG_PATH', 'ffmpeg');
        $outDir = Storage::projectDir($project['uuid']) . '/export';
        if (!is_dir($outDir)) {
            mkdir($outDir, 0775, true);
        }
        $name = 'export_' . (int) $r['id'] . '_' . $o['preset'] . '_' . date('Ymd_His') . '.' . $ext;
        Database::update('renders', ['progress' => 'mengekspor'], 'id = ?', [$r['id']]);
        if ($ext === 'mp3') {
            self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-i', $in, '-vn', '-c:a', 'libmp3lame', '-b:a', '192k', "$outDir/$name"], 'Ekspor audio');
        } else {
            $fc = "[0:v]split[a][b];[a]scale=$w:$h:force_original_aspect_ratio=increase,crop=$w:$h,boxblur=20:2[bg];"
                . "[b]scale=$w:$h:force_original_aspect_ratio=decrease[fg];[bg][fg]overlay=(W-w)/2:(H-h)/2,setsar=1,format=yuv420p[v]";
            self::exec([$ff, '-y', '-hide_banner', '-loglevel', 'error', '-i', $in, '-filter_complex', $fc, '-map', '[v]', '-map', '0:a?',
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) $crf, '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', "$outDir/$name"], 'Ekspor video');
        }
        Database::update('renders', [
            'status' => 'done', 'progress' => 'selesai', 'error' => null, 'output_path' => 'export/' . $name,
            'srt_path' => $src['srt_path'], 'duration_sec' => round(self::duration("$outDir/$name") ?: 0, 2), 'size_bytes' => filesize("$outDir/$name"),
        ], 'id = ?', [$r['id']]);
        if ((int) $project['current_step'] < 12) {
            Database::update('projects', ['current_step' => 12, 'status' => 'completed'], 'id = ?', [$project['id']]);
        }
    }

    /** Waktu subtitle: ikut suara bila ada; selain itu dialog dibagi rata. Teks persis naskah. */
    private static function cues(array $scene, float $dur, array $placed = []): array
    {
        $lines = [];
        foreach ($scene['dlg'] ?? [] as $i => $d) {
            $l = trim((string) ($d['line'] ?? ''));
            if ($l !== '') {
                $lines[$i] = $l;
            }
        }
        if (!$lines) {
            return [];
        }
        if ($placed) {
            $out = [];
            foreach ($lines as $i => $l) {
                if (isset($placed[$i])) {
                    [$at, $v] = $placed[$i];
                    $out[] = [$at, $at + $v['duration'], $l];
                }
            }
            return $out;
        }
        $slot = $dur / count($lines);
        $out = [];
        foreach (array_values($lines) as $k => $l) {
            $out[] = [$k * $slot + 0.1, ($k + 1) * $slot - 0.1, $l];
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

    /**
     * Gelembung "Membalas komentar …" (gaya TikTok): kotak putih + nama akun abu-abu + isi komentar hitam.
     * Teks dibaca dari file (expansion=none) sehingga tanda baca apa pun aman. Emoji dibuang (font tidak punya).
     */
    private static function commentFilter(array $scene, int $n, int $w, int $h, float $dur): string
    {
        $text = trim((string) ($scene['comment_text'] ?? ''));
        if ($text === '') {
            return '';
        }
        $reg = self::fontFile(false);
        $bold = self::fontFile(true) ?? $reg;
        if ($reg === null) {
            return ''; // tanpa font, lewati (render tetap jalan)
        }
        $strip = fn(string $x) => trim((string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $x));
        $user = $strip((string) ($scene['comment_user'] ?? 'netizen')) ?: 'netizen';
        $body = $strip($text);
        $k = $w / 720;
        $fsHead = (int) round(22 * $k);
        $fsBody = (int) round(30 * $k);
        $pad = (int) round(22 * $k);
        $x = (int) round(36 * $k);
        $y = (int) round($h * 0.16);
        $maxChars = max(12, (int) floor(($w - 2 * $x - 2 * $pad) / ($fsBody * 0.68)));
        $lines = explode("\n", wordwrap($body, $maxChars, "\n", true));
        $head = 'Membalas komentar ' . $user;
        $longest = max(mb_strlen($head) * $fsHead * 0.6, max(array_map(fn($l) => mb_strlen($l), $lines)) * $fsBody * 0.68);
        $boxW = (int) min($w - 2 * $x, $longest + 2 * $pad);
        $lineH = (int) round($fsBody * 1.3);
        $boxH = $pad + $fsHead + (int) round(10 * $k) + count($lines) * $lineH + $pad - (int) round(6 * $k);
        file_put_contents("ch$n.txt", $head);
        file_put_contents("cb$n.txt", implode("\n", $lines));
        $until = (float) ($scene['comment_until'] ?? 0);
        $end = $until > 0 ? min($until, $dur) : $dur;
        $en = "enable='between(t,0.2," . round($end, 2) . ")'";
        $esc = fn(string $f) => str_replace([':', "'"], ['\\:', "\\'"], $f);
        return ",drawbox=x=$x:y=$y:w=$boxW:h=$boxH:color=white@0.96:t=fill:$en"
            . ",drawbox=x=$x:y=$y:w=" . (int) round(6 * $k) . ":h=$boxH:color=0xFE2C55@1:t=fill:$en"
            . ",drawtext=fontfile=" . $esc($reg) . ":textfile=ch$n.txt:expansion=none:fontsize=$fsHead:fontcolor=0x6B7280:x=" . ($x + $pad) . ':y=' . ($y + $pad) . ":$en"
            . ",drawtext=fontfile=" . $esc($bold) . ":textfile=cb$n.txt:expansion=none:fontsize=$fsBody:fontcolor=0x111827:line_spacing=" . (int) round($lineH - $fsBody) . ':x=' . ($x + $pad) . ':y=' . ($y + $pad + $fsHead + (int) round(10 * $k)) . ":$en";
    }

    private static function fontFile(bool $bold): ?string
    {
        $names = $bold ? ['DejaVuSans-Bold.ttf', 'LiberationSans-Bold.ttf'] : ['DejaVuSans.ttf', 'LiberationSans-Regular.ttf'];
        foreach (['/usr/share/fonts/truetype/dejavu', '/usr/share/fonts/truetype/liberation', '/usr/share/fonts/TTF', '/usr/share/fonts/dejavu'] as $d) {
            foreach ($names as $f) {
                if (is_file("$d/$f")) {
                    return "$d/$f";
                }
            }
        }
        return null;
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
