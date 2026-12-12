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
    public const CURRENT_PHASE = 8;

    /**
     * Menu ringkas: [label, path, ikon, path lain yang ikut aktif]. String tunggal = judul bagian.
     * Halaman lama (Scene Manager, Image Studio, Lokasi, Properti, Sound, Export) tetap ada,
     * dibuka lewat tab/tautan di halaman induknya.
     */
    public static function menu(): array
    {
        return [
            ['Beranda', '/', 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10', []],
            ['Film Saya', '/projects', 'M3 7h18M3 12h18M3 17h18', []],
            'Buat film',
            ['1. Naskah', '/scriptwriter', 'M4 20h4L19 9l-4-4L4 16v4z', []],
            ['2. Karakter & aset', '/characters', 'M12 12a4 4 0 100-8 4 4 0 000 8zm-7 9a7 7 0 0114 0', ['/locations', '/props']],
            ['3. Adegan & gambar', '/storyboard', 'M3 5h8v6H3zM13 5h8v6h-8zM3 13h8v6H3zM13 13h8v6h-8z', ['/scenes', '/images']],
            ['4. Video (unggah dari Flow)', '/flow', 'M5 4l14 8-14 8V4z', []],
            ['5. Suara & musik', '/voice', 'M12 3a3 3 0 013 3v6a3 3 0 01-6 0V6a3 3 0 013-3zM5 11a7 7 0 0014 0M12 18v3', ['/sound']],
            ['6. Jadi film', '/editor', 'M6 3v18M18 3v18M3 8h6M3 16h6M15 8h6M15 16h6', ['/export']],
            'Sistem',
            ['Koneksi API', '/api-connections', 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1', []],
            ['Pengaturan', '/settings', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-2.9 1.2V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-2.9-1.2l-.1.1a2 2 0 11-2.8-2.8l.1-.1A1.7 1.7 0 003 15H3a2 2 0 110-4h.1a1.7 1.7 0 001.2-2.9l-.1-.1a2 2 0 112.8-2.8l.1.1A1.7 1.7 0 009 4.1V4a2 2 0 114 0v.1a1.7 1.7 0 002.9 1.2l.1-.1a2 2 0 112.8 2.8l-.1.1A1.7 1.7 0 0021 11h.1a2 2 0 110 4H21z', []],
        ];
    }

    /** Info modul yang dibangun di fase berikutnya (untuk halaman jujur "belum tersedia"). */
    public const MODULES = [
        'flow' => ['Flow Assistant', 6, 'Sistem semiotomatis: aplikasi menyiapkan prompt, Anda membuat video di Google Flow, lalu mengunggah hasilnya. Tidak memakai API tidak resmi.', ['Paket prompt per scene + gambar referensi', 'Instruksi kamera, durasi, gerakan', 'Salin prompt & buka Google Flow', 'Upload & preview hasil video']],
        'voice' => ['Voice Studio', 5, 'ElevenLabs Text-to-Speech untuk setiap karakter, dialog dibuat per baris agar mudah diperbaiki.', ['Voice ID per karakter', 'Bahasa, kecepatan, emosi', 'Preview, generate, unduh', 'Simpan audio per scene']],
        'sound' => ['Sound Studio', 5, 'Narasi, efek suara (SFX), dan musik latar per scene.', ['SFX ElevenLabs', 'Upload musik berlisensi', 'Audio per scene']],
        'editor' => ['Film Editor', 7, 'Penyuntingan dengan FFmpeg: gabung video, audio, narasi, musik, subtitle, volume, transisi, rasio.', ['Timeline & trim', 'Subtitle SRT', 'Transisi & volume', '9:16 / 16:9 / 1:1']],
        'export' => ['Export Studio', 8, 'Render film final ke MP4 dengan log render dan riwayat ekspor.', ['Antrean render', 'Preset platform', 'Unduh MP4']],
    ];
}
