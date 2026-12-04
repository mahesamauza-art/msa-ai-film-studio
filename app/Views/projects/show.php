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
                <a href="<?= url('/projects/' . $p['uuid'] . '/storyboard') ?>" class="btn btn-secondary text-sm">🎬 Storyboard</a>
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
        <?php View::partial('project_guide', ['guide' => $guide, 'p' => $p]); ?>

        <section class="card p-5" id="aset">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="section-title">Karakter, Lokasi & Properti</h3>
                <?php if (!$archived && $approvedOutline): ?>
                    <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/assets/import') ?>" data-loading="AI sedang menyusun tokoh, lokasi & properti dari outline…">
                        <?= csrf_field() ?><button class="btn btn-secondary text-xs" <?= $aiReady ? '' : 'disabled' ?>>✨ Impor dari outline v<?= (int) $approvedOutline['version'] ?></button>
                    </form>
                <?php endif; ?>
            </div>
            <?php
            $typeCfg = \App\Models\Asset::TYPES;
            $any = $assets['character'] || $assets['location'] || $assets['prop'];
            ?>
            <?php if (!$any): ?>
                <p class="text-sm text-slate-500"><?= $approvedOutline
                    ? 'Belum ada aset. Ketuk "Impor dari outline" agar AI membuat tokoh, lokasi, dan properti dari outline yang disetujui.'
                    : 'Setujui outline di AI Scriptwriter, lalu impor tokoh/lokasi/properti — atau tambahkan manual dari Character Studio.' ?></p>
            <?php endif; ?>
            <?php foreach ($assets as $t => $list): if (!$list) continue; ?>
                <div class="mb-3">
                    <div class="text-xs text-slate-500 mb-2"><?= e($typeCfg[$t]['label']) ?> (<?= count($list) ?>)</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                        <?php foreach ($list as $as): ?>
                            <div class="rounded-xl bg-ink-850 border border-white/5 p-2 flex items-center gap-2">
                                <a href="<?= url('/' . $typeCfg[$t]['slug'] . '/' . $as['id']) ?>" class="flex items-center gap-2 min-w-0 flex-1">
                                    <?php if ($as['main_image_id']): ?>
                                        <img src="<?= url('/media/asset/' . $as['id'] . '/' . $as['main_image_id']) ?>" alt="" class="w-10 h-10 rounded-lg object-cover shrink-0">
                                    <?php else: ?>
                                        <span class="w-10 h-10 rounded-lg bg-white/5 shrink-0"></span>
                                    <?php endif; ?>
                                    <span class="min-w-0">
                                        <span class="block text-sm text-white truncate"><?= e($as['name']) ?></span>
                                        <span class="block text-[10px] <?= $as['is_locked'] ? 'text-emerald-400' : 'text-amber-400' ?>"><?= $as['is_locked'] ? '🔒 terkunci' : 'belum dikunci' ?></span>
                                    </span>
                                </a>
                                <?php if (!$archived): ?>
                                <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/assets/' . $as['id'] . '/detach') ?>" data-confirm="Lepas <?= e($as['name']) ?> dari proyek ini? Aset tetap ada di perpustakaan.">
                                    <?= csrf_field() ?><button class="text-slate-600 hover:text-rose-400 text-xs px-1" title="Lepas dari proyek">✕</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$archived && ($attachable['character'] || $attachable['location'] || $attachable['prop'])): ?>
                <form method="post" action="<?= url('/projects/' . $p['uuid'] . '/assets/attach') ?>" class="rounded-xl bg-ink-850 p-3 mt-3 space-y-2">
                    <?= csrf_field() ?>
                    <div class="text-sm text-slate-200">📚 Pasang dari pustaka (karakter/lokasi/properti yang sudah pernah dibuat)</div>
                    <?php foreach (['character' => 'Karakter', 'location' => 'Lokasi', 'prop' => 'Properti'] as $t => $lbl): if (!$attachable[$t]) continue; ?>
                        <div class="text-[11px] text-slate-500 mt-1"><?= $lbl ?></div>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($attachable[$t] as $a): ?>
                                <label class="flex items-center gap-1.5 rounded-lg bg-white/5 px-2 py-1 text-xs text-slate-200">
                                    <input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>">
                                    <?php if ($a['main_image_id']): ?><img src="<?= url('/media/asset/' . $a['id'] . '/' . $a['main_image_id']) ?>" alt="" class="w-6 h-6 rounded object-cover"><?php endif; ?>
                                    <?= e($a['name']) ?><?= $a['is_locked'] ? ' 🔒' : '' ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                    <button class="btn btn-secondary text-xs">Pasang yang dicentang</button>
                </form>
            <?php endif; ?>
            <?php if (!$archived): ?>
                <div class="flex flex-wrap gap-2 text-xs mt-2">
                    <span class="text-slate-500">Buat baru:</span>
                    <a class="text-accent-400" href="<?= url('/characters/create?project=' . $p['id']) ?>">+ Karakter</a>
                    <a class="text-accent-400" href="<?= url('/locations/create?project=' . $p['id']) ?>">+ Lokasi</a>
                    <a class="text-accent-400" href="<?= url('/props/create?project=' . $p['id']) ?>">+ Properti</a>
                </div>
            <?php endif; ?>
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
