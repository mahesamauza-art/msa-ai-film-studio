<?php
use App\Core\Catalog;
use App\Models\Script;
?>
<div class="max-w-5xl space-y-5">
    <?php if (!$configured): ?>
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4">
            Gemini API key belum diisi. Jalankan di Termius:
            <code class="block mt-2 break-all">cd /var/www/msa-film-studio && php bin/set-key.php gemini</code>
        </div>
    <?php endif; ?>

    <section class="card p-5">
        <h2 class="section-title mb-1">Alur AI Scriptwriter</h2>
        <p class="text-sm text-slate-400 mb-4">Model: <b class="text-slate-200"><?= e($model) ?></b> · ganti di <a class="text-accent-400" href="<?= url('/api-connections') ?>">API Connections</a></p>
        <ol class="grid sm:grid-cols-3 gap-2 text-sm">
            <li class="rounded-xl bg-ink-850 p-3"><b class="text-white">1. Ide cerita</b><br><span class="text-slate-400">Ide singkat → judul, logline, sinopsis, tokoh</span></li>
            <li class="rounded-xl bg-ink-850 p-3"><b class="text-white">2. Outline adegan</b><br><span class="text-slate-400">Daftar adegan ±8 detik sesuai durasi target</span></li>
            <li class="rounded-xl bg-ink-850 p-3"><b class="text-white">3. Naskah & dialog</b><br><span class="text-slate-400">Dibuat dari outline yang disetujui</span></li>
        </ol>
        <p class="text-[11px] text-slate-500 mt-3">Setiap hasil AI disimpan sebagai versi baru. Versi yang disetujui terkunci dan tidak pernah diubah otomatis.</p>
    </section>

    <?php if (!$projects): ?>
        <div class="card p-10 text-center text-slate-400">
            Belum ada proyek aktif.
            <div class="mt-4"><a class="btn btn-primary" href="<?= url('/projects/create') ?>">Buat Film Baru</a></div>
        </div>
    <?php else: ?>
        <div class="grid sm:grid-cols-2 gap-4">
            <?php foreach ($projects as $p): $s = $p['_summary']; ?>
                <a href="<?= url('/projects/' . $p['uuid'] . '/script') ?>" class="card card-hover p-5 flex flex-col gap-3">
                    <div>
                        <div class="font-semibold text-white"><?= e($p['title']) ?></div>
                        <div class="text-xs text-slate-500"><?= e(Catalog::FILM_TYPES[$p['film_type']] ?? '') ?> · <?= e($p['aspect_ratio']) ?> · <?= e(human_duration((int) $p['target_duration_sec'])) ?></div>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-center">
                        <?php foreach (Script::KINDS as $k => $label): $st = $s[$k]; ?>
                            <div class="rounded-lg p-2 text-[11px] <?= $st['approved'] ? 'bg-emerald-500/10 text-emerald-300' : ($st['count'] ? 'bg-accent-500/10 text-accent-300' : 'bg-white/5 text-slate-500') ?>">
                                <div class="font-medium"><?= e($label) ?></div>
                                <div><?= $st['approved'] ? '✓ disetujui' : ($st['count'] ? 'v' . $st['latest'] . ' draft' : 'belum ada') ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
