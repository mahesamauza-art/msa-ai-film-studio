<?php
$base = '/projects/' . $p['uuid'];
$label = ['video' => ['🎬 Video', 'badge-emerald'], 'image' => ['🖼️ Gambar diam', 'badge-amber'], 'none' => ['⬛ Kosong (layar hitam)', 'badge-rose']];
$totalSec = array_sum(array_map(fn($x) => $x['seconds'], $plan));
$nVideo = count(array_filter($plan, fn($x) => $x['type'] === 'video'));
$busy = array_filter($renders, fn($r) => in_array($r['status'], ['queued', 'running'], true));
?>
<div class="space-y-5 max-w-4xl">
    <div class="flex flex-wrap items-center gap-3 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <a href="<?= url($base . '/storyboard') ?>" class="text-slate-400 hover:text-white">Storyboard</a>
    </div>

    <section class="card p-5 sm:p-6 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-white">Gabungkan film</h2>
            <p class="text-sm text-slate-400"><?= count($plan) ?> adegan · ±<?= (int) $totalSec ?> dtk · <?= $nVideo ?> sudah video · output <?= (int) $size[0] ?>×<?= (int) $size[1] ?> (<?= e($p['aspect_ratio']) ?>) · gratis (FFmpeg di server)</p>
        </div>
        <ol class="space-y-2">
            <?php foreach ($plan as $x): $s = $x['scene']; ?>
                <li class="flex items-center gap-3 rounded-xl bg-ink-850 p-2">
                    <span class="grid place-items-center w-7 h-7 rounded-full bg-black/60 text-xs font-bold text-white"><?= (int) $s['scene_number'] ?></span>
                    <?php if ($s['image_id']): ?><img src="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id']) ?>" class="w-9 h-12 object-cover rounded" alt="" loading="lazy"><?php endif; ?>
                    <div class="flex-1 min-w-0">
                        <span class="badge <?= $label[$x['type']][1] ?>"><?= $label[$x['type']][0] ?></span>
                        <span class="text-xs text-slate-500"><?= (int) $x['seconds'] ?> dtk · <?= count($s['dlg']) ?> dialog · <?= (int) ($voiceCount[$s['id']] ?? 0) ?> bersuara</span>
                    </div>
                    <a class="text-xs text-accent-400" href="<?= url($base . '/scenes/' . $s['id']) ?>">buka</a>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if (!$ffmpeg): ?>
            <p class="text-sm text-rose-300">FFmpeg tidak terdeteksi di server.</p>
        <?php elseif ($busy): ?>
            <p class="text-sm text-amber-200">Render sedang berjalan — tunggu sampai selesai.</p>
        <?php else: ?>
            <form method="post" action="<?= url($base . '/editor/render') ?>" class="space-y-3 border-t border-white/5 pt-4" data-loading="Memulai render…">
                <?= csrf_field() ?>
                <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="subtitles" value="1" checked class="mt-0.5"> <span>Subtitle dari dialog naskah (persis tulisan Anda) — ditempel di video, juga tersedia file .srt</span></label>
                <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="music" value="1" <?= $music ? 'checked' : 'disabled' ?> class="mt-0.5"> <span>Musik latar <?= $music ? '(' . e($music['label']) . ', ' . (int) $music['volume'] . '%)' : '— belum ada, unggah di <a class="text-accent-400" href="' . url($base . '/sound') . '">Sound Studio</a>' ?></span></label>
                <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="skip_empty" value="1" class="mt-0.5"> <span>Lewati adegan yang belum punya gambar/video (jika tidak dicentang: layar hitam)</span></label>
                <button class="btn btn-primary w-full justify-center">🎞️ Render film sekarang</button>
                <p class="text-[11px] text-slate-500">Adegan tanpa video memakai gambar adegan sebagai gambar diam. Suara dialog dari <a class="text-accent-400" href="<?= url($base . '/voice') ?>">Voice Studio</a> dan SFX dari Sound Studio ikut dicampur; subtitle mengikuti waktu suara. Jika suara lebih panjang dari video, frame terakhir ditahan.</p>
            </form>
        <?php endif; ?>
    </section>

    <section class="card p-5 sm:p-6 space-y-3">
        <h3 class="section-title">Hasil render</h3>
        <?php if (!$renders): ?><p class="text-sm text-slate-500">Belum ada render.</p><?php endif; ?>
        <?php foreach ($renders as $r): ?>
            <div class="rounded-xl bg-ink-850 p-3 space-y-2">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-white font-medium">Render #<?= (int) $r['id'] ?></span>
                    <span class="text-xs text-slate-500"><?= e(time_ago($r['created_at'])) ?></span>
                    <?php if (in_array($r['status'], ['queued', 'running'], true)): ?>
                        <span class="flex items-center gap-1.5 text-xs text-amber-200" data-job-poll="<?= url($base . '/editor/renders/' . $r['id']) ?>"><span class="spinner !h-3 !w-3 !border-2"></span><span data-job-status><?= e($r['progress'] ?: $r['status']) ?></span></span>
                    <?php elseif ($r['status'] === 'failed'): ?>
                        <span class="badge badge-rose">Gagal</span>
                    <?php else: ?>
                        <span class="badge badge-emerald">Selesai</span>
                        <span class="text-xs text-slate-500"><?= number_format((float) $r['duration_sec'], 1) ?> dtk · <?= number_format(((int) $r['size_bytes']) / 1048576, 1) ?> MB</span>
                    <?php endif; ?>
                </div>
                <?php if ($r['status'] === 'failed' && $r['error']): ?><p class="text-xs text-rose-300 break-words"><?= e(mb_substr($r['error'], 0, 400)) ?></p><?php endif; ?>
                <?php if ($r['status'] === 'done'): ?>
                    <video controls playsinline preload="metadata" class="w-full max-w-xs rounded-xl bg-black" src="<?= url('/media/render/' . $r['id']) ?>"></video>
                    <div class="flex flex-wrap gap-2">
                        <a class="btn btn-primary text-sm" href="<?= url('/media/render/' . $r['id'] . '?dl=1') ?>">⬇️ Unduh MP4</a>
                        <?php if ($r['srt_path']): ?><a class="btn btn-secondary text-sm" href="<?= url('/media/render/' . $r['id'] . '?srt=1') ?>">Unduh subtitle .srt</a><?php endif; ?>
                        <a class="btn btn-ghost text-sm" href="<?= url($base . '/export') ?>">📦 Export Studio</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>
</div>
