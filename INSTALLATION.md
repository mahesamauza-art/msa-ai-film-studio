# INSTALLATION — MSA AI FILM STUDIO

Tidak butuh XAMPP. Cukup **PHP 8.1+** dan **MySQL/MariaDB**. Node.js tidak dibutuhkan (CSS sudah dikompilasi).

---

## A. Windows (lokal)

### 1. Pasang PHP dan MariaDB (sekali saja)
Buka **PowerShell** atau **Command Prompt**, lalu jalankan:

```
winget install PHP.PHP.8.3
winget install MariaDB.Server
```

- Saat instalasi MariaDB, buat **password root** dan catat.
- Tutup lalu buka lagi jendela terminal agar perintah `php` dikenali.
- Cek: `php -v` harus menampilkan versi 8.x.

> Tanpa winget? Unduh PHP "VS16 x64 Thread Safe" (zip) dari https://windows.php.net/download, ekstrak ke `C:\php`, lalu tambahkan `C:\php` ke PATH. MariaDB: https://mariadb.org/download (installer .msi).

### 2. Ekstrak aplikasi
Ekstrak `msa-ai-film-studio.zip`, misalnya ke `C:\MSA\msa-ai-film-studio`.

### 3. Jalankan `install.bat` (klik dua kali)
- Jalankan pertama kali → file `.env` dibuat. `install.bat` juga mengaktifkan ekstensi PHP yang diperlukan (`pdo_mysql`, `curl`, `fileinfo`, `mbstring`, `openssl`, `gd`, `zip`) di `php.ini`.
- Buka `.env` dengan Notepad, isi minimal:
  ```
  DB_USER=root
  DB_PASS=password_root_mariadb_anda
  ```
- Jalankan `install.bat` **sekali lagi** → database dibuat, tabel dibuat, lalu Anda diminta membuat **akun Owner** (username + password min. 10 karakter).

### 4. Jalankan `start.bat` (klik dua kali)
Browser terbuka di **http://127.0.0.1:8080**. Masuk dengan akun Owner. Biarkan jendela hitam terbuka selama memakai aplikasi; tutup untuk berhenti.

### 5. (Nanti) FFmpeg — dibutuhkan mulai PHASE 7
Unduh "release essentials" dari https://www.gyan.dev/ffmpeg/builds/, ekstrak ke `C:\ffmpeg`, lalu di `.env`:
```
FFMPEG_PATH=C:\ffmpeg\bin\ffmpeg.exe
FFPROBE_PATH=C:\ffmpeg\bin\ffprobe.exe
```

### 6. API key
Isi `GEMINI_API_KEY` dan `ELEVENLABS_API_KEY` di `.env`. Key hanya dibaca server, tidak pernah dikirim ke browser. Status terlihat di menu **API Connections**.

---

## A2. VPS Ubuntu 24.04 — disarankan (bisa dari HP)

Aman untuk VPS yang sudah berisi proyek lain (mis. BR9 di `/opt/br9`): skrip tidak me-restart atau mengubah layanan lain, memakai situs Nginx, PHP-FPM pool, dan database tersendiri, serta membackup konfigurasi Nginx/PHP lebih dulu. Sebaiknya jalankan saat BR9 tidak sedang LIVE.

1. **Siapkan subdomain**: di pengelola domain buat *A record* `film.domainanda.com` → IP VPS.
2. **Buka konsol VPS** dari HP (konsol web provider, atau aplikasi SSH seperti Termius).
3. **Tempel satu perintah** (ganti subdomainnya):
   ```bash
   sudo git clone https://github.com/mahesamauza-art/msa-ai-film-studio /var/www/msa-film-studio && sudo bash /var/www/msa-film-studio/deploy/install-vps.sh film.domainanda.com
   ```
4. Di akhir, layar menampilkan **alamat /install** dan **kode setup**. Buka alamat itu di HP, masukkan kode, buat akun Owner. Halaman /install tertutup otomatis setelahnya.

Yang dipasang/dibuat skrip: PHP 8.3-FPM (pool `msa-film`, prioritas rendah), Nginx (jika belum ada), MariaDB (jika belum ada), FFmpeg (jika belum ada), database `msa_film`, HTTPS Let's Encrypt (jika DNS sudah mengarah), backup database harian 03:15 (disimpan 30 hari).

