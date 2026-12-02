<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Env;
use App\Core\SystemCheck;
use App\Core\View;
use App\Models\Setting;

final class ApiConnectionsController
{
    public function index(): void
    {
        $ff = SystemCheck::ffmpegVersion();
        View::render('api/index', [
            'title' => 'API Connections',
            'connections' => [
                [
                    'name' => 'Gemini API',
                    'role' => 'AI Film Director — naskah, scene, prompt, analisis gambar',
                    'configured' => Env::has('GEMINI_API_KEY'),
                    'env' => 'GEMINI_API_KEY',
                    'detail' => 'Model teks: ' . (Setting::get('gemini_model_text') ?: Env::get('GEMINI_MODEL_TEXT', '—')),
                    'phase' => 2,
                    'link' => 'https://aistudio.google.com/apikey',
                ],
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
                    'link' => 'https://www.gyan.dev/ffmpeg/builds/',
                ],
            ],
        ]);
    }
}
