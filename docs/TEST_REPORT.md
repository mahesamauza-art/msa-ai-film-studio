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

## PHASE 2 (v0.2.0) — diuji dengan server Gemini tiruan + respons error asli Google

| # | Skenario | Hasil |
|---|---|---|
| 34 | Update dari v0.1.1: `git pull && bash deploy/update.sh` → backup, migrasi 002, data lama utuh | ✅ |
| 35 | Naskah tidak bisa dibuat sebelum ada outline disetujui | ✅ |
| 36 | Ide → 3 judul/logline/sinopsis/tokoh; terapkan judul+logline+sinopsis ke proyek | ✅ |
| 37 | Outline dibuat; bagian "thought" model tidak ikut tersimpan | ✅ |
| 38 | Edit draft di tempat; edit versi disetujui → versi baru (versi lama tetap) | ✅ |
| 39 | Naskah memakai isi outline yang disetujui (diperiksa di prompt) | ✅ |
| 40 | Revisi AI → versi baru; teks AI ditampilkan ter-escape (anti XSS) | ✅ |
| 41 | Setujui outline/naskah memajukan langkah & status proyek | ✅ |
| 42 | Unduh .txt; ID versi milik proyek lain / tidak valid → 404 | ✅ |
| 43 | Tes koneksi memuat model generateContent saja; model di luar daftar ditolak | ✅ |
| 44 | Model tidak ada (404) → pesan jelas; key salah (400) → pesan jelas | ✅ |
| 45 | Key dikirim lewat header, tidak ada di URL, log aplikasi, atau log Nginx | ✅ |
| 46 | Setiap panggilan tercatat di ai_requests & audit log | ✅ |

Belum diuji dengan Gemini asli (key hanya ada di VPS Owner) — uji pertama dilakukan Owner setelah update.

## PHASE 3 (v0.3.0) — diuji dengan server Gemini tiruan

| # | Skenario | Hasil |
|---|---|---|
| 47 | Update v0.2.0 → v0.3.0 dengan update.sh, migrasi 003, data lama utuh | ✅ |
| 48 | Impor dari outline: 5 aset dibuat & dipasang ke proyek | ✅ |
| 49 | Impor ulang: tidak ada duplikat; aset terkunci tidak berubah | ✅ |
| 50 | Unggah foto → otomatis jadi foto utama; tampil lewat route media (perlu login) | ✅ |
| 51 | Isi dari foto: gambar terkirim ke Gemini; field terisi tidak ditimpa tanpa centang | ✅ |
| 52 | Aset terkunci: edit, unggah, isi-AI, arsip semuanya ditolak | ✅ |
| 53 | Buka kunci tanpa alasan ditolak; dengan alasan tercatat di riwayat | ✅ |
| 54 | Nama duplikat ditolak; aset baru dari halaman proyek langsung terpasang | ✅ |
| 55 | URL jenis salah / gambar tidak ada → 404; media tanpa login → login | ✅ |
| 56 | Lepas aset dari proyek tidak menghapus aset | ✅ |
| 57 | Model utama 503 → otomatis pakai model cadangan dan berhasil | ✅ |
| 58 | Error 404 menampilkan model saran Google | ✅ |
| 59 | Tampilan HP tanpa error konsol | ✅ |

## PHASE 4 (v0.4.0) — diuji dengan naskah Mikwo asli + server Gemini tiruan

| # | Skenario | Hasil |
|---|---|---|
| 60 | Update v0.3.0 → v0.4.0, migrasi 004 | ✅ |
| 61 | Menu Storyboard/Scene Manager/Image Studio langsung ke proyek bila hanya satu | ✅ |
| 62 | Pecah naskah: nomor, lokasi, durasi, kamera, suara terbaca; dialog Musi identik dengan naskah | ✅ |
| 63 | Aset dipasang otomatis (Mikwo, Cucung, senter, kelambu, racun nyamuk, tikar, kamar) | ✅ |
| 64 | Prompt video memuat dialog persis + deskripsi aset + catatan desain final | ✅ |
| 65 | Adegan disetujui: sunting ditolak; "Perbarui dari naskah" melewatinya | ✅ |
| 66 | Sunting satu adegan: versi naik, snapshot tersimpan, adegan lain tetap | ✅ |
| 67 | Format dialog salah ditolak dengan pesan jelas | ✅ |
| 68 | Unggah gambar adegan; media adegan lain → 404 | ✅ |
| 69 | Buat gambar tanpa model gambar → pesan jelas; dengan model → foto aset terkunci ikut dikirim, rasio 9:16 | ✅ |
| 70 | Transisi status tidak sah ditolak; revisi wajib catatan | ✅ |
| 71 | Langkah produksi maju ke 6–7 | ✅ |
| 72 | Tampilan HP tanpa error konsol | ✅ |

