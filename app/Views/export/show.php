<?php $base = '/projects/' . $p['uuid']; $busy = array_filter($exports, fn($r) => in_array($r['status'], ['queued', 'running'], true)); ?>
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <a href="<?= url($base . '/editor') ?>" class="text-slate-400 hover:text-white">Film Editor</a>
    </div>
    <section class="card p-5 sm:p-6 space-y-3">
        <h2 class="text-lg font-semibold text-white">📦 Ekspor untuk platform</h2>
        <?php if (!$films): ?>
            <p class="text-sm text-slate-400">Belum ada film yang selesai dirender. Render dulu di <a class="text-accent-400" href="<?= url($base . '/editor') ?>">Film Editor</a>.</p>
        <?php elseif ($busy): ?>
            <p class="text-sm text-amber-200">Ekspor sedang berjalan — tunggu sampai selesai.</p>
        <?php else: ?>
            <form method="post" action="<?= url($base . '/export') ?>" class="space-y-3" data-loading="Memulai ekspor…">
                <?= csrf_field() ?>
                <div>
                    <label class="label">Sumber</label>
                    <select class="input" name="source"><?php foreach ($films as $f): ?><option value="<?= (int) $f['id'] ?>">Render #<?= (int) $f['id'] ?> · <?= number_format((float) $f['duration_sec'], 1) ?> dtk · <?= e(time_ago($f['created_at'])) ?></option><?php endforeach; ?></select>
                </div>
                <div class="space-y-2">
                    <label class="label">Preset</label>
                    <?php foreach (\App\Services\FilmRenderer::PRESETS as $k => [$label]): ?>
                        <label class="flex items-center gap-2 text-sm text-slate-200"><input type="radio" name="preset" value="<?= e($k) ?>" <?= $k === 'tiktok' ? 'checked' : '' ?>> <?= e($label) ?></label>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-primary w-full justify-center">Ekspor sekarang</button>
                <p class="text-[11px] text-slate-500">Gratis (FFmpeg di server). Rasio berbeda memakai latar blur agar gambar tidak terpotong.</p>
            </form>
        <?php endif; ?>
    </section>
    <section class="card p-5 sm:p-6 space-y-3">
        <h3 class="section-title">Riwayat ekspor</h3>
        <?php if (!$exports): ?><p class="text-sm text-slate-500">Belum ada ekspor.</p><?php endif; ?>
        <?php foreach ($exports as $r): $o = json_decode((string) $r['options'], true) ?: []; $isAudio = ($o['preset'] ?? '') === 'audio'; ?>
            <div class="rounded-xl bg-ink-850 p-3 space-y-2">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-white font-medium"><?= e(\App\Services\FilmRenderer::PRESETS[$o['preset'] ?? '']['0'] ?? 'Ekspor') ?></span>
                    <span class="text-xs text-slate-500">dari render #<?= (int) ($o['source'] ?? 0) ?> · <?= e(time_ago($r['created_at'])) ?></span>
                    <?php if (in_array($r['status'], ['queued', 'running'], true)): ?>
                        <span class="flex items-center gap-1.5 text-xs text-amber-200" data-job-poll="<?= url($base . '/editor/renders/' . $r['id']) ?>"><span class="spinner !h-3 !w-3 !border-2"></span><span data-job-status><?= e($r['progress'] ?: $r['status']) ?></span></span>
                    <?php elseif ($r['status'] === 'failed'): ?>
                        <span class="badge badge-rose">Gagal</span>
                    <?php else: ?>
                        <span class="badge badge-emerald">Selesai</span><span class="text-xs text-slate-500"><?= number_format(((int) $r['size_bytes']) / 1048576, 1) ?> MB</span>
                    <?php endif; ?>
                </div>
                <?php if ($r['status'] === 'failed' && $r['error']): ?><p class="text-xs text-rose-300 break-words"><?= e(mb_substr($r['error'], 0, 400)) ?></p><?php endif; ?>
                <?php if ($r['status'] === 'done'): ?>
                    <?php if ($isAudio): ?><audio controls preload="none" class="w-full max-w-xs" src="<?= url('/media/render/' . $r['id']) ?>"></audio>
                    <?php else: ?><video controls playsinline preload="metadata" class="w-full max-w-xs rounded-xl bg-black" src="<?= url('/media/render/' . $r['id']) ?>"></video><?php endif; ?>
                    <a class="btn btn-primary text-sm" href="<?= url('/media/render/' . $r['id'] . '?dl=1') ?>">⬇️ Unduh <?= $isAudio ? 'MP3' : 'MP4' ?></a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
</div>
