<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\Core\Flash;
use App\Core\Http;
use App\Core\SystemCheck;
use App\Core\View;
use App\Models\Setting;
use App\Services\Gemini;
use App\Services\GeminiException;
use App\Services\AIport;
use App\Services\AIportException;

final class ApiConnectionsController
{
    public function index(): void
    {
        $ff = SystemCheck::ffmpegVersion();
        $usage = Database::one(
            "SELECT COUNT(*) n, SUM(status='success') ok, SUM(status='error') err,
                    COALESCE(SUM(input_tokens),0) tin, COALESCE(SUM(output_tokens),0) tout
             FROM ai_requests WHERE provider = 'gemini' AND created_at >= (NOW() - INTERVAL 30 DAY) AND purpose <> 'list_models'"
        );
        View::render('api/index', [
            'title' => 'API Connections',
            'gemini' => [
                'configured' => Gemini::configured(),
                'model' => Gemini::textModel(),
                'fallback' => Gemini::fallbackModel(),
                'image' => Gemini::imageModel(),
                'models' => Gemini::cachedModels(),
                'usage' => $usage,
                'recent' => Database::all("SELECT * FROM ai_requests WHERE provider = 'gemini' ORDER BY id DESC LIMIT 8"),
            ],
            'aiport' => [
                'configured' => AIport::configured(),
                'imageModel' => AIport::imageModel(), 'imageRes' => AIport::imageResolution(),
                'videoModel' => AIport::videoModel(), 'videoRes' => AIport::videoResolution(),
                'pollLast' => Setting::get('aiport_poll_last'),
                'spent30' => (int) Database::value("SELECT COALESCE(SUM(credits_used),0) FROM ai_jobs WHERE provider='aiport' AND refunded = 0 AND created_at >= (NOW() - INTERVAL 30 DAY)"),
                'jobs' => Database::all("SELECT j.*, s.scene_number FROM ai_jobs j LEFT JOIN scenes s ON s.id = j.scene_id WHERE j.provider='aiport' ORDER BY j.id DESC LIMIT 8"),
            ],
            'connections' => [
                [
                    'name' => 'ElevenLabs API',
                    'role' => 'Suara karakter, narasi, efek suara',
                    'configured' => Env::has('ELEVENLABS_API_KEY'),
                    'env' => 'ELEVENLABS_API_KEY',
                    'detail' => 'Voice ID disimpan per karakter (PHASE 5)',
                    'phase' => 5,
                    'link' => 'https://elevenlabs.io/app/settings/api-keys',
                ],
                [
                    'name' => 'Google Flow',
                    'role' => 'Pembuat video — semiotomatis lewat antarmuka Flow',
                    'configured' => null,
                    'env' => null,
                    'detail' => 'Tidak memakai API tidak resmi. Prompt disiapkan aplikasi, video dibuat di Flow lalu diunggah kembali.',
                    'phase' => 6,
                    'link' => 'https://labs.google/fx/tools/flow',
                ],
                [
                    'name' => 'FFmpeg',
                    'role' => 'Penggabungan video, audio, subtitle, ekspor MP4',
                    'configured' => $ff !== null,
                    'env' => 'FFMPEG_PATH',
                    'detail' => $ff ? "Versi $ff terdeteksi" : 'Belum terdeteksi di server',
                    'phase' => 7,
                    'link' => 'https://ffmpeg.org/',
                ],
            ],
        ]);
    }

    /** Tes koneksi tanpa biaya: mengambil daftar model. */
    public function testGemini(): void
    {
        try {
            $models = Gemini::listModels();
            $current = Gemini::textModel();
            Audit::log('gemini_tested', 'settings', null, ['ok' => true, 'models' => count($models)]);
            if (in_array($current, $models, true)) {
                Flash::set('success', 'Koneksi Gemini berhasil. ' . count($models) . " model tersedia; model aktif \"$current\" siap dipakai.");
            } else {
                Flash::set('error', 'Koneksi Gemini berhasil, tetapi model aktif "' . $current . '" tidak ada di akun Anda. Pilih model dari daftar di bawah.');
            }
        } catch (GeminiException $e) {
            Audit::log('gemini_tested', 'settings', null, ['ok' => false]);
            Flash::set('error', $e->getMessage());
        }
        Http::redirect('/api-connections');
    }

