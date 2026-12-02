<?php
use App\Core\View;

$base = '/projects/' . $p['uuid'];
$ratioCls = ['9:16' => 'aspect-[9/16]', '16:9' => 'aspect-video', '1:1' => 'aspect-square'][$p['aspect_ratio']] ?? 'aspect-video';
?>
<div class="max-w-6xl">
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <span class="flex-1"></span>
        <a href="<?= url($base . '/scenes') ?>" class="tab">Scene Manager</a>
        <span class="tab tab-active">Storyboard</span>
    </div>

    <?php View::partial('scene_header', compact('p', 'scenes', 'counts', 'script', 'total')); ?>

    <?php if ($scenes): ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
            <?php foreach ($scenes as $s): ?>
                <a href="<?= url($base . '/scenes/' . $s['id']) ?>" class="card card-hover overflow-hidden flex flex-col">
                    <div class="relative <?= $ratioCls ?> bg-gradient-to-br from-ink-800 to-ink-900">
                        <?php if ($s['image_id']): ?>
                            <img src="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id']) ?>" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                        <?php else: ?>
                            <div class="absolute inset-0 grid place-items-center text-slate-600 text-xs p-3 text-center">Belum ada gambar</div>
                        <?php endif; ?>
                        <?php if ($j = ($aiJobs[$s['id']] ?? null)): ?>
                            <div class="absolute inset-x-0 bottom-0 bg-black/75 text-[11px] text-amber-200 px-2 py-1.5 flex items-center gap-1.5" data-job-poll="<?= url($base . '/ai/jobs/' . $j['id']) ?>">
                                <span class="spinner !h-3 !w-3 !border-2"></span>
                                <span><?= $j['kind'] === 'video' ? 'Video' : 'Gambar' ?> dibuat <?= $j['provider'] === 'gemini' ? 'Gemini' : 'AIport' ?> · <span data-job-status>menunggu</span> · <?= e(time_ago($j['created_at'])) ?></span>
                            </div>
                        <?php endif; ?>
                        <span class="absolute top-2 left-2 grid place-items-center w-7 h-7 rounded-full bg-black/70 text-white text-xs font-bold"><?= (int) $s['scene_number'] ?></span>
                        <span class="absolute top-2 right-2 badge bg-black/70 text-slate-200"><?= (int) $s['duration_sec'] ?> dtk</span>
                    </div>
                    <div class="p-3 flex flex-col gap-1.5">
                        <div class="rounded-md bg-black/0"><?php View::partial('scene_badge', ['status' => $s['status']]); ?></div>
                        <div class="text-xs text-slate-300 line-clamp-3"><?= e($s['title']) ?></div>
                        <?php if ($s['dlg']): ?>
                            <div class="text-[11px] text-accent-300 line-clamp-2">💬 <?= e($s['dlg'][0]['speaker'] . ': ' . $s['dlg'][0]['line']) ?></div>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
