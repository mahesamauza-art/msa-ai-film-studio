<?php
use App\Core\View;

$base = '/projects/' . $p['uuid'];
?>
<div class="max-w-5xl">
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <a href="<?= url($base) ?>" class="text-slate-400 hover:text-white">← Proyek</a>
        <span class="flex-1"></span>
        <span class="tab tab-active">Scene Manager</span>
        <a href="<?= url($base . '/storyboard') ?>" class="tab">Storyboard</a>
    </div>

    <?php View::partial('scene_header', compact('p', 'scenes', 'counts', 'script', 'total')); ?>

    <div class="space-y-3">
        <?php foreach ($scenes as $s): ?>
            <div class="card p-4 flex gap-3">
                <a href="<?= url($base . '/scenes/' . $s['id']) ?>" class="shrink-0 w-16 sm:w-20">
                    <?php if ($s['image_id']): ?>
                        <img src="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id']) ?>" alt="" class="w-full aspect-square object-cover rounded-lg" loading="lazy">
                    <?php else: ?>
                        <div class="w-full aspect-square rounded-lg bg-white/5 grid place-items-center text-slate-500 font-bold"><?= (int) $s['scene_number'] ?></div>
                    <?php endif; ?>
                </a>
                <div class="min-w-0 flex-1 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="<?= url($base . '/scenes/' . $s['id']) ?>" class="font-semibold text-white">Adegan <?= (int) $s['scene_number'] ?></a>
                        <?php View::partial('scene_badge', ['status' => $s['status']]); ?>
                        <span class="text-[11px] text-slate-500"><?= (int) $s['duration_sec'] ?> dtk · v<?= (int) $s['version'] ?></span>
                    </div>
                    <p class="text-xs text-slate-400 line-clamp-2"><?= e($s['title']) ?></p>
                    <?php if ($s['status'] === 'revision_required' && $s['revision_note']): ?>
                        <p class="text-xs text-violet-300">Catatan revisi: <?= e($s['revision_note']) ?></p>
                    <?php endif; ?>
                    <?php if (!$p['archived_at']): ?>
                    <div class="flex flex-wrap gap-2 pt-1">
                        <?php if (in_array($s['status'], ['draft', 'revision_required'], true)): ?>
                            <form method="post" action="<?= url($base . '/scenes/' . $s['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="back" value="list"><button class="btn btn-secondary text-xs">✓ Setujui</button></form>
                        <?php elseif ($s['status'] === 'waiting_approval'): ?>
                            <form method="post" action="<?= url($base . '/scenes/' . $s['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="back" value="list"><button class="btn btn-primary text-xs">✓ Setujui</button></form>
                        <?php elseif ($s['status'] === 'approved'): ?>
                            <form method="post" action="<?= url($base . '/scenes/' . $s['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="generating"><input type="hidden" name="back" value="list"><button class="btn btn-secondary text-xs">▶ Mulai di Flow</button></form>
                        <?php endif; ?>
                        <a href="<?= url($base . '/scenes/' . $s['id']) ?>" class="btn btn-ghost text-xs">Buka</a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
