<div class="max-w-3xl">
    <p class="text-sm text-slate-400 mb-4">Pilih proyek untuk membuka <?= e($title) ?>.</p>
    <?php if (!$projects): ?>
        <div class="card p-10 text-center text-slate-400">Belum ada proyek. <a class="text-accent-400" href="<?= url('/projects/create') ?>">Buat film baru</a></div>
    <?php endif; ?>
    <div class="grid sm:grid-cols-2 gap-3">
        <?php foreach ($projects as $p): ?>
            <a href="<?= url('/projects/' . $p['uuid'] . '/' . ($mode === 'scenes' ? 'scenes' : 'storyboard')) ?>" class="card card-hover p-4">
                <div class="font-semibold text-white"><?= e($p['title']) ?></div>
                <div class="text-xs text-slate-500"><?= (int) $p['scene_count'] ?> adegan · <?= e($p['aspect_ratio']) ?></div>
            </a>
        <?php endforeach; ?>
    </div>
</div>
