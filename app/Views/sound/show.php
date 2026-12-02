<?php $base = '/projects/' . $p['uuid']; ?>
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <a href="<?= url($base . '/voice') ?>" class="text-slate-400 hover:text-white">Voice Studio</a>
        <a href="<?= url($base . '/editor') ?>" class="text-slate-400 hover:text-white">Film Editor</a>
    </div>

    <section class="card p-5 sm:p-6 space-y-3">
        <h2 class="text-lg font-semibold text-white">🎵 Musik latar (seluruh film)</h2>
        <?php if ($music): ?>
            <div class="rounded-xl bg-ink-850 p-3 flex flex-wrap items-center gap-3">
                <span class="text-sm text-slate-200 break-all"><?= e($music['label']) ?></span>
                <audio controls preload="none" class="h-8 max-w-[16rem]" src="<?= url('/media/track/' . $music['id']) ?>"></audio>
                <form method="post" action="<?= url($base . '/sound/' . $music['id'] . '/remove') ?>" data-confirm="Lepas musik ini dari film? (file tetap tersimpan)"><?= csrf_field() ?><button class="btn btn-ghost text-xs">Lepas</button></form>
            </div>
        <?php else: ?>
            <p class="text-sm text-slate-400">Belum ada musik. Film tetap bisa dirender tanpa musik.</p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= url($base . '/sound/music') ?>" class="flex flex-wrap items-end gap-2" data-loading="Mengunggah musik…">
            <?= csrf_field() ?>
            <input type="file" name="audio" accept="audio/*" required class="text-xs text-slate-400">
            <div><label class="label">Volume %</label><input class="input w-20" type="number" min="0" max="100" name="volume" value="25"></div>
            <button class="btn btn-secondary text-sm"><?= $music ? 'Ganti musik' : 'Unggah musik' ?></button>
        </form>
        <p class="text-[11px] text-slate-500">Musik diulang bila lebih pendek dari film, dan memudar di 2 detik terakhir. Gunakan musik milik sendiri / bebas lisensi (mis. YouTube Audio Library).</p>
    </section>

    <form method="post" action="<?= url($base . '/sound/volumes') ?>" class="card p-5 sm:p-6 space-y-3" id="volumes">
        <?= csrf_field() ?>
        <h2 class="text-lg font-semibold text-white">🔊 Volume & efek suara per adegan</h2>
        <?php if ($music): ?>
            <div class="flex items-center gap-2 text-sm"><span class="text-slate-300 w-40">Musik latar</span><input class="input w-20" type="number" min="0" max="100" name="music_volume" value="<?= (int) $music['volume'] ?>"> %</div>
        <?php endif; ?>
        <?php foreach ($scenes as $s): ?>
            <div class="rounded-xl bg-ink-850 p-3 space-y-2" id="s<?= (int) $s['id'] ?>">
                <div class="text-sm font-medium text-white">Adegan <?= (int) $s['scene_number'] ?> <span class="text-slate-500 font-normal">· <?= e($s['heading'] ?: $s['title']) ?></span></div>
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-300">
                    <label class="flex items-center gap-1">Suara asli video <input class="input w-16 !py-1" type="number" min="0" max="100" name="video_volume[<?= (int) $s['id'] ?>]" value="<?= (int) $s['video_volume'] ?>"> %</label>
                    <?php if ($s['sfx']): ?>
                        <label class="flex items-center gap-1">SFX <input class="input w-16 !py-1" type="number" min="0" max="100" name="sfx_volume[<?= (int) $s['id'] ?>]" value="<?= (int) $s['sfx']['volume'] ?>"> %</label>
                        <audio controls preload="none" class="h-8 max-w-[12rem]" src="<?= url('/media/track/' . $s['sfx']['id']) ?>"></audio>
                        <span class="break-all text-slate-500"><?= e($s['sfx']['label']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <button class="btn btn-primary text-sm">Simpan semua volume</button>
    </form>

    <section class="card p-5 sm:p-6 space-y-3">
        <h2 class="text-lg font-semibold text-white">🔔 Unggah efek suara (SFX) per adegan</h2>
        <p class="text-[11px] text-slate-500">Mis. suara jangkrik, air sungai, senter diketuk. Diputar dari awal adegan. Maks <?= (int) $maxMb ?> MB.</p>
        <?php foreach ($scenes as $s): ?>
            <form method="post" enctype="multipart/form-data" action="<?= url($base . '/sound/sfx/' . $s['id']) ?>" class="flex flex-wrap items-center gap-2 text-xs" data-loading="Mengunggah…">
                <?= csrf_field() ?>
                <span class="text-slate-300 w-20">Adegan <?= (int) $s['scene_number'] ?></span>
                <input type="file" name="audio" accept="audio/*" required class="text-slate-400 max-w-[12rem]">
                <input type="hidden" name="volume" value="60">
                <button class="btn btn-ghost text-xs"><?= $s['sfx'] ? 'Ganti SFX' : 'Unggah SFX' ?></button>
            </form>
        <?php endforeach; ?>
    </section>
</div>