## v0.4.5 — Produksi otomatis AIport (uji dengan server tiruan AIport)

| # | Uji | Hasil |
|---|-----|-------|
| 73 | Halaman perkiraan biaya: gambar Rp 463/adegan, video 8 dtk × Rp 463 = Rp 3.704 (720p); adegan terkunci/sudah punya hasil dilewati dengan alasan | ✅ |
| 74 | Tanpa batas anggaran → ditolak; tanpa centang setuju → ditolak; total berubah → ditolak | ✅ |
| 75 | Terpakai + perkiraan > batas anggaran → ditolak dengan rincian rupiah | ✅ |
| 76 | Kirim gambar: foto aset diunggah (cache sha1), prompt adegan + referensi dikirim; kirim ganda saat masih proses → ditolak | ✅ |
| 77 | Polling: processing → done → hasil diunduh, divalidasi (finfo), dipasang sebagai gambar utama; biaya asli dicatat | ✅ |
| 78 | Video hanya untuk adegan disetujui + bergambar; status generating → completed; proyek maju ke langkah 10 | ✅ |
| 79 | Video diputar dengan Range (206); tanpa login → dialihkan ke login | ✅ |
| 80 | Job gagal (refund) → adegan kembali "Disetujui", pesan galat tersimpan | ✅ |
| 81 | Cron `bin/poll-jobs.php` memproses job tanpa browser terbuka | ✅ |
| 82 | API Connections: cek saldo, simpan model & resolusi, riwayat 8 job | ✅ |

## v0.4.14 — Film Editor awal (FFmpeg)

| # | Uji | Hasil |
|---|-----|-------|
| 83 | Rencana render: video adegan dipakai bila ada, selain itu gambar diam / layar hitam | ✅ |
| 84 | Render di latar belakang; status "merender adegan 2/4" → selesai; halaman memuat ulang sendiri | ✅ |
| 85 | Output H.264 + AAC 720×1280 (9:16), faststart; segmen tanpa audio diberi audio senyap | ✅ |
| 86 | Subtitle dari dialog naskah persis (bahasa Musi) tertempel; file .srt waktu global benar | ✅ |
| 87 | Putar dengan Range (206); unduh MP4 dengan nama file proyek | ✅ |
| 88 | Render ganda ditolak selama masih berjalan | ✅ |

## v0.8.0 — Voice, Sound, Flow, Editor (audio), Export (uji dengan server ElevenLabs tiruan)

| # | Uji | Hasil |
|---|-----|-------|
| 89 | Daftar suara ElevenLabs dimuat; suara dipasang ke MIKWO & CUCUNG | ✅ |
| 90 | "Buat semua suara" hanya setelah centang persetujuan; perkiraan karakter & sisa kuota tampil | ✅ |
| 91 | Teks dikirim ke ElevenLabs persis (bahasa Musi) — dicek di log server tiruan | ✅ |
| 92 | Rekaman baru mengarsipkan yang lama; ubah teks naskah → "perlu dibuat ulang" | ✅ |
| 93 | Unggah musik & SFX (validasi MIME), volume disimpan | ✅ |
| 94 | Flow Assistant: salin prompt, unduh gambar, unggah video → terpasang ke adegan | ✅ |
| 95 | Render: suara diletakkan berurutan, SFX & musik dicampur, frame terakhir ditahan bila suara lebih panjang | ✅ |
| 96 | Subtitle .srt mengikuti waktu suara | ✅ |
| 97 | Ekspor YouTube 1920×1080 (latar blur) & MP3; unduh dengan nama file proyek | ✅ |
| 98 | Semua halaman modul 200 tanpa warning; menu tanpa label fase | ✅ |
| 99 | Render adegan yang videonya punya suara sendiri (stereo 44,1 kHz & mono 48 kHz) + volume suara asli — perbaikan bug "Invalid stream specifier: orig" | ✅ |

