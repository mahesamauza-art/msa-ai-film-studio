<div class="max-w-4xl">
    <div class="rounded-xl border border-accent-500/20 bg-accent-500/5 text-sm text-slate-300 p-4 mb-6">
        API key disimpan <b>hanya di file <code>.env</code> di server</b> dan tidak pernah dikirim ke browser.
        Halaman ini hanya menunjukkan apakah key sudah diisi. Untuk mengubahnya, edit file <code>.env</code> lalu muat ulang halaman.
        Tombol uji koneksi akan ditambahkan pada fase integrasi masing-masing.
    </div>
    <div class="grid sm:grid-cols-2 gap-4">
        <?php foreach ($connections as $c):
            [$badge, $cls] = match ($c['configured']) {
                true => ['Terkonfigurasi', 'badge-emerald'],
                false => ['Belum diisi', 'badge-amber'],
                null => ['Manual / semiotomatis', 'badge-sky'],
            }; ?>
            <section class="card p-5 flex flex-col gap-3">
                <div class="flex items-start justify-between gap-2">
                    <h2 class="font-semibold text-white"><?= e($c['name']) ?></h2>
                    <span class="badge <?= $cls ?>"><?= e($badge) ?></span>
                </div>
                <p class="text-sm text-slate-400"><?= e($c['role']) ?></p>
                <p class="text-xs text-slate-500"><?= e($c['detail']) ?></p>
                <div class="mt-auto flex flex-wrap items-center gap-3 text-xs pt-2 border-t border-white/5">
                    <?php if ($c['env']): ?><code class="text-slate-400"><?= e($c['env']) ?></code><?php endif; ?>
                    <span class="text-slate-500">Integrasi: PHASE <?= (int) $c['phase'] ?></span>
                    <a href="<?= e($c['link']) ?>" target="_blank" rel="noopener noreferrer" class="ml-auto text-accent-400 hover:text-accent-300">Buka situs ↗</a>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>
