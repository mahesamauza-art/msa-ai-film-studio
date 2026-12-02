<?php
declare(strict_types=1);

namespace App\Core;

/** Daftar nilai tetap (jenis film, status, alur produksi, menu). */
final class Catalog
{
    public const FILM_TYPES = [
        'cartoon_2d' => 'Animasi Kartun 2D',
        'animation_3d' => 'Animasi 3D',
        'realistic' => 'Film Realistis',
        'documentary' => 'Dokumenter',
        'short_video' => 'Video Pendek',
    ];

    public const ASPECT_RATIOS = [
        '9:16' => '9:16 — TikTok, Shorts, Reels',
        '16:9' => '16:9 — YouTube',
        '1:1' => '1:1 — Media sosial',
    ];

    public const STATUSES = [
        'idea' => ['Ide', 'slate'],
        'scripting' => ['Penulisan Naskah', 'violet'],
        'pre_production' => ['Pra-Produksi', 'sky'],
        'production' => ['Produksi', 'amber'],
        'post_production' => ['Pasca-Produksi', 'indigo'],
        'completed' => ['Selesai', 'emerald'],
    ];

    public const LANGUAGES = [
        'id' => 'Bahasa Indonesia',
        'en' => 'English',
        'ms' => 'Bahasa Melayu',
        'plm' => 'Bahasa Palembang / Musi',
    ];

    /** 12 langkah alur produksi → fase modul yang menanganinya. */
    public const STEPS = [
        1 => ['Ide cerita', 2],
        2 => ['Naskah & dialog', 2],
        3 => ['Karakter', 3],
        4 => ['Lokasi & latar', 3],
        5 => ['Storyboard', 4],
        6 => ['Pembagian scene', 4],
        7 => ['Gambar referensi', 4],
        8 => ['Prompt video', 6],
        9 => ['Suara karakter', 5],
        10 => ['Video via Google Flow', 6],
        11 => ['Gabung video & audio', 7],
        12 => ['Ekspor MP4', 8],
    ];

    /** Fase yang sudah dibangun & diuji. Naikkan saat fase berikutnya rilis. */
    public const CURRENT_PHASE = 1;

