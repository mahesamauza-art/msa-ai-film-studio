<?php

use App\Core\Audit;
use App\Core\Catalog;
use App\Core\View;

$cards = [
    ['Proyek aktif', $stats['active'], 'M5 4l14 8-14 8V4z', 'from-accent-500/20'],
    ['Selesai', $stats['completed'], 'M5 13l4 4L19 7', 'from-emerald-500/20'],
    ['Total target durasi', human_duration($stats['total_duration']), 'M12 6v6l4 2M12 22a10 10 0 100-20 10 10 0 000 20z', 'from-violet-500/20'],
    ['Diarsipkan', $stats['archived'], 'M4 7h16v13H4zM2 3h20v4H2zM10 11h4', 'from-slate-500/20'],
];
?>
<section class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4 mb-6">
    <?php foreach ($cards as [$label, $value, $ic, $grad]): ?>
        <div class="card p-4 sm:p-5 bg-gradient-to-br <?= $grad ?> to-transparent">
            <div class="flex items-center justify-between text-slate-400 text-xs sm:text-sm">
                <span><?= e($label) ?></span><?= icon($ic, 'w-5 h-5 text-accent-400') ?>
            </div>
            <div class="mt-2 text-2xl sm:text-3xl font-bold text-white"><?= e($value) ?></div>
        </div>
    <?php endforeach; ?>
</section>

<section class="card p-5 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <div>
            <h2 class="section-title">Alur Produksi</h2>
            <p class="text-xs text-slate-500">Jumlah proyek aktif di setiap langkah. Modul berlabel fase akan aktif saat fase itu selesai.</p>
        </div>
        <a href="<?= url('/projects/create') ?>" class="btn btn-ghost text-sm">Mulai film baru →</a>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
        <?php foreach (Catalog::STEPS as $n => [$label, $phase]):
            $count = $stats['by_step'][$n] ?? 0;
            $ready = $phase <= Catalog::CURRENT_PHASE; ?>
            <div class="rounded-xl border border-white/5 bg-ink-850 p-3 <?= $count ? 'ring-1 ring-accent-500/40' : '' ?>">
                <div class="flex items-center justify-between">
                    <span class="w-6 h-6 rounded-full grid place-items-center text-[11px] font-bold <?= $count ? 'bg-accent-500 text-white' : 'bg-white/5 text-slate-400' ?>"><?= $n ?></span>
                    <span class="text-lg font-bold <?= $count ? 'text-white' : 'text-slate-600' ?>"><?= $count ?></span>
                </div>
                <div class="mt-2 text-xs text-slate-300 leading-snug"><?= e($label) ?></div>
                <div class="mt-1 text-[10px] <?= $ready ? 'text-emerald-400' : 'text-slate-500' ?>"><?= $ready ? 'Modul aktif' : 'Modul PHASE ' . $phase ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="grid lg:grid-cols-3 gap-6">
    <section class="lg:col-span-2">
        <div class="flex items-center justify-between mb-3">
            <h2 class="section-title">Proyek Terbaru</h2>
            <a href="<?= url('/projects') ?>" class="text-sm text-accent-400 hover:text-accent-300">Lihat semua</a>
        </div>
        <?php if (!$recent): ?>
            <div class="card p-10 text-center">
                <div class="mx-auto w-14 h-14 rounded-2xl bg-accent-500/10 grid place-items-center text-accent-400 mb-4"><?= icon('M5 4l14 8-14 8V4z', 'w-7 h-7') ?></div>
                <h3 class="text-white font-semibold">Belum ada proyek film</h3>
                <p class="text-sm text-slate-400 mt-1 mb-5">Mulai dengan membuat proyek pertama Anda.</p>
                <a href="<?= url('/projects/create') ?>" class="btn btn-primary">Buat Film Baru</a>
            </div>
        <?php else: ?>
            <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
                <?php foreach ($recent as $p) { View::partial('project_card', ['p' => $p]); } ?>
            </div>
        <?php endif; ?>
    </section>

    <aside class="space-y-6">
        <section class="card p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="section-title">Aktivitas</h2>
                <a href="<?= url('/audit-log') ?>" class="text-xs text-accent-400 hover:text-accent-300">Audit log</a>
            </div>
            <ul class="space-y-3 text-sm">
                <?php foreach ($activity as $a): ?>
                    <li class="flex gap-3">
                        <span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-accent-400 shrink-0"></span>
                        <div class="min-w-0">
                            <div class="text-slate-200"><?= e(Audit::label($a['action'])) ?></div>
                            <div class="text-[11px] text-slate-500"><?= e($a['display_name'] ?? 'Sistem') ?> · <?= e(time_ago($a['created_at'])) ?></div>
                        </div>
                    </li>
                <?php endforeach; ?>
                <?php if (!$activity): ?><li class="text-slate-500">Belum ada aktivitas.</li><?php endif; ?>
            </ul>
        </section>

        <section class="card p-5">
            <h2 class="section-title mb-3">Pemeriksaan Sistem</h2>
            <ul class="space-y-2 text-sm">
                <?php foreach ($checks as [$label, $ok, $hint]): ?>
                    <li class="flex items-start gap-2" <?= $ok ? '' : 'title="' . e($hint) . '"' ?>>
                        <span class="mt-0.5 <?= $ok ? 'text-emerald-400' : 'text-amber-400' ?>"><?= $ok ? icon('M5 13l4 4L19 7', 'w-4 h-4') : icon('M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', 'w-4 h-4') ?></span>
                        <div><div class="text-slate-300"><?= e($label) ?></div><?php if (!$ok): ?><div class="text-[11px] text-slate-500"><?= e($hint) ?></div><?php endif; ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </aside>
</div>
