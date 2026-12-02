<?php

use App\Core\Audit;
use App\Core\Catalog;
use App\Core\View;
use App\Models\Project;

$pct = Project::progress($p);
$archived = $p['archived_at'] !== null;
?>
<?php if ($archived): ?>
    <div class="mb-4 rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm px-4 py-3 flex flex-wrap items-center gap-3">
        <span class="flex-1">Proyek ini diarsipkan pada <?= e(date('d M Y H:i', strtotime($p['archived_at']))) ?>. Data & file tetap utuh.</span>
        <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/restore') ?>"><?= csrf_field() ?><button class="btn btn-secondary text-sm">Pulihkan</button></form>
    </div>
<?php endif; ?>

<section class="card overflow-hidden mb-6">
    <div class="grid md:grid-cols-[320px_1fr]">
        <div class="relative aspect-video md:aspect-auto md:min-h-56 bg-gradient-to-br from-ink-800 to-ink-900">
            <?php if ($p['cover_path']): ?>
                <img src="<?= url('/media/' . $p['uuid'] . '/cover') ?>" alt="Cover <?= e($p['title']) ?>" class="absolute inset-0 w-full h-full object-cover">
            <?php else: ?>
                <div class="absolute inset-0 grid place-items-center text-slate-600 text-sm">Belum ada cover</div>
            <?php endif; ?>
        </div>
        <div class="p-5 sm:p-6 flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <?php View::partial('status_badge', ['status' => $p['status']]); ?>
                <span class="badge badge-slate"><?= e(Catalog::FILM_TYPES[$p['film_type']]) ?></span>
                <span class="badge badge-slate"><?= e($p['aspect_ratio']) ?></span>
                <span class="badge badge-slate"><?= e(human_duration((int) $p['target_duration_sec'])) ?></span>
                <span class="badge badge-slate"><?= e(Catalog::LANGUAGES[$p['language']] ?? $p['language']) ?></span>
            </div>
            <h2 class="text-2xl font-bold text-white"><?= e($p['title']) ?></h2>
            <?php if ($p['logline']): ?><p class="text-slate-300"><?= e($p['logline']) ?></p><?php endif; ?>
            <?php if ($p['genre']): ?><p class="text-sm text-slate-500">Genre: <?= e($p['genre']) ?></p><?php endif; ?>
            <div>
                <div class="flex justify-between text-xs text-slate-400 mb-1"><span>Progres alur produksi</span><span><?= $pct ?>%</span></div>
                <div class="progress h-2"><div class="progress-bar" data-w="<?= $pct ?>"></div></div>
            </div>
            <div class="flex flex-wrap gap-2 mt-auto pt-2">
                <a href="<?= url('/projects/' . $p['uuid'] . '/script') ?>" class="btn btn-primary text-sm">✨ AI Scriptwriter</a>
                <a href="<?= url('/projects/' . $p['uuid'] . '/edit') ?>" class="btn btn-secondary text-sm"><?= icon('M4 20h4L19 9l-4-4L4 16v4z', 'w-4 h-4') ?> Edit</a>
                <?php if (!$archived): ?>
                    <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/archive') ?>" data-confirm="Arsipkan proyek ini? Data dan file tidak dihapus dan bisa dipulihkan kapan saja.">
                        <?= csrf_field() ?><button class="btn btn-ghost text-sm">Arsipkan</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<div class="grid lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 space-y-6">
        <section class="card p-5">
            <h3 class="section-title mb-1">Tahap Produksi</h3>
            <p class="text-xs text-slate-500 mb-4">Tandai posisi proyek di alur produksi. Langkah yang modulnya belum dibangun tetap bisa ditandai untuk perencanaan, dikerjakan di luar aplikasi sementara.</p>
            <ol class="grid sm:grid-cols-2 gap-2">
                <?php foreach (Catalog::STEPS as $n => [$label, $phase]):
                    $cur = (int) $p['current_step'];
                    $state = $n < $cur ? 'done' : ($n === $cur ? 'current' : 'todo'); ?>
                    <li>
                        <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/step') ?>">
                            <?= csrf_field() ?><input type="hidden" name="step" value="<?= $n ?>">
                            <button class="step step-<?= $state ?>" <?= $archived ? 'disabled' : '' ?> title="Tandai sebagai langkah saat ini">
                                <span class="step-num"><?= $state === 'done' ? '✓' : $n ?></span>
                                <span class="flex-1 text-left"><?= e($label) ?></span>
                                <span class="text-[10px] <?= $phase <= Catalog::CURRENT_PHASE ? 'text-emerald-400' : 'text-slate-500' ?>">P<?= $phase ?></span>
                            </button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <section class="card p-5">
            <h3 class="section-title mb-3">Sinopsis</h3>
            <?php if ($p['synopsis']): ?>
                <div class="text-sm text-slate-300 whitespace-pre-line leading-relaxed"><?= e($p['synopsis']) ?></div>
            <?php else: ?>
                <p class="text-sm text-slate-500">Belum ada sinopsis. <a class="text-accent-400" href="<?= url('/projects/' . $p['uuid'] . '/edit') ?>">Tambahkan</a>.</p>
            <?php endif; ?>
            <?php if ($p['visual_style']): ?>
                <div class="mt-4 text-sm"><span class="text-slate-500">Gaya visual:</span> <span class="text-slate-300"><?= e($p['visual_style']) ?></span></div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="space-y-6">
        <section class="card p-5">
            <h3 class="section-title mb-3">Cover Proyek</h3>
            <form method="post" enctype="multipart/form-data" action="<?= url('/projects/' . $p['uuid'] . '/cover') ?>" class="space-y-3">
                <?= csrf_field() ?>
                <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" required class="file-input" data-preview="#cover-preview">
                <img id="cover-preview" alt="" class="hidden w-full rounded-lg">
                <p class="text-[11px] text-slate-500">JPG, PNG, atau WEBP · maks <?= (int) $maxImageMb ?> MB. Cover lama tetap disimpan di folder proyek.</p>
                <button class="btn btn-secondary w-full justify-center text-sm">Unggah Cover</button>
            </form>
        </section>

        <section class="card p-5 text-sm space-y-2">
            <h3 class="section-title mb-2">Detail</h3>
            <div class="flex justify-between gap-2"><span class="text-slate-500">Dibuat</span><span><?= e(date('d M Y H:i', strtotime($p['created_at']))) ?></span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500">Diperbarui</span><span><?= e(time_ago($p['updated_at'])) ?></span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500">ID folder</span><code class="text-[11px] text-slate-400 truncate"><?= e($p['uuid']) ?></code></div>
        </section>

        <section class="card p-5">
            <h3 class="section-title mb-3">Riwayat</h3>
            <ul class="space-y-2 text-sm">
                <?php foreach ($history as $h): ?>
                    <li><span class="text-slate-300"><?= e(Audit::label($h['action'])) ?></span> <span class="text-[11px] text-slate-500">· <?= e(time_ago($h['created_at'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    </aside>
</div>