## v0.9.0 — Foto asli → kartun 2D (Character/Location/Prop Studio)

| # | Uji | Hasil |
|---|-----|-------|
| 100 | Foto asli diunggah ke karakter; tombol "Jadikan kartun 2D" tampil dengan pilihan AIport (Rp) & Gemini | ✅ |
| 101 | AIport: persetujuan biaya wajib, foto dikirim sebagai referensi, rasio 16:9 untuk sheet, hasil masuk galeri (bukan foto utama) | ✅ |
| 102 | Gemini: hasil langsung masuk galeri | ✅ |
| 103 | Foto asli tidak diubah; Owner memilih "Jadikan utama" lalu Kunci | ✅ |

## v0.10.0 — Panduan produksi & pemeriksa konsistensi

| # | Uji | Hasil |
|---|-----|-------|
| 104 | Halaman proyek: "Langkah berikutnya" dihitung otomatis dari data (10 langkah, naskah → ekspor) | ✅ |
| 105 | Pemeriksa konsistensi: pembicara tidak ada di karakter (saran ejaan mirip), karakter tanpa foto utama/belum dikunci, nama karakter mirip, pembicara tidak dicentang di adegan, adegan tanpa lokasi, aset tanpa foto (dikelompokkan) | ✅ |
| 106 | Storyboard menampilkan ringkasan masalah + langkah berikutnya, tautan ke panduan | ✅ |
| 107 | Pasang karakter/lokasi/properti dari pustaka langsung di halaman proyek (centang → Pasang) | ✅ |

## v0.10.1 — Menu ringkas

| # | Uji | Hasil |
|---|-----|-------|
| 108 | Menu 10 item: Beranda, Film Saya, 1. Naskah … 6. Jadi film, Koneksi API, Pengaturan; menu langkah menyala sesuai halaman proyek | ✅ |
| 109 | Karakter/Lokasi/Properti jadi tab dalam satu menu; Storyboard hanya 2 tombol utama, sisanya di "Pilihan lain" | ✅ |
| 110 | Semua halaman lama tetap terbuka (200, tanpa warning) | ✅ |

## v0.10.2 — AIport tidak lagi "loading terus"

| # | Uji | Hasil |
|---|-----|-------|
| 111 | "Setuju & buat" kembali < 0,1 dtk; job antre lalu dikirim di latar belakang (cron/halaman) satu per satu | ✅ |
| 112 | Gambar 4 adegan, video, dan kartun aset: antre → dikirim → diproses → terpasang | ✅ |
| 113 | Foto HP besar (8,7 MB, 4000×3000) diperkecil ke 1600 px (~1 MB) sebelum diunggah; file asli tidak berubah | ✅ |

## v0.10.3 — Antrean AI tahan galat + diagnosa

| # | Uji | Hasil |
|---|-----|-------|
| 114 | Job bermasalah (aset hilang) langsung "Gagal" dengan alasan, tidak menahan job lain | ✅ |
| 115 | Job antre > 20 menit tanpa terkirim → "Antrean macet (tanpa biaya)", antrean lanjut | ✅ |
| 116 | Galat tak terduga saat kirim/pantau dicatat di log & ditampilkan, antrean tetap jalan | ✅ |
| 117 | `php bin/diagnose.php`: versi, cron, saldo, 12 job terakhir + galat, 15 baris log (key disamarkan) | ✅ |

## v0.10.4 — "Provider failed" AIport