    public static function menu(): array
    {
        return [
            ['Dashboard', '/', 1, 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
            ['New Film', '/projects/create', 1, 'M12 5v14M5 12h14'],
            ['My Projects', '/projects', 1, 'M3 7h18M3 12h18M3 17h18'],
            ['AI Scriptwriter', '/module/scriptwriter', 2, 'M4 20h4L19 9l-4-4L4 16v4z'],
            ['Character Studio', '/module/characters', 3, 'M12 12a4 4 0 100-8 4 4 0 000 8zm-7 9a7 7 0 0114 0'],
            ['Location Studio', '/module/locations', 3, 'M12 21s-7-6.5-7-12a7 7 0 0114 0c0 5.5-7 12-7 12zm0-9a3 3 0 100-6 3 3 0 000 6z'],
            ['Prop Library', '/module/props', 3, 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8'],
            ['Storyboard', '/module/storyboard', 4, 'M3 5h8v6H3zM13 5h8v6h-8zM3 13h8v6H3zM13 13h8v6h-8z'],
            ['Scene Manager', '/module/scenes', 4, 'M4 6h16M4 12h10M4 18h7'],
            ['Image Studio', '/module/images', 4, 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5'],
            ['Flow Assistant', '/module/flow', 6, 'M5 4l14 8-14 8V4z'],
            ['Voice Studio', '/module/voice', 5, 'M12 3a3 3 0 013 3v6a3 3 0 01-6 0V6a3 3 0 013-3zM5 11a7 7 0 0014 0M12 18v3'],
            ['Sound Studio', '/module/sound', 5, 'M9 18V5l12-2v13M9 18a3 3 0 11-6 0 3 3 0 016 0zm12-2a3 3 0 11-6 0 3 3 0 016 0z'],
            ['Film Editor', '/module/editor', 7, 'M6 3v18M18 3v18M3 8h6M3 16h6M15 8h6M15 16h6'],
            ['Export Studio', '/module/export', 8, 'M12 3v12m0 0l-4-4m4 4l4-4M4 17v3h16v-3'],
            ['API Connections', '/api-connections', 1, 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1'],
            ['Settings', '/settings', 1, 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-2.9 1.2V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-2.9-1.2l-.1.1a2 2 0 11-2.8-2.8l.1-.1A1.7 1.7 0 003 15H3a2 2 0 110-4h.1a1.7 1.7 0 001.2-2.9l-.1-.1a2 2 0 112.8-2.8l.1.1A1.7 1.7 0 009 4.1V4a2 2 0 114 0v.1a1.7 1.7 0 002.9 1.2l.1-.1a2 2 0 112.8 2.8l-.1.1A1.7 1.7 0 0021 11h.1a2 2 0 110 4H21z'],
        ];
    }

    /** Info modul yang dibangun di fase berikutnya (untuk halaman jujur "belum tersedia"). */
    public const MODULES = [
        'scriptwriter' => ['AI Scriptwriter', 2, 'Gemini menulis ide cerita, outline, naskah, dan dialog. Naskah memiliki versi dan bisa disetujui.', ['Ide cerita → outline', 'Naskah + dialog per adegan', 'Versi naskah & persetujuan', 'Model Gemini dapat diganti dari Settings']],
        'characters' => ['Character Studio', 3, 'Perpustakaan karakter permanen yang dipakai lintas proyek, dengan fitur LOCK CHARACTER.', ['Foto referensi & ekspresi', 'Wajah, rambut, pakaian, tubuh, usia visual', 'Profil suara per karakter', 'LOCK: AI tidak boleh mengubah desain tanpa izin']],
        'locations' => ['Location Studio', 3, 'Database lokasi tetap (rumah rakit, Sungai Musi, rumah panggung, kebun, hutan) dengan LOCK LOCATION.', ['Gambar referensi & deskripsi tetap', 'Waktu & pencahayaan', 'LOCK LOCATION']],
        'props' => ['Prop Library', 3, 'Properti tetap (perahu, smartphone, peralatan rumah tangga) dengan LOCK PROP.', ['Gambar referensi', 'Deskripsi tetap', 'LOCK PROP']],
        'storyboard' => ['Storyboard', 4, 'Naskah dipecah menjadi panel storyboard yang terhubung ke karakter, lokasi, dan properti terkunci.', ['Panel per scene', 'Timeline scene', 'Tautan ke aset terkunci']],
        'scenes' => ['Scene Manager', 4, 'Kelola scene dengan 6 status. Scene yang sudah disetujui tidak diubah otomatis.', ['Draft → Waiting Approval → Approved → Generating → Completed / Revision Required', 'Revisi satu scene tidak mengubah scene lain', 'Riwayat versi per scene']],
        'images' => ['Image Studio', 4, 'Prompt gambar referensi per scene, generate via Gemini jika model mendukung, atau unggah manual.', ['Prompt gambar yang menyuntikkan aset terkunci', 'Generate / unggah gambar', 'Preview & pilih gambar utama']],
        'flow' => ['Flow Assistant', 6, 'Sistem semiotomatis: aplikasi menyiapkan prompt, Anda membuat video di Google Flow, lalu mengunggah hasilnya. Tidak memakai API tidak resmi.', ['Paket prompt per scene + gambar referensi', 'Instruksi kamera, durasi, gerakan', 'Salin prompt & buka Google Flow', 'Upload & preview hasil video']],
        'voice' => ['Voice Studio', 5, 'ElevenLabs Text-to-Speech untuk setiap karakter, dialog dibuat per baris agar mudah diperbaiki.', ['Voice ID per karakter', 'Bahasa, kecepatan, emosi', 'Preview, generate, unduh', 'Simpan audio per scene']],
        'sound' => ['Sound Studio', 5, 'Narasi, efek suara (SFX), dan musik latar per scene.', ['SFX ElevenLabs', 'Upload musik berlisensi', 'Audio per scene']],
        'editor' => ['Film Editor', 7, 'Penyuntingan dengan FFmpeg: gabung video, audio, narasi, musik, subtitle, volume, transisi, rasio.', ['Timeline & trim', 'Subtitle SRT', 'Transisi & volume', '9:16 / 16:9 / 1:1']],
        'export' => ['Export Studio', 8, 'Render film final ke MP4 dengan log render dan riwayat ekspor.', ['Antrean render', 'Preset platform', 'Unduh MP4']],
    ];
}
