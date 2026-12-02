<?php
use App\Core\Catalog;
use App\Core\View;
use App\Models\Project;

$pct = Project::progress($p);
?>
<a href="<?= url('/projects/' . $p['uuid']) ?>" class="card card-hover group overflow-hidden flex flex-col">
    <div class="relative aspect-video bg-gradient-to-br from-ink-800 to-ink-900 overflow-hidden">
        <?php if ($p['cover_path']): ?>
            <img src="<?= url('/media/' . $p['uuid'] . '/cover') ?>" alt="" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" loading="lazy">
        <?php else: ?>
            <div class="absolute inset-0 flex items-center justify-center text-slate-700">
                <?= icon('M4 5h16v14H4zM8 5v14M16 5v14M4 9h4M4 15h4M16 9h4M16 15h4', 'w-12 h-12') ?>
            </div>
        <?php endif; ?>
        <div class="absolute top-2 left-2 rounded-md bg-black/60 backdrop-blur-sm"><?php View::partial('status_badge', ['status' => $p['status']]); ?></div>
        <div class="absolute top-2 right-2 badge bg-black/60 text-slate-200"><?= e($p['aspect_ratio']) ?></div>
    </div>
    <div class="p-4 flex-1 flex flex-col gap-2">
        <div class="font-semibold text-white truncate group-hover:text-accent-300 transition-colors"><?= e($p['title']) ?></div>
        <div class="text-xs text-slate-400"><?= e(Catalog::FILM_TYPES[$p['film_type']] ?? $p['film_type']) ?> · <?= e(human_duration((int) $p['target_duration_sec'])) ?></div>
        <?php if ($p['logline']): ?><p class="text-xs text-slate-500 line-clamp-2"><?= e($p['logline']) ?></p><?php endif; ?>
        <div class="mt-auto pt-2">
            <div class="flex justify-between text-[11px] text-slate-500 mb-1">
                <span>Langkah <?= (int) $p['current_step'] ?>/12 · <?= e(Catalog::STEPS[(int) $p['current_step']][0] ?? '') ?></span>
                <span><?= $pct ?>%</span>
            </div>
            <div class="progress"><div class="progress-bar" data-w="<?= $pct ?>"></div></div>
        </div>
    </div>
</a>
