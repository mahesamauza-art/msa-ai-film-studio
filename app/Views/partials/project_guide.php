<?php
/** @var array $guide @var array $p */
$sev = ['high' => ['🔴', 'border-rose-500/30 bg-rose-500/5'], 'mid' => ['🟠', 'border-amber-500/30 bg-amber-500/5'], 'low' => ['⚪', 'border-white/10 bg-white/[0.02]']];
$total = count($guide['steps']);
?>
<section class="card p-5 sm:p-6 space-y-4" id="panduan">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="section-title">🧭 Panduan produksi</h3>
        <span class="text-xs text-slate-400"><?= (int) $guide['done'] ?>/<?= $total ?> langkah selesai</span>
    </div>
    <?php if ($guide['next']): ?>
        <a href="<?= url($guide['next']['url']) ?>" class="block rounded-2xl bg-accent-600/15 border border-accent-500/40 p-4 hover:bg-accent-600/25 transition">
            <div class="text-[11px] uppercase tracking-wider text-accent-300">Langkah berikutnya · <?= (int) $guide['next']['n'] ?></div>
            <div class="text-lg font-semibold text-white"><?= e($guide['next']['label']) ?></div>
            <div class="text-sm text-slate-300"><?= e($guide['next']['detail']) ?></div>
            <div class="mt-2 inline-flex btn btn-primary text-sm">👉 <?= e($guide['next']['cta']) ?></div>
        </a>
    <?php else: ?>
        <div class="rounded-2xl bg-emerald-500/10 border border-emerald-500/30 p-4 text-emerald-200">🎉 Semua langkah selesai. Film siap dibagikan.</div>
    <?php endif; ?>

    <?php if ($guide['issues']): ?>
        <div class="space-y-2">
            <div class="text-sm font-medium text-white">Perlu dibereskan agar hasil konsisten (<?= count($guide['issues']) ?>)</div>
            <?php foreach (array_slice($guide['issues'], 0, 3) as [$level, $text, $url, $cta]): ?>
                <div class="rounded-xl border <?= $sev[$level][1] ?> p-3 flex flex-wrap items-start gap-2 text-sm">
                    <span><?= $sev[$level][0] ?></span>
                    <span class="flex-1 min-w-[12rem] text-slate-200"><?= e($text) ?></span>
                    <a href="<?= url($url) ?>" class="btn btn-secondary text-xs"><?= e($cta) ?></a>
                </div>
            <?php endforeach; ?>
            <?php if (count($guide['issues']) > 3): ?>
                <details>
                    <summary class="cursor-pointer text-xs text-slate-400">+<?= count($guide['issues']) - 3 ?> lainnya</summary>
                    <div class="space-y-2 mt-2">
                        <?php foreach (array_slice($guide['issues'], 3) as [$level, $text, $url, $cta]): ?>
                            <div class="rounded-xl border <?= $sev[$level][1] ?> p-3 flex flex-wrap items-start gap-2 text-sm">
                                <span><?= $sev[$level][0] ?></span>
                                <span class="flex-1 min-w-[12rem] text-slate-200"><?= e($text) ?></span>
                                <a href="<?= url($url) ?>" class="btn btn-secondary text-xs"><?= e($cta) ?></a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="text-sm text-emerald-300">✓ Tidak ada masalah konsistensi yang terdeteksi.</div>
    <?php endif; ?>

    <details class="text-sm">
        <summary class="cursor-pointer text-slate-400">Lihat semua langkah</summary>
        <ol class="mt-3 space-y-1.5">
            <?php foreach ($guide['steps'] as $s): ?>
                <li>
                    <a href="<?= url($s['url']) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2 <?= $s['ok'] ? 'bg-emerald-500/5' : 'bg-ink-850' ?> hover:bg-white/5">
                        <span class="grid place-items-center w-6 h-6 rounded-full text-xs font-bold <?= $s['ok'] ? 'bg-emerald-500 text-black' : 'bg-white/10 text-slate-300' ?>"><?= $s['ok'] ? '✓' : (int) $s['n'] ?></span>
                        <span class="flex-1 text-slate-200"><?= e($s['label']) ?></span>
                        <span class="text-[11px] text-slate-500 text-right"><?= e($s['detail']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
    </details>
</section>
