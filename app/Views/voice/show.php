<?php
$base = '/projects/' . $p['uuid'];
$done = count(array_filter($lines, fn($l) => $l['fresh']));
?>
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <a href="<?= url($base . '/sound') ?>" class="text-slate-400 hover:text-white">Sound Studio</a>
        <a href="<?= url($base . '/editor') ?>" class="text-slate-400 hover:text-white">Film Editor</a>
    </div>

    <?php if (\App\Controllers\VoiceController::importPackDir($p['uuid'])): ?>
    <section class="card p-5 sm:p-6 space-y-3 border border-emerald-500/30">
        <h2 class="text-lg font-semibold text-white">📦 Paket suara & SFX siap pakai</h2>
        <p class="text-sm text-slate-400">Suara Mikwo yang sudah disesuaikan (logat, nada) dan efek suara tiap adegan sudah disiapkan. Satu ketuk untuk memasang semuanya. Suara asli video dimatikan supaya yang terdengar suara Mikwo ini. Tanpa biaya.</p>
        <form method="post" action="<?= url($base . '/voice/import-pack') ?>" onsubmit="return confirm('Pasang paket suara & SFX ke semua adegan?')">
            <?= csrf_field() ?>
            <button class="btn btn-primary">📥 Pasang paket suara & SFX</button>
        </form>
    </section>
    <?php endif; ?>

    <section class="card p-5 sm:p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold text-white">1. Suara tiap karakter</h2>
                <p class="text-sm text-slate-400">Pilih suara ElevenLabs untuk setiap tokoh. Atau lewati dan unggah rekaman suara sendiri per baris di bawah.</p>
            </div>
            <?php if ($configured): ?>
                <form method="post" action="<?= url($base . '/voice/refresh') ?>"><?= csrf_field() ?><button class="btn btn-ghost text-xs">↻ Muat ulang daftar suara</button></form>
            <?php endif; ?>
        </div>
        <?php if (!$configured): ?>
            <p class="text-sm text-amber-200">ElevenLabs belum diisi. Jalankan di Termius: <code>php bin/set-key.php elevenlabs</code> — atau pakai rekaman sendiri.</p>
        <?php elseif ($voiceError): ?>
            <p class="text-sm text-rose-300"><?= e($voiceError) ?></p>
        <?php endif; ?>
        <?php if ($quota && $quota['limit'] > 0): ?>
            <p class="text-xs text-slate-400">Kuota ElevenLabs bulan ini: <b class="text-white"><?= number_format($quota['limit'] - $quota['used'], 0, ',', '.') ?></b> karakter tersisa dari <?= number_format($quota['limit'], 0, ',', '.') ?>.</p>
        <?php endif; ?>
        <?php if (!$characters): ?>
            <p class="text-sm text-slate-400">Belum ada karakter di proyek ini.</p>
        <?php else: ?>
            <form method="post" action="<?= url($base . '/voice/assign') ?>" class="space-y-3">
                <?= csrf_field() ?>
                <?php foreach ($characters as $a): $cur = \App\Services\AudioLibrary::voiceForAsset((int) $a['id']); ?>
                    <div class="grid sm:grid-cols-[10rem_1fr] gap-2 items-center">
                        <div class="font-medium text-white"><?= e($a['name']) ?></div>
                        <select class="input" name="voice[<?= (int) $a['id'] ?>]" <?= $voices ? '' : 'disabled' ?>>
                            <option value="">— Belum dipilih / pakai rekaman sendiri —</option>
                            <?php foreach ($voices as $v): ?><option value="<?= e($v['id']) ?>" <?= $cur && $cur['id'] === $v['id'] ? 'selected' : '' ?>><?= e($v['name']) ?><?= $v['desc'] ? ' — ' . e($v['desc']) : '' ?></option><?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
                <?php if ($voices): ?><button class="btn btn-primary text-sm">Simpan suara karakter</button><?php endif; ?>
            </form>
            <?php if ($voices): ?>
                <details class="text-xs text-slate-400"><summary class="cursor-pointer">Dengarkan contoh suara</summary>
                    <div class="mt-2 grid sm:grid-cols-2 gap-2 max-h-80 overflow-y-auto">
                        <?php foreach ($voices as $v): if (!$v['preview']) continue; ?>
                            <div class="rounded-lg bg-ink-850 p-2"><div class="text-slate-200"><?= e($v['name']) ?> <span class="text-slate-500"><?= e($v['desc']) ?></span></div><audio controls preload="none" class="w-full h-8" src="<?= e($v['preview']) ?>"></audio></div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="card p-5 sm:p-6 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-white">2. Suara per baris dialog</h2>
            <p class="text-sm text-slate-400"><?= $done ?>/<?= count($lines) ?> baris sudah bersuara. Teks dikirim persis seperti naskah. Bila dialog di naskah diubah, suaranya otomatis ditandai "perlu dibuat ulang".</p>
        </div>
        <?php if ($configured && $missingChars > 0): ?>
            <form method="post" action="<?= url($base . '/voice/generate-all') ?>" class="rounded-xl bg-ink-850 p-3 space-y-2" data-loading="Membuat suara… (bisa 1–3 menit)">
                <?= csrf_field() ?>
                <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="agree" value="1" required class="mt-0.5">
                    <span>Buat semua baris yang belum bersuara dengan ElevenLabs — memakai sekitar <b><?= number_format($missingChars, 0, ',', '.') ?></b> karakter dari kuota Anda.</span></label>
                <button class="btn btn-primary text-sm">🎙️ Buat semua suara</button>
            </form>
        <?php endif; ?>
        <?php $lastScene = null; foreach ($lines as $l): $s = $l['scene']; ?>
            <?php if ($lastScene !== $s['id']): $lastScene = $s['id']; ?>
                <h3 class="text-sm font-semibold text-slate-300 pt-2">Adegan <?= (int) $s['scene_number'] ?> <span class="text-slate-500 font-normal">· <?= e($s['heading'] ?: $s['title']) ?></span></h3>
            <?php endif; ?>
            <div class="rounded-xl bg-ink-850 p-3 space-y-2" id="l<?= (int) $s['id'] ?>_<?= (int) $l['index'] ?>">
                <div class="text-sm"><b class="text-accent-300"><?= e($l['speaker']) ?></b><?= $l['emotion'] !== '' ? ' <span class="text-slate-500">(' . e($l['emotion']) . ')</span>' : '' ?>: <span class="text-slate-100">"<?= e($l['text']) ?>"</span></div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <?php if ($l['rec'] && $l['fresh']): ?>
                        <span class="badge badge-emerald"><?= $l['rec']['source'] === 'upload' ? 'Rekaman sendiri' : 'ElevenLabs' ?> · <?= number_format((float) $l['rec']['duration_sec'], 1) ?> dtk</span>
                        <audio controls preload="none" class="h-8 max-w-[16rem]" src="<?= url('/media/voice/' . $l['rec']['id']) ?>"></audio>
                    <?php elseif ($l['rec']): ?>
                        <span class="badge badge-amber">Teks berubah — perlu dibuat ulang</span>
                    <?php else: ?>
                        <span class="badge">Belum bersuara</span>
                    <?php endif; ?>
                    <span class="text-slate-500"><?= $l['voice'] ? 'Suara: ' . e($l['voice']['name']) : ($l['asset'] ? 'Suara karakter belum dipilih' : 'Tokoh "' . e($l['speaker']) . '" tidak ada di daftar karakter proyek') ?></span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <?php if ($l['voice'] && $configured): ?>
                        <form method="post" action="<?= url($base . '/voice/' . $s['id'] . '/' . $l['index'] . '/generate') ?>" data-loading="Membuat suara…"><?= csrf_field() ?><button class="btn btn-secondary text-xs">🎙️ <?= $l['rec'] ? 'Buat ulang' : 'Buat' ?> (<?= mb_strlen($l['text']) ?> karakter)</button></form>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data" action="<?= url($base . '/voice/' . $s['id'] . '/' . $l['index'] . '/upload') ?>" class="flex flex-wrap items-center gap-2" data-loading="Mengunggah…">
                        <?= csrf_field() ?>
                        <input type="file" name="audio" accept="audio/*" required class="text-xs text-slate-400 max-w-[12rem]">
                        <button class="btn btn-ghost text-xs">⬆️ Unggah rekaman</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$lines): ?><p class="text-sm text-slate-500">Belum ada dialog di adegan.</p><?php endif; ?>
        <p class="text-[11px] text-slate-500">Rekaman: mp3, m4a, wav, ogg, aac (maks <?= (int) $maxMb ?> MB). Bisa rekam langsung dari HP lalu unggah. Rekaman lama tidak dihapus — diarsipkan.</p>
    </section>
</div>
