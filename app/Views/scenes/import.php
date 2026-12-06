<?php
$base = '/projects/' . $p['uuid'];
$ask = $ask ?? [];
$mode = $ask['mode'] ?? ($scenes ? 'fix' : 'all');
?>
<div class="max-w-3xl space-y-4">
    <a href="<?= url($base . '/storyboard') ?>" class="text-sm text-slate-400">← Storyboard</a>

    <section class="card p-5 space-y-3">
        <h2 class="section-title">🤖 Asisten Film</h2>
        <p class="text-xs text-slate-400">Tulis ide atau keluhan dengan bahasa biasa. Asisten (Gemini) menyusun adegan lengkap — gambar, aksi, dialog, komentar penonton — memakai karakter &amp; properti film ini. Hasilnya muncul di kotak <b>Impor</b> di bawah; <b>belum disimpan</b> sampai Anda menekan "Terapkan susunan".</p>
        <?php if (!$geminiReady): ?>
            <p class="text-sm text-amber-300">Kunci Gemini belum diisi di server, jadi Asisten belum bisa dipakai. Buka <a class="underline" href="<?= url('/api-connections') ?>">Koneksi API</a>.</p>
        <?php else: ?>
        <form method="post" action="<?= url($base . '/scenes/assistant') ?>" class="space-y-3" data-loading="Asisten sedang menyusun adegan… (±30–90 detik)">
            <?= csrf_field() ?>
            <div class="grid gap-2 sm:grid-cols-3">
                <?php foreach (\App\Services\FilmAssistant::MODES as $k => $label): ?>
                    <label class="flex items-center gap-2 text-sm text-slate-200 rounded-lg border border-white/10 px-3 py-2">
                        <input type="radio" name="mode" value="<?= $k ?>" <?= $mode === $k ? 'checked' : '' ?>> <?= e($label) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="block text-sm text-slate-300">Nomor adegan (untuk "Perbaiki", mis. <code>14, 15</code>)
                <input class="input mt-1" name="numbers" value="<?= e($ask['numbers'] ?? '') ?>" placeholder="14, 15">
            </label>
            <label class="block text-sm text-slate-300">Ide / keluhan Anda
                <textarea class="input mt-1 min-h-32" name="request" required placeholder="Contoh: ikannya ada dua, harusnya cuma satu. / Mikwo masak pindang, gosong, terus kucing yang makan. / Tambah adegan Mikwo pamit naik perahu."><?= e($ask['request'] ?? '') ?></textarea>
            </label>
            <p class="text-[11px] text-slate-500">Tips: kalimat dialog yang Anda tulis dalam tanda kutip dipakai apa adanya.</p>
            <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="agree" value="1" required class="mt-0.5"><span>Saya setuju memakai Gemini (teks) — perkiraan paling banyak <b>Rp <?= number_format($estimate, 0, ',', '.') ?></b> per permintaan. Tidak ada gambar/video yang dibuat.</span></label>
            <button class="btn btn-primary">🤖 Minta Asisten menyusun</button>
        </form>
        <?php endif; ?>
    </section>

    <section class="card p-5 space-y-3" id="impor">
        <h2 class="section-title">📥 Impor susunan adegan (JSON)</h2>
        <?php if (($notes ?? '') !== ''): ?>
            <div class="rounded-lg border border-sky-500/30 bg-sky-500/10 p-3 text-sm text-sky-100">💡 <?= e($notes) ?></div>
        <?php endif; ?>
        <p class="text-xs text-slate-400">Menyusun ulang banyak adegan sekaligus. Adegan yang disebut nomornya dibuka (status <b>Perlu revisi</b>), isinya diganti, aset dicentang sesuai nama, dan prompt disusun ulang. Item dengan <code>"new": true</code> ditambahkan di akhir. Setiap adegan disimpan salinan versi sebelumnya; gambar & video lama tetap di galeri. Tidak ada biaya AI.</p>
        <p class="text-[11px] text-slate-500">Nama aset yang dikenali: <?= e(implode(', ', $names)) ?></p>
        <form method="post" action="<?= url($base . '/scenes/import') ?>" class="space-y-3">
            <?= csrf_field() ?>
            <textarea class="input min-h-80 font-mono text-xs" name="json" required placeholder='{"scenes":[{"scene":1,"title":"…","heading":"Garang Rumah Rakit — Sore Hari","duration":8,"location":"Rumah Rakit Biru Mikwo (Muara Medak)","assets":["MIKWO","HP merah marun"],"visual":"…","action":"…","camera":"…","sound":"…","dialogue":"MIKWO (ceria): \"…\"","comment_user":"","comment_text":""}]}'><?= e($prefill ?? '') ?></textarea>
            <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="agree" value="1" required class="mt-0.5"><span>Saya paham adegan yang disebut akan dibuka &amp; isinya diganti (versi lama tersimpan di riwayat).</span></label>
            <button class="btn btn-primary">Terapkan susunan</button>
        </form>
    </section>
</div>
