<?php $base = '/projects/' . $p['uuid']; $withVideo = count(array_filter($scenes, fn($s) => $s['video_path'])); ?>
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <a href="<?= url($base . '/storyboard') ?>" class="text-slate-400 hover:text-white">Storyboard</a>
        <a href="<?= url($base . '/editor') ?>" class="text-slate-400 hover:text-white">Film Editor</a>
    </div>
    <section class="card p-5 sm:p-6 space-y-3">
        <h2 class="text-lg font-semibold text-white">Buat video di Google Flow (pakai kredit langganan Anda)</h2>
        <ol class="text-sm text-slate-300 list-decimal pl-5 space-y-1">
            <li>Ketuk <b>Unduh gambar</b> adegan → simpan di HP.</li>
            <li>Ketuk <b>Salin prompt</b>, lalu <b>Buka Google Flow</b>.</li>
            <li>Di Flow pilih <b>Frames to Video</b>, masukkan gambar sebagai frame awal, tempel prompt, buat video.</li>
            <li>Unduh videonya dari Flow, kembali ke sini, ketuk <b>Unggah video</b> di adegan yang sama.</li>
        </ol>
        <div class="flex flex-wrap items-center gap-3">
            <a href="https://labs.google/fx/tools/flow" target="_blank" rel="noopener noreferrer" class="btn btn-primary text-sm">Buka Google Flow ↗</a>
            <span class="text-xs text-slate-500"><?= $withVideo ?>/<?= count($scenes) ?> adegan sudah punya video</span>
        </div>
        <p class="text-[11px] text-slate-500">Aplikasi tidak memakai API tidak resmi Flow — semua dibuat oleh Anda di akun Flow sendiri.</p>
    </section>

    <?php foreach ($scenes as $s): ?>
        <section class="card p-4 sm:p-5 space-y-3" id="s<?= (int) $s['id'] ?>">
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold text-white">Adegan <?= (int) $s['scene_number'] ?></h3>
                <span class="text-xs text-slate-500"><?= (int) $s['duration_sec'] ?> dtk · <?= e($s['heading'] ?: $s['title']) ?></span>
                <?php if ($s['video_path']): ?><span class="badge badge-emerald">Sudah ada video</span><?php endif; ?>
            </div>
            <div class="flex gap-3">
                <?php if ($s['image_id']): ?>
                    <img src="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id']) ?>" class="w-20 h-28 object-cover rounded-lg" alt="" loading="lazy">
                <?php else: ?>
                    <div class="w-20 h-28 rounded-lg bg-ink-850 grid place-items-center text-[10px] text-slate-500 text-center p-1">Belum ada gambar</div>
                <?php endif; ?>
                <div class="flex-1 min-w-0 space-y-2">
                    <div class="flex flex-wrap gap-2">
                        <?php if ($s['image_id']): ?><a class="btn btn-secondary text-xs" href="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id'] . '?dl=1') ?>">⬇️ Unduh gambar</a><?php endif; ?>
                        <button type="button" class="btn btn-secondary text-xs" data-copy="#fp<?= (int) $s['id'] ?>">📋 Salin prompt</button>
                    </div>
                    <details class="text-xs"><summary class="cursor-pointer text-slate-400">Lihat prompt</summary><div id="fp<?= (int) $s['id'] ?>" class="script-text text-xs mt-2"><?= e($s['flow_prompt']) ?></div></details>
                </div>
            </div>
            <?php if ($s['video_path']): ?>
                <video controls playsinline preload="metadata" class="w-full max-w-[12rem] rounded-xl bg-black" src="<?= url('/media/scene-video/' . $s['id']) ?>"></video>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" action="<?= url($base . '/flow/' . $s['id'] . '/upload') ?>" class="flex flex-wrap items-center gap-2" data-loading="Mengunggah video… (jangan tutup halaman)">
                <?= csrf_field() ?>
                <input type="file" name="video" accept="video/mp4,video/quicktime,video/webm" required class="text-xs text-slate-400 max-w-[14rem]">
                <button class="btn btn-primary text-xs">⬆️ <?= $s['video_path'] ? 'Ganti video' : 'Unggah video' ?></button>
            </form>
        </section>
    <?php endforeach; ?>
    <p class="text-[11px] text-slate-500">Video: mp4 / mov / webm, maks <?= (int) $maxMb ?> MB. Video lama tidak dihapus (tersimpan di riwayat adegan).</p>
</div>