Skrip berhenti tanpa mengubah apa pun jika menemukan panel hosting, port 80/443 dipakai selain Nginx, domain sudah dipakai situs lain, atau database `msa_film` lama tanpa `.env`.

**SSL belum aktif karena DNS belum siap?** Jalankan ulang baris kedua perintah (`sudo bash /var/www/msa-film-studio/deploy/install-vps.sh film.domainanda.com`). Aman diulang.

**Update aplikasi di VPS** (data tetap aman):
```bash
cd /var/www/msa-film-studio && sudo -u www-data php bin/backup.php && sudo git pull && sudo bash deploy/install-vps.sh film.domainanda.com
```

---

## B. Hosting DirectAdmin

1. **Buat database**: DirectAdmin → *MySQL Management* → *Create new Database*. Catat nama DB, user, password.
2. **Unggah file**: kompres folder aplikasi (tanpa `.env` lokal), unggah lewat *File Manager*, ekstrak.
   - **Disarankan**: letakkan aplikasi di luar `public_html` (mis. `/home/USER/msa-ai-film-studio`) lalu arahkan document root domain/subdomain ke folder `public/`.
   - **Alternatif**: ekstrak isi aplikasi langsung ke `public_html`. File `.htaccess` di root meneruskan semua permintaan ke `public/` dan memblokir `.env`, `app/`, `storage/`, dll.
3. **Buat `.env`**: salin `.env.example` → `.env`, isi `DB_HOST=localhost`, `DB_NAME`, `DB_USER`, `DB_PASS`, set `APP_ENV=production` dan `APP_DEBUG=false`.
4. **Pilih PHP 8.1+** di *PHP Version Selector* (aktifkan ekstensi pdo_mysql, curl, fileinfo, mbstring, gd).
5. **Instal**: jika ada menu *Terminal/SSH*: `cd ~/msa-ai-film-studio && php bin/install.php`.
   Tanpa SSH: jalankan `install.bat` di Windows terhadap database hosting (isi `.env` lokal dengan host DB jarak jauh jika diizinkan), atau impor backup SQL dari lokal lewat phpMyAdmin.
6. Pastikan folder `storage/` bisa ditulis (izin 755/775).
7. Aktifkan HTTPS (Let's Encrypt di DirectAdmin). Cookie sesi otomatis menjadi `Secure` di HTTPS.

### Memindahkan data dari Windows ke hosting
1. Settings → **Buat Backup Sekarang** → unduh file `.sql.gz`.
2. Impor ke database hosting lewat phpMyAdmin.
3. Salin folder `storage/projects/` ke hosting (berisi cover, gambar, audio, video per proyek).

---

## C. Memperbarui aplikasi (tanpa kehilangan data)
1. Settings → **Buat Backup Sekarang** (dan salin `storage/`).
2. Timpa folder `app/`, `public/`, `bin/`, `database/` dengan versi baru. **Jangan** timpa `.env` dan `storage/`.
3. Jalankan `install.bat` / `php bin/install.php` → hanya migrasi baru yang dijalankan; data lama tetap.

## D. Perintah berguna
| Perintah | Fungsi |
|---|---|
| `php bin/install.php` | Instal / migrasi / buat Owner pertama |
| `php bin/backup.php` | Backup database (bisa dijadwalkan cron) |
| `php bin/reset-password.php USERNAME` | Reset password jika lupa |
| `sudo php bin/set-key.php gemini` | Simpan Gemini API key (dicek dulu, tersembunyi) |
| `sudo php bin/set-key.php elevenlabs` | Simpan ElevenLabs API key |
| `php bin/diagnose.php` | Diagnosa cepat (saldo, status job AI, log) tanpa menampilkan API key |
| `sudo php bin/set-key.php aiport` | Simpan AIport API key (cek saldo; untuk gambar & video otomatis) |

## E. Masalah umum
| Gejala | Solusi |
|---|---|
| "Tidak dapat terhubung ke database" | MariaDB belum berjalan, atau DB_USER/DB_PASS salah di `.env` |
| "Terlalu banyak percobaan gagal" | Tunggu 15 menit atau jalankan `reset-password.php` |
| Upload gagal untuk file besar | Naikkan `upload_max_filesize` & `post_max_size` di php.ini / PHP Selector |
| Port 8080 dipakai | Edit `set PORT=8080` di `start.bat` |
