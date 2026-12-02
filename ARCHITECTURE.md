# ARCHITECTURE — MSA AI FILM STUDIO

Professional AI Film Production System. Aplikasi web PHP 8 + MySQL/MariaDB yang dijalankan sendiri oleh Owner/Admin, pertama di Windows lalu dipindah ke hosting DirectAdmin.

## 1. Prinsip desain

1. **Jujur terhadap kemampuan.** Fitur hanya ditampilkan aktif jika benar-benar bekerja. Modul yang belum dibangun diberi label fase, tanpa tombol palsu.
2. **API key hanya di server.** Semua panggilan Gemini/ElevenLabs lewat PHP (server-side). JavaScript tidak pernah menerima key.
3. **Google Flow semiotomatis.** Tidak ada API publik resmi Google Flow yang dipakai. Aplikasi menyiapkan prompt, gambar referensi, dan instruksi kamera; pengguna membuka Flow, menghasilkan video, lalu mengunggah hasilnya kembali.
4. **Data tidak pernah hilang saat pembaruan.** Skema diubah hanya lewat migrasi tambahan (tidak ada DROP pada data). Proyek diarsipkan, bukan dihapus.
5. **Modular.** Setiap studio = controller + model + view sendiri, sehingga fase berikutnya menambah file, bukan menulis ulang.

## 2. Tumpukan teknologi

| Lapisan | Teknologi |
|---|---|
| Server | PHP 8.1+ (built-in server di Windows, Apache/LiteSpeed di DirectAdmin) |
| Database | MySQL 8 / MariaDB 10.6+ via PDO (prepared statements) |
| UI | HTML server-rendered, Tailwind CSS (dikompilasi ke `public/assets/css/app.css`, tidak butuh Node saat dijalankan), JavaScript vanilla |
| AI teks/gambar | Gemini API (PHASE 2) — model diatur di `.env`/Settings |
| AI suara | ElevenLabs API (PHASE 5) |
| Video | Google Flow melalui antarmuka web (PHASE 6, semiotomatis) |
| Editing | FFmpeg CLI (PHASE 7) |

## 3. Struktur folder

```
msa-ai-film-studio/
├── public/                 ← satu-satunya folder yang boleh diakses web (document root)
│   ├── index.php           ← front controller + router untuk php -S
│   ├── .htaccess           ← rewrite untuk Apache/LiteSpeed
│   └── assets/css|js|img
├── app/
│   ├── bootstrap.php       ← load .env, session, error handler, autoload
│   ├── routes.php          ← daftar semua route
│   ├── Core/               ← Env, Database, Router, View, Auth, Csrf, Audit, Storage, Upload, Flash, Http
│   ├── Controllers/        ← satu controller per modul
│   ├── Models/             ← akses data per tabel
│   └── Views/              ← template PHP (layout, partials, halaman)
├── database/migrations/    ← 001_*.sql, 002_*.sql … (hanya bertambah)
├── bin/                    ← install.php, migrate.php, backup.php, create-admin.php (CLI)
├── storage/                ← TIDAK publik
│   ├── projects/{uuid}/    ← file terisolasi per proyek (cover, images, audio, video, exports)
│   ├── backups/            ← dump database
│   ├── logs/               ← app.log
│   └── tmp/
├── resources/css/app.css   ← sumber Tailwind
├── .env.example            ← template konfigurasi (salin ke .env)
├── start.bat / install.bat ← skrip Windows
└── *.md                    ← dokumentasi
```

## 4. Alur permintaan

```
Browser → public/index.php → bootstrap (env, session, security headers)
       → Router (method + path) → middleware (auth, csrf) → Controller
       → Model (PDO) → View (layout + halaman) → HTML
```

File proyek (cover, gambar, video) tidak dilayani langsung oleh web server. Mereka dilayani oleh route `/media/...` yang memeriksa login, memvalidasi UUID proyek, dan memastikan path akhir berada di dalam `storage/projects/{uuid}` (`realpath` + prefix check) — mencegah path traversal.

## 5. Modul & fase

| Menu | Modul | Fase |
|---|---|---|
| Dashboard, New Film, My Projects, Settings, API Connections | Core | 1 |
| AI Scriptwriter | Gemini: ide → naskah → dialog | 2 |
| Character Studio, Location Studio, Prop Library | Perpustakaan aset + LOCK | 3 |
| Storyboard, Scene Manager, Image Studio | Scene, status, prompt gambar | 4 |
| Voice Studio, Sound Studio | ElevenLabs TTS/SFX | 5 |
| Flow Assistant | Prompt Flow, salin, buka Flow, upload video | 6 |
| Film Editor | FFmpeg: gabung, audio, subtitle, rasio | 7 |
| Export Studio | Render MP4 final, pengujian, backup | 8 |

## 6. Aturan konsistensi (LOCK)

- Karakter/lokasi/properti memiliki kolom `is_locked`. Ketika terkunci, setiap prompt yang dibangun sistem menyuntikkan deskripsi tetap aset itu apa adanya, dan endpoint edit menolak perubahan kecuali pengguna membuka kunci secara eksplisit (tercatat di audit log).
- Scene berstatus `approved` tidak diubah otomatis oleh AI. Revisi membuat versi baru hanya untuk scene itu (`scene_versions`), scene lain tidak tersentuh.

## 7. Keamanan

- `.env` di luar `public/`; key dibaca hanya oleh PHP.
- Login dengan `password_hash` (bcrypt/argon2), regenerasi session ID, cookie `HttpOnly` + `SameSite=Lax` (+`Secure` di HTTPS), batas 5 percobaan gagal / 15 menit per IP+username.
- Token CSRF di semua form POST.
- Semua query memakai prepared statement.
- Upload: cek ukuran, ekstensi whitelist, MIME asli via `finfo`, nama file acak, disimpan di luar web root.
- Header: CSP `default-src 'self'`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`.
- Audit log untuk login, logout, perubahan proyek, backup, perubahan pengaturan.
- Backup database dari menu Settings / `bin/backup.php`.

## 8. Portabilitas ke DirectAdmin

- Arahkan domain ke folder `public/` (atau pakai `.htaccess` root yang meneruskan ke `public/`).
- Isi `.env` dengan kredensial database hosting, jalankan `php bin/migrate.php` (atau via menu Terminal DirectAdmin). Migrasi hanya menambah, data lama tetap.
- Path dihitung relatif (`APP_ROOT`), tidak ada path Windows yang di-hardcode. FFmpeg diatur lewat `FFMPEG_PATH`.
