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

## PHASE 2 — Gemini & AI Scriptwriter ✅ (v0.2.0)
- [x] Klien Gemini server-side (REST resmi, key di header), retry 1× untuk 429/5xx, pesan error bahasa Indonesia
- [x] Log pemakaian `ai_requests` (tanpa isi prompt/key) + ringkasan 30 hari di API Connections
- [x] Tes koneksi gratis (daftar model) + pilih model dari daftar akun
- [x] `bin/set-key.php` — simpan key tersembunyi, dicek dulu ke penyedia
- [x] Ide singkat → 3 judul, logline, sinopsis, tokoh (JSON terstruktur) → terapkan ke proyek
- [x] Outline adegan (±8 detik/adegan sesuai klip Flow) dari data proyek
- [x] Naskah & dialog dari outline yang disetujui (bahasa proyek, termasuk Palembang/Musi)
- [x] Versi berurutan; versi disetujui terkunci; revisi AI & suntingan selalu jadi versi baru
- [x] Alur produksi maju otomatis (outline → langkah 2, naskah → langkah 3)
- [x] Unduh naskah .txt
- [x] `deploy/update.sh` — update satu perintah (backup DB → git pull → migrasi)

## PHASE 3 — Character, Location, Prop Studio ✅ (v0.3.0)
- [x] Perpustakaan aset permanen lintas proyek (karakter, lokasi, properti) dengan field visual tetap
- [x] Galeri foto per aset (utama, ekspresi, sudut lain, referensi); file tidak pernah dihapus
- [x] LOCK: aset terkunci menolak edit, ganti foto utama, unggah, isi-AI, dan arsip; buka kunci wajib alasan
- [x] Riwayat snapshot setiap perubahan (asset_revisions) + audit log
- [x] "Deskripsi tetap untuk prompt" + tombol Salin (siap ditempel ke Google Flow; dipakai otomatis di PHASE 4/6)
- [x] Impor tokoh/lokasi/properti dari outline disetujui (Gemini); aset yang sudah ada tidak diubah, hanya dipasang
- [x] Isi deskripsi dari foto referensi (Gemini vision); default hanya mengisi field kosong
- [x] Pasang/lepas aset ke proyek; bagian "Karakter, Lokasi & Properti" di halaman proyek
- [x] Gemini: model cadangan otomatis saat 503/429; pesan 404 menampilkan model saran Google

## PHASE 4 — Storyboard, Scene Manager, Image Studio ✅ (v0.4.0)
- [x] Pecah naskah disetujui → adegan TANPA AI (parser lokal): dialog disalin persis huruf per huruf, tanpa kuota
- [x] Karakter (pembicara & disebut), lokasi, dan properti dipasang otomatis ke tiap adegan
- [x] Prompt gambar & video disusun deterministik + deskripsi tetap aset (verbatim), catatan "desain final" untuk aset terkunci
- [x] 6 status: Draft → Menunggu persetujuan → Disetujui → Sedang dibuat di Flow → (Selesai di PHASE 6) / Perlu revisi
- [x] Adegan disetujui terkunci; "Perbarui dari naskah" hanya mengubah adegan Draft/Perlu revisi
- [x] Revisi satu adegan tidak menyentuh adegan lain; snapshot per perubahan (scene_versions)
- [x] Image Studio: unggah gambar dari Flow per adegan; opsional buat gambar dengan model gambar Gemini + foto aset sebagai referensi
- [x] Storyboard (kartu sesuai rasio + timeline durasi) & Scene Manager (daftar + aksi cepat), tombol Salin prompt

## Tambahan v0.4.5 — Produksi otomatis AIport ✅
- [x] Gambar adegan otomatis (nano-banana img2img, foto aset terkunci sebagai referensi)
- [x] Video adegan otomatis (minimax multimodal) untuk adegan yang disetujui
- [x] Perkiraan rupiah + persetujuan Owner + batas anggaran per proyek sebelum saldo dipakai
- [x] Pemantauan job (browser + cron tiap menit), unduh & pasang hasil, refund bila gagal

## Tambahan v0.4.13 — Pilihan Gemini ✅
- [x] Gambar semua adegan via Gemini (antrean satu per satu)
- [x] Video adegan via Gemini Veo (resmi, predictLongRunning) dengan perkiraan rupiah & persetujuan
- [x] Mode "hanya karakter" per proyek (lokasi & properti tidak dikirim ke AI)

## PHASE 7 (awal) — Film Editor ✅ (v0.4.14)
- [x] Gabung semua adegan → satu MP4 (video adegan; bila belum ada video → gambar diam sesuai durasi)
- [x] Subtitle otomatis dari dialog naskah (teks persis), ditempel + file .srt
- [x] Render di latar belakang (nice), status langsung di halaman, putar & unduh dari HP
- [ ] Trim, transisi, musik, volume, suara karakter (setelah PHASE 5)

## v0.8.0 — Semua modul aktif ✅
- [x] PHASE 5 Voice Studio: suara ElevenLabs per karakter, suara per baris dialog (teks persis), rekaman sendiri, kuota karakter & persetujuan
- [x] PHASE 5 Sound Studio: musik latar (loop + fade), SFX per adegan, volume suara asli video
- [x] PHASE 6 Flow Assistant: salin prompt, unduh gambar adegan, buka Flow, unggah video hasil Flow
- [x] PHASE 7 Film Editor: campur suara + SFX + musik, subtitle mengikuti waktu suara, tahan frame terakhir bila suara lebih panjang
- [x] PHASE 8 Export Studio: TikTok/Reels 1080p, WhatsApp kecil, YouTube 16:9 & Instagram 1:1 (latar blur), MP3

## v0.10.0 — Lebih konsisten & mudah ✅
- [x] Panduan produksi otomatis (langkah berikutnya satu tombol)
- [x] Pemeriksa konsistensi dengan tombol perbaikan
- [x] Pasang aset dari pustaka langsung di halaman proyek
- [x] Foto asli → kartun 2D di studio aset (v0.9.0)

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