    public function saveGeminiModel(): void
    {
        $which = ['fallback' => 'gemini_model_fallback', 'image' => 'gemini_model_image'][Http::input('which')] ?? 'gemini_model_text';
        $m = Http::input('model');
        if ($m !== '' && !preg_match('/^[A-Za-z0-9.\-_]{1,80}$/', $m)) {
            Flash::set('error', 'Nama model tidak valid.');
            Http::redirect('/api-connections');
        }
        $cached = Gemini::cachedModels();
        if ($m !== '' && $cached && !in_array($m, $cached, true)) {
            Flash::set('error', 'Model tidak ada di daftar akun Anda. Tekan "Tes koneksi" untuk memuat ulang daftar.');
            Http::redirect('/api-connections');
        }
        Setting::set($which, $m);
        Audit::log('settings_updated', 'settings', null, [$which => $m]);
        Flash::set('success', match ($which) {
            'gemini_model_fallback' => 'Model cadangan: ' . ($m ?: 'tidak ada'),
            'gemini_model_image' => 'Model gambar: ' . ($m ?: 'tidak ada (unggah manual saja)'),
            default => 'Model Gemini utama: ' . ($m ?: Gemini::textModel() . ' (bawaan)'),
        });
        Http::redirect('/api-connections');
    }

    public function saveGeminiVideo(): void
    {
        $m = Http::input('video_model');
        $r = Http::input('video_resolution');
        $rate = (int) preg_replace('/\D/', '', Http::input('usd_rate'));
        if (isset(Gemini::VIDEO_MODELS[$m])) {
            Setting::set('gemini_video_model', $m);
        }
        if (in_array($r, ['720p', '1080p'], true)) {
            Setting::set('gemini_video_resolution', $r);
        }
        if ($rate >= 5000 && $rate <= 50000) {
            Setting::set('usd_idr_rate', (string) $rate);
        }
        Audit::log('settings_updated', 'settings', null, ['gemini_video' => compact('m', 'r', 'rate')]);
        Flash::set('success', 'Pengaturan video Gemini disimpan: ' . Gemini::VIDEO_MODELS[Gemini::videoModel()][0] . ', ' . Gemini::videoResolution() . '.');
        Http::redirect('/api-connections#gemini-video');
    }

    public function saveAiport(): void
    {
        $im = Http::input('image_model');
        $ir = Http::input('image_resolution');
        $vm = Http::input('video_model');
        $vr = Http::input('video_resolution');
        if (isset(AIport::IMAGE_MODELS[$im])) {
            Setting::set('aiport_image_model', $im);
        }
        if (in_array($ir, ['1k', '2k', '4k'], true)) {
            Setting::set('aiport_image_resolution', $ir);
        }
        if (isset(AIport::VIDEO_MODELS[$vm])) {
            Setting::set('aiport_video_model', $vm);
            if (isset(AIport::VIDEO_MODELS[$vm][2][$vr])) {
                Setting::set('aiport_video_resolution', $vr);
            }
        }
        Audit::log('settings_updated', 'settings', null, ['aiport' => compact('im', 'ir', 'vm', 'vr')]);
        Flash::set('success', 'Pengaturan AIport disimpan.');
        Http::redirect('/api-connections#aiport');
    }

    public function aiportBalance(): void
    {
        try {
            $b = AIport::balance();
            Flash::set('success', 'Koneksi AIport berhasil. Saldo: Rp ' . number_format($b['balance'], 0, ',', '.'));
        } catch (AIportException $e) {
            Flash::set('error', $e->getMessage());
        }
        Http::redirect('/api-connections#aiport');
    }
}
