<?php
$rp = fn(int $v) => 'Rp ' . number_format($v, 0, ',', '.');
$base = '/projects/' . $p['uuid'];
$remaining = $budget - $spent;
// Sekali klik: bila anggaran kurang, persetujuan biaya sekaligus menaikkan batas ke (terpakai + perkiraan), dibulatkan ke ribuan.
$raiseTo = ($items && ($budget <= 0 || $total > $remaining)) ? \App\Services\AiProduction::budgetNeeded($spent, $total) : 0;
$blocked = !$configured || !$items || ($balance !== null && $balance < $total);
$pname = $provider === 'gemini' ? 'Gemini (Veo)' : 'AIport';
?>
<div class="max-w-2xl space-y-5">
    <a href="<?= url(($sceneParam === 'all' || str_contains($sceneParam, ',')) ? $base . '/storyboard' : $base . '/scenes/' . (int) $sceneParam) ?>" class="text-sm text-slate-400 hover:text-white">← Kembali</a>

    <section class="card p-5 sm:p-6 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-white">Buat <?= $kind === 'video' ? 'video' : 'gambar' ?> otomatis dengan <?= $pname ?></h2>
            <p class="text-sm text-slate-400"><?= e($modelLabel) ?> · <?= e($resolution) ?> · rasio <?= e($p['aspect_ratio']) ?></p>
        </div>

        <?php if (!$configured): ?>
            <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4">
                API key <?= $pname ?> belum diisi. Jalankan di Termius:
                <code class="block mt-2 break-all">cd /var/www/msa-film-studio && php bin/set-key.php <?= $provider === 'gemini' ? 'gemini' : 'aiport' ?></code>
            </div>
        <?php endif; ?>

        <?php if ($items): ?>
            <div class="overflow-x-auto -mx-2">
                <table class="table">
                    <thead><tr><th>Adegan</th><th>Rincian</th><th class="text-right">Perkiraan</th></tr></thead>
                    <tbody>
                    <?php foreach ($items as $it): ?>
                        <tr><td><?= (int) $it['scene']['scene_number'] ?></td><td class="text-xs text-slate-400"><?= e($it['detail']) ?></td><td class="text-right"><?= $rp($it['estimate']) ?></td></tr>
                    <?php endforeach; ?>
                    <tr><td colspan="2" class="font-semibold text-white">Total perkiraan</td><td class="text-right font-bold text-white"><?= $rp($total) ?></td></tr>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-sm text-slate-400">Tidak ada adegan yang bisa diproses.</p>
        <?php endif; ?>

        <?php if ($skipped): ?>
            <details class="text-xs text-slate-500">
                <summary class="cursor-pointer"><?= count($skipped) ?> adegan dilewati</summary>
                <ul class="mt-2 space-y-1"><?php foreach ($skipped as [$n, $why]): ?><li>Adegan <?= (int) $n ?>: <?= e($why) ?></li><?php endforeach; ?></ul>
            </details>
        <?php endif; ?>


        <?php $checks = $checks ?? []; $warnCount = count(array_filter($checks, fn($c) => !$c['ok'])); ?>
        <?php if ($checks): ?>
            <div class="rounded-xl border <?= $warnCount ? 'border-amber-400/40 bg-amber-400/5' : 'border-emerald-400/30 bg-emerald-400/5' ?> p-3 space-y-2">
                <div class="text-sm font-semibold <?= $warnCount ? 'text-amber-200' : 'text-emerald-200' ?>">Cek anatomi &amp; gerakan <?= $warnCount ? '— ' . $warnCount . ' adegan perlu diperiksa' : '— aman' ?></div>
                <p class="text-[11px] text-slate-400">Aturan tangan (5 jari, benda benar-benar digenggam, tidak melayang) dan gerak wajar otomatis ditambahkan ke setiap prompt.</p>
                <?php foreach ($checks as $n => $c): ?>
                    <div class="text-xs border-t border-white/5 pt-2">
                        <div class="text-slate-200">Adegan <?= (int) $n ?> <?= $c['ok'] ? '<span class="text-emerald-300">✓</span>' : '<span class="text-amber-300">⚠</span>' ?></div>
                        <?php foreach ($c['hands'] as $who => $h): $k = $h['kanan'] ?? ($h['fixed_kanan'] ?? null); $l = $h['kiri'] ?? ($h['fixed_kiri'] ?? null); if ($h['gestures'] && empty($h['fixed_kanan']) && empty($h['fixed_kiri'])) { if ($k === null) { $k = $h['gestures'][0]; } elseif ($l === null) { $l = $h['gestures'][0]; } } ?>
                            <div class="text-slate-400"><?= e($who) ?>: tangan kanan <?= e($k ?? 'bebas') ?> · tangan kiri <?= e($l ?? 'bebas') ?></div>
                        <?php endforeach; ?>
                        <?php foreach ($c['warnings'] as $w): ?><div class="text-amber-200">⚠ <?= e($w) ?></div><?php endforeach; ?>
                        <?php if (!$c['ok']): ?><a class="text-accent-400" href="<?= url($base . '/scenes/' . (int) $c['id']) ?>">Buka adegan untuk diperbaiki</a><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-2 gap-2 text-center text-sm">
            <div class="rounded-xl bg-ink-850 p-3"><div class="text-[11px] text-slate-500">Batas anggaran proyek</div><div class="font-semibold <?= $budget > 0 ? 'text-white' : 'text-amber-300' ?>"><?= $budget > 0 ? $rp($budget) : 'belum diatur' ?></div></div>
            <div class="rounded-xl bg-ink-850 p-3"><div class="text-[11px] text-slate-500">Sudah terpakai</div><div class="font-semibold text-white"><?= $rp($spent) ?></div></div>
            <div class="rounded-xl bg-ink-850 p-3"><div class="text-[11px] text-slate-500">Sisa anggaran</div><div class="font-semibold <?= $remaining >= $total ? 'text-emerald-300' : 'text-rose-300' ?>"><?= $rp(max(0, $remaining)) ?></div></div>
            <?php if ($provider === 'gemini'): ?>
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-[11px] text-slate-500">Ditagih ke</div><div class="font-semibold text-white text-xs">Akun Google (billing Gemini)</div></div>
            <?php else: ?>
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-[11px] text-slate-500">Saldo AIport</div><div class="font-semibold text-white"><?= $balance !== null ? $rp($balance) : '—' ?></div></div>
            <?php endif; ?>
        </div>
        <?php if ($balanceError): ?><p class="text-xs text-rose-300"><?= e($balanceError) ?></p><?php endif; ?>

        <form method="post" action="<?= url($base . '/ai/budget') ?>" class="flex gap-2 items-end">
            <?= csrf_field() ?>
            <div class="flex-1"><label class="label">Ubah batas anggaran proyek (Rp)</label><input class="input" name="budget" inputmode="numeric" value="<?= $budget ?: '' ?>" placeholder="mis. 30000"></div>
            <button class="btn btn-secondary text-sm">Simpan</button>
        </form>

        <?php if ($items && !$regen && $kind === 'image'): ?>
            <a class="text-xs text-accent-400" href="<?= url($base . '/ai/confirm?' . http_build_query(['kind' => $kind, 'provider' => $provider, 'scene' => $sceneParam, 'regen' => '1'])) ?>">Sertakan adegan yang sudah punya gambar (buat ulang)</a>
        <?php endif; ?>

        <form method="post" action="<?= url($base . '/ai/run') ?>" class="space-y-3 border-t border-white/5 pt-4" data-loading="Mengirim ke AIport…">
            <?= csrf_field() ?>
            <input type="hidden" name="kind" value="<?= e($kind) ?>">
            <input type="hidden" name="provider" value="<?= e($provider) ?>">
            <input type="hidden" name="scene" value="<?= e($sceneParam) ?>">
            <input type="hidden" name="regen" value="<?= $regen ? '1' : '' ?>">
            <input type="hidden" name="expected_total" value="<?= (int) $total ?>">
            <input type="hidden" name="raise_budget" value="<?= (int) $raiseTo ?>">
            <label class="flex items-start gap-2 text-sm text-slate-200">
                <input type="checkbox" name="agree" value="1" required class="mt-0.5">
                <span><?php if ($provider === 'gemini'): ?>Saya setuju akun Google saya ditagih sekitar <b><?= $rp($total) ?></b> untuk <?= count($items) ?> video ini (perkiraan dari tarif USD × kurs).<?php else: ?>Saya setuju saldo AIport dipotong sekitar <b><?= $rp($total) ?></b> untuk <?= count($items) ?> <?= $kind === 'video' ? 'video' : 'gambar' ?> ini. Biaya sebenarnya dicatat dari AIport.<?php endif; ?><?php if ($raiseTo): ?> Batas anggaran proyek otomatis dinaikkan ke <b><?= $rp($raiseTo) ?></b>.<?php endif; ?></span>
            </label>
            <?php if ($warnCount): ?>
                <label class="flex items-start gap-2 text-sm text-amber-200">
                    <input type="checkbox" name="anatomy_ok" value="1" required class="mt-0.5">
                    <span>Saya sudah memeriksa peringatan anatomi &amp; gerakan di atas dan tetap ingin lanjut.</span>
                </label>
            <?php endif; ?>
            <button class="btn btn-primary w-full justify-center" <?= $blocked ? 'disabled' : '' ?>>Setuju & buat sekarang</button>
            <?php if ($blocked && $items && $configured): ?>
                <p class="text-xs text-amber-300"><?= 'Saldo tidak cukup — isi saldo dulu.' ?></p>
            <?php endif; ?>
            <p class="text-[11px] text-slate-500"><?= $provider === 'gemini' ? 'Tarif Veo dari ai.google.dev/pricing (perkiraan, USD × kurs di API Connections). Veo butuh billing Google aktif — tanpa billing permintaan ditolak (gratis).' : 'Tarif dari aiport.id/pricing (2 Des 2026) — perkiraan; tagihan asli bisa sedikit berbeda.' ?></p>
        </form>
    </section>
</div>
