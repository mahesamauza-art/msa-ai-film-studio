# Laporan Pengujian PHASE 1

Lingkungan uji: PHP 8.3, MariaDB 10.11, server bawaan PHP, Chrome headless (desktop 1440px & HP 390px). Tanggal: 2 Des 2026.

| # | Skenario | Hasil |
|---|---|---|
| 1 | Akses dashboard tanpa login → diarahkan ke /login | ✅ |
| 2 | Login dengan password salah ditolak | ✅ |
| 3 | POST tanpa token CSRF ditolak | ✅ |
| 4 | Login benar → dashboard | ✅ |
| 5 | 6× gagal login → diblokir 15 menit | ✅ |
| 6 | Buat proyek dengan data tidak valid → kembali ke form + pesan | ✅ |
| 7 | Buat proyek valid → folder `storage/projects/{uuid}/` dengan 6 subfolder dibuat | ✅ |
| 8 | Judul berisi `<script>` ditampilkan ter-escape (anti XSS) | ✅ |
| 9 | Ubah langkah alur produksi | ✅ |
| 10 | Unggah cover PNG → tampil lewat route media | ✅ |
| 11 | Unggah file PHP berkedok .png → ditolak (MIME text/x-php) | ✅ |
| 12 | Path traversal `..%2F..%2F.env` pada media & backup → 404 | ✅ |
| 13 | Akses media tanpa login → diarahkan ke login | ✅ |
| 14 | Pencarian & filter proyek | ✅ |
| 15 | Halaman modul fase berikutnya menampilkan label fase, tanpa tombol palsu | ✅ |
| 16 | API Connections menampilkan status key tanpa membocorkan key | ✅ |
| 17 | Buat backup & unduh (gzip berisi 6 tabel) | ✅ |
| 18 | Arsipkan → muncul di Arsip → pulihkan | ✅ |
| 19 | Edit proyek, perubahan tercatat di audit log | ✅ |
| 20 | Semua halaman merespons 200; route tak dikenal 404 | ✅ |
| 21 | Header keamanan (CSP, X-Frame-Options) terkirim | ✅ |
| 22 | Logout menghapus sesi | ✅ |
| 23 | Tampilan desktop & HP, tanpa error konsol JavaScript | ✅ |
| 24 | `install.php` dijalankan ulang tidak mengubah data / admin | ✅ |

Belum diuji di lingkungan nyata: Windows asli (skrip `.bat`) dan Apache/LiteSpeed DirectAdmin (`.htaccess`). Perlu dicoba saat instalasi pertama.

## Tambahan v0.1.1 — VPS & installer web

Diuji di Ubuntu 24.04 bersih + layanan tiruan `br9-control`:

| # | Skenario | Hasil |
|---|---|---|
| 25 | Database `msa_film` lama tanpa `.env` → skrip berhenti, tidak mengubah data | ✅ |
| 26 | Instalasi penuh: paket, DB sendiri, `.env`, pool PHP-FPM, situs Nginx, migrasi, cron backup | ✅ |
| 27 | BR9 hanya dicek statusnya (`is-active`), tidak di-restart/diubah; status sama sebelum & sesudah | ✅ |
| 28 | Dijalankan ulang: `.env` & konfigurasi Nginx tidak ditimpa | ✅ |
| 29 | DNS belum mengarah → SSL dilewati dengan petunjuk, situs tetap jalan | ✅ |
| 30 | /install: kode salah ditolak, kode benar (huruf kecil/tanpa strip pun) membuat Owner | ✅ |
| 31 | /install tertutup setelah Owner dibuat | ✅ |
| 32 | Upload cover, backup, deteksi FFmpeg berjalan di bawah open_basedir pool | ✅ |
| 33 | `/.env`, `app/`, `storage/` tidak bisa diakses dari web (403/404) | ✅ |

Catatan: uji memakai tiruan `systemctl` (sandbox tanpa systemd). Perintah systemd di skrip hanya `is-active`, `reload`, `start`, `enable --now` untuk nginx, php8.3-fpm, mariadb.
