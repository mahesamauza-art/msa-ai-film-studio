# DEVELOPMENT_ROADMAP — MSA AI FILM STUDIO

Aturan: satu fase selesai, diuji, dan stabil sebelum fase berikutnya dimulai. Setiap fase menambah migrasi baru; tidak ada yang menghapus data.

## PHASE 1 — Fondasi ✅ (rilis ini)
- [x] Struktur folder modular, front controller, router
- [x] Konfigurasi `.env` (key hanya di server)
- [x] Sistem migrasi database (hanya menambah)
- [x] Autentikasi admin: login, logout, hash password, pembatasan percobaan, CSRF, regenerasi session
- [x] Dashboard: statistik nyata dari database, alur produksi 12 langkah, proyek terbaru, aktivitas terbaru, pemeriksaan sistem
- [x] Project management: buat, lihat, edit, ubah status/langkah, unggah cover, arsip & pulihkan, cari & filter
- [x] Isolasi folder per proyek + route media aman (anti path traversal)
- [x] Audit log (halaman + filter)
- [x] Settings: ganti password, model Gemini default, backup database & unduh
- [x] API Connections: status konfigurasi key (tanpa menampilkan key)
- [x] Sidebar 17 menu; modul fase berikutnya ditandai jujur
- [x] Skrip Windows `install.bat` & `start.bat`

Belum ada di PHASE 1 (disengaja): hapus permanen proyek, multi-user.

## PHASE 2 — Gemini & AI Scriptwriter
- Klien Gemini server-side (cURL), model dapat diganti, timeout & retry, log `ai_requests`
- Tombol "Tes koneksi" di API Connections
- Ide cerita → outline → naskah + dialog, versi naskah, setujui naskah
- Uji: koneksi gagal/berhasil, key salah, kuota habis

## PHASE 3 — Character, Location, Prop Studio
- CRUD aset lintas proyek + gambar referensi + ekspresi
- LOCK / UNLOCK dengan konfirmasi dan audit
- Analisis gambar referensi via Gemini (deskripsi otomatis untuk aset yang belum terkunci)
- Pasang aset ke proyek

## PHASE 4 — Storyboard & Scene Manager
- Pecah naskah → scene (Gemini), edit manual, urutkan
- Status scene 6 tahap; scene approved terlindung
- Versi per scene; revisi satu scene tidak mengubah yang lain
- Prompt gambar & video yang menyuntikkan deskripsi aset terkunci
- Image Studio: generate gambar (jika model mendukung) atau unggah manual

## PHASE 5 — ElevenLabs & Voice Studio
- Daftar suara dari akun, profil suara per karakter, Voice ID disimpan
- TTS per baris dialog, narasi, SFX; preview, unduh, simpan per scene
- Voice cloning hanya dengan catatan izin

## PHASE 6 — Flow Assistant
- Paket prompt per scene (prompt, gambar referensi, kamera, durasi, gerakan)
- Tombol salin & buka Google Flow; status job
- Unggah video hasil Flow, preview, catatan revisi
- Tidak ada klaim "video dibuat" sebelum file diunggah

## PHASE 7 — Film Editor (FFmpeg)
- Timeline scene, trim, transisi, volume, musik latar, narasi, subtitle (SRT)
- Rasio 9:16 / 16:9 / 1:1 (scale + pad/crop)
- Render pratinjau

## PHASE 8 — Export, Pengujian, Keamanan, Backup
- Render MP4 final via antrean, log render
- Backup terjadwal + restore terpandu
- Pengujian menyeluruh, review keamanan, panduan deploy DirectAdmin