| # | Uji | Hasil |
|---|-----|-------|
| 118 | Cache URL unggahan AIport dibatasi 2 jam (URL lama bisa kedaluwarsa); cache lama dikosongkan lewat migrasi 010 | ✅ |
| 119 | "Provider failed" → dikirim ulang otomatis SEKALI dengan unggahan baru → berhasil | ✅ |
| 120 | Log gagal mencatat jenis, model, dan jumlah referensi | ✅ |

## v0.10.5 — Prompt ringkas (penyebab "Provider failed")

| # | Uji | Hasil |
|---|-----|-------|
| 121 | Temuan di server Owner: prompt adegan ±7.000 karakter (deskripsi properti dari AI kepanjangan + properti kembar) | ✅ ditemukan |
| 122 | Prompt kini ringkas: tiap kolom aset dipotong di batas kata, blok per aset dibatasi, properti kembar dibuang; total ke AI maks 3.800 karakter, aturan konsistensi selalu utuh | ✅ |
| 123 | Isian AI dari foto dibatasi 300 karakter per kolom | ✅ |
| 124 | Panduan menandai properti kembar | ✅ |


## v0.10.8 — Konsistensi pemeran & properti, persetujuan sekali klik

| # | Uji | Hasil |
|---|-----|-------|
| 125 | Temuan di server Owner (film "Mikwo Begadang Nonton Dracin"): 8 dari 14 gambar menukar aksi Mikwo ↔ Cucung; tikar dipakai sebagai selimut; lampu minyak digandakan | ✅ ditemukan |
| 126 | Penyebab: karakter diurutkan abjad (CUCUNG dulu) + kolom "peran: Tokoh utama" ikut ke prompt → AI memberi aksi ke Cucung | ✅ |
| 127 | Blok baru "PEMERAN & AKSI": tiap kalimat "Yang terlihat" diberikan ke tokoh yang pertama disebut (pelaku); "Tangan Mikwo … melirik Cucung" → aksi Mikwo | ✅ |
| 128 | Tokoh pelaku dikirim & dijelaskan lebih dulu (teks dan urutan gambar referensi) | ✅ |
| 129 | Kolom bukan-tampilan (peran, sifat) tidak dikirim ke AI gambar/video | ✅ |
| 130 | "ATURAN PROPERTI": tiap properti satu kali, fungsi & posisi asli (tikar tetap alas lantai) — diletakkan di awal agar tidak terpotong | ✅ |
| 131 | Deskripsi aset dipotong per kolom utuh (tidak lagi "bahan &.") | ✅ |
| 132 | Prompt otomatis selalu disusun ulang saat dikirim & saat halaman adegan dibuka; prompt tulisan Owner tetap dipakai apa adanya | ✅ |
| 133 | Halaman persetujuan: bila anggaran kurang, centang persetujuan sekaligus menaikkan batas ke terpakai + perkiraan (dibulatkan ribuan) — satu tombol | ✅ |

## v0.10.9 — Master ruangan & tokoh selalu ada

| # | Uji | Hasil |
|---|-----|-------|
| 134 | Temuan: 14 gambar memakai tata ruang berbeda (kasur lantai ↔ ranjang tinggi, jendela/lemari pindah), Cucung hilang di 6 adegan, lampu berganti, langit subuh masih malam, benda tambahan (kucing, teko, senter) | ✅ ditemukan |
| 135 | Panel "🎯 Konsistensi film" di Storyboard: pilih adegan master ruangan | ✅ |
| 136 | Gambar master dikirim sebagai referensi pertama (AIport & Gemini) + aturan "tiru persis tata letak, yang berubah hanya pose tokoh" | ✅ |
| 137 | Tokoh/properti "selalu ada" + keadaan default (mis. "tidur pulas di samping Mikwo") masuk ke PEMERAN & AKSI walau tidak disebut naskah | ✅ |
| 138 | Langit di jendela mengikuti JAM di judul adegan (malam / fajar subuh / pagi) | ✅ |
| 139 | Larangan hewan/benda tambahan; kelambu tidak dipakai sebagai selimut | ✅ |
| 140 | Tombol "Buka kunci adegan disetujui" (tanpa video) agar bisa dibuat ulang; adegan master tidak ikut dibuat ulang | ✅ |
