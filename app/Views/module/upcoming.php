<div class="max-w-3xl">
    <section class="card p-6 sm:p-8">
        <div class="flex items-center gap-3 mb-4">
            <span class="badge badge-amber">Dibangun di PHASE <?= (int) $phase ?></span>
            <span class="text-xs text-slate-500">Fase aktif saat ini: PHASE <?= \App\Core\Catalog::CURRENT_PHASE ?></span>
        </div>
        <h2 class="text-2xl font-bold text-white mb-2"><?= e($name) ?></h2>
        <p class="text-slate-300 mb-6"><?= e($desc) ?></p>
        <h3 class="text-sm font-semibold text-slate-400 uppercase tracking-wider mb-3">Cakupan modul</h3>
        <ul class="space-y-2 mb-6">
            <?php foreach ($features as $f): ?>
                <li class="flex gap-2 text-sm text-slate-300"><span class="text-accent-400">•</span><?= e($f) ?></li>
            <?php endforeach; ?>
        </ul>
        <p class="text-sm text-slate-500 border-t border-white/5 pt-4">
            Modul ini belum aktif, jadi halaman ini sengaja tidak memiliki tombol aksi. Sementara itu Anda dapat
            mengelola proyek dan menandai tahap produksinya di <a class="text-accent-400 hover:text-accent-300" href="<?= url('/projects') ?>">My Projects</a>.
        </p>
    </section>
</div>
