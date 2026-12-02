<div class="max-w-3xl">
    <p class="text-sm text-slate-400 mb-4">Pilih proyek untuk dibuka di <?= e($title) ?>.</p>
    <div class="grid sm:grid-cols-2 gap-3">
        <?php foreach ($projects as $p): ?>
            <a href="<?= url('/projects/' . $p['uuid'] . '/' . $mode) ?>" class="card card-hover p-4">
                <div class="font-semibold text-white"><?= e($p['title']) ?></div>
                <div class="text-xs text-slate-500"><?= (int) $p['scene_count'] ?> adegan · <?= e($p['aspect_ratio']) ?></div>
            </a>
        <?php endforeach; ?>
        <?php if (!$projects): ?><div class="card p-8 text-center text-slate-400">Belum ada proyek.</div><?php endif; ?>
    </div>
</div>
