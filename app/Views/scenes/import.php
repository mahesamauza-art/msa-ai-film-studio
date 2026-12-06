<?php
$base = '/projects/' . $p['uuid'];
$items = $items ?? [];
$rp = 'Rp ' . number_format($estimate, 0, ',', '.');
?>
<div class="max-w-2xl space-y-4">
    <a href="<?= url($base . '/storyboard') ?>" class="text-sm text-slate-400">← Storyboard</a>

    <section class="card p-5 space-y-3">
        <h2 class="section-title">🤖 Asisten Film</h2>
        <?php if (!$geminiReady): ?>
            <p class="text-sm text-amber-300">Kunci Gemini belum diisi di server. Buka <a class="underline" href="<?= url('/api-connections') ?>">Koneksi API</a>.</p>
        <?php else: ?>
        <form method="post" action="<?= url($base . '/scenes/assistant') ?>" class="space-y-3" data-loading="Asisten sedang menyusun… (±1 menit)">
            <?= csrf_field() ?>
            <textarea class="input min-h-36 text-base" name="request" required placeholder="Tulis saja seperti chat. Contoh:
• adegan 14 ikannya ada dua, harusnya satu
• tambah adegan Mikwo pamit naik perahu
• buat film: Mikwo masak pindang, gosong, kucing yang makan"><?= e($request ?? '') ?></textarea>
            <button class="btn btn-primary w-full">🤖 Susun adegan (± <?= $rp ?>)</button>
        </form>
        <?php endif; ?>
    </section>

    <?php if ($items): ?>
    <section class="card p-5 space-y-3">
        <h2 class="section-title">✅ Hasil Asisten — periksa dulu</h2>
        <?php if (($notes ?? '') !== ''): ?>
            <p class="text-sm text-sky-100">💡 <?= e($notes) ?></p>
        <?php endif; ?>
        <?php foreach ($items as $it): ?>
            <div class="rounded-lg border border-white/10 p-3 space-y-1">
                <div class="text-xs text-slate-400"><?= empty($it['new']) ? 'Adegan ' . (int) $it['scene'] . ' (diganti)' : 'Adegan baru (ditambah di akhir)' ?></div>
                <div class="font-medium text-slate-100"><?= e($it['title'] ?? '') ?></div>
                <?php if (!empty($it['dialogue'])): ?>
                    <div class="text-sm text-sky-200 whitespace-pre-line">💬 <?= e($it['dialogue']) ?></div>
                <?php endif; ?>
                <?php if (!empty($it['comment_text'])): ?>
                    <div class="text-xs text-slate-400">🗨️ @<?= e($it['comment_user'] ?? 'netizen') ?>: <?= e($it['comment_text']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <form method="post" action="<?= url($base . '/scenes/import') ?>" class="space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="agree" value="1">
            <details class="text-xs text-slate-400">
                <summary class="cursor-pointer">✏️ Mau ubah kata-kata dialog? Ketuk di sini</summary>
                <textarea class="input mt-2 min-h-80 font-mono text-xs" name="json" required><?= e($prefill) ?></textarea>
            </details>
            <button class="btn btn-primary w-full">✅ Pakai hasil ini</button>
            <p class="text-[11px] text-slate-500 text-center">Versi lama tetap tersimpan di riwayat adegan. Gratis.</p>
        </form>
    </section>
    <?php else: ?>
    <details class="card p-5 text-sm text-slate-400">
        <summary class="cursor-pointer">Impor manual (JSON) — untuk teknisi</summary>
        <form method="post" action="<?= url($base . '/scenes/import') ?>" class="space-y-3 mt-3">
            <?= csrf_field() ?>
            <p class="text-[11px] text-slate-500">Nama aset: <?= e(implode(', ', $names)) ?></p>
            <textarea class="input min-h-60 font-mono text-xs" name="json" required placeholder='{"scenes":[{"scene":1,"title":"…","assets":["MIKWO"],"visual":"…","action":"…","dialogue":"MIKWO (ceria): \"…\""}]}'></textarea>
            <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="agree" value="1" required class="mt-0.5"><span>Saya paham adegan yang disebut akan diganti (versi lama tersimpan).</span></label>
            <button class="btn btn-secondary">Terapkan susunan</button>
        </form>
    </details>
    <?php endif; ?>
</div>
