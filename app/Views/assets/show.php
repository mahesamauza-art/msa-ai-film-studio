<?php
use App\Models\Asset;

$slug = $cfg['slug'];
$locked = (bool) $a['is_locked'];
$base = "/$slug/{$a['id']}";
?>
<div class="max-w-5xl">
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <a href="<?= url("/$slug") ?>" class="text-slate-400 hover:text-white">← <?= e($cfg['studio']) ?></a>
        <?php if ($a['archived_at']): ?><span class="badge badge-amber">Diarsipkan</span><?php endif; ?>
    </div>

    <section class="card overflow-hidden mb-5">
        <div class="grid md:grid-cols-[300px_1fr]">
            <div class="relative aspect-square bg-gradient-to-br from-ink-800 to-ink-900">
                <?php if ($main): ?>
                    <img src="<?= url('/media/asset/' . $a['id'] . '/' . $main['id']) ?>" alt="<?= e($a['name']) ?>" class="absolute inset-0 w-full h-full object-cover">
                <?php else: ?>
                    <div class="absolute inset-0 grid place-items-center text-slate-600 text-sm p-6 text-center">Belum ada foto utama</div>
                <?php endif; ?>
            </div>
            <div class="p-5 sm:p-6 flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge badge-slate"><?= e($cfg['label']) ?></span>
                    <?= $locked ? '<span class="badge badge-emerald">🔒 Terkunci</span>' : '<span class="badge badge-amber">Belum dikunci</span>' ?>
                    <?php if ($a['source'] === 'outline'): ?><span class="badge badge-sky">Dari outline</span><?php endif; ?>
                </div>
                <h2 class="text-2xl font-bold text-white"><?= e($a['name']) ?></h2>
                <?php if ($a['summary']): ?><p class="text-slate-300"><?= e($a['summary']) ?></p><?php endif; ?>
                <?php if ($locked): ?>
                    <p class="text-xs text-slate-500">Dikunci <?= e(time_ago($a['locked_at'])) ?>. AI tidak boleh mengubah desain, wajah/bentuk, pakaian, atau ciri khasnya.</p>
                <?php endif; ?>
                <div class="flex flex-wrap gap-2 mt-auto pt-2">
                    <?php if (!$locked && !$a['archived_at']): ?>
                        <a href="<?= url("$base/edit") ?>" class="btn btn-secondary text-sm">✏️ Edit</a>
                        <form method="post" action="<?= url("$base/lock") ?>" data-confirm="Kunci <?= e($a['name']) ?>? Setelah dikunci, desainnya tidak bisa diubah sampai Anda membuka kunci.">
                            <?= csrf_field() ?><button class="btn btn-primary text-sm">🔒 Kunci desain</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($a['archived_at']): ?>
                        <form method="post" action="<?= url("$base/restore") ?>"><?= csrf_field() ?><button class="btn btn-secondary text-sm">Pulihkan</button></form>
                    <?php endif; ?>
                </div>
                <?php if ($locked): ?>
                    <details class="rounded-xl bg-ink-850 p-3">
                        <summary class="cursor-pointer text-sm text-slate-300">🔓 Buka kunci…</summary>
                        <form method="post" action="<?= url("$base/unlock") ?>" class="mt-3 space-y-2">
                            <?= csrf_field() ?>
                            <input class="input" name="reason" required minlength="3" maxlength="200" placeholder="Alasan, mis. ganti warna baju sesuai Flow">
                            <button class="btn btn-secondary text-sm">Buka kunci</button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">
            <section class="card p-5">
                <div class="flex items-center justify-between gap-2 mb-2">
                    <h3 class="section-title">Deskripsi tetap untuk prompt</h3>
                    <button type="button" class="btn btn-secondary text-xs" data-copy="#prompt-block">Salin</button>
                </div>
                <p class="text-[11px] text-slate-500 mb-3">Teks ini otomatis disisipkan ke prompt gambar & video (PHASE 4 & 6). Sementara itu bisa disalin manual ke Google Flow.</p>
                <div id="prompt-block" class="script-text text-xs"><?= e($prompt) ?></div>
            </section>

            <section class="card p-5">
                <h3 class="section-title mb-3">Detail</h3>
                <dl class="space-y-3 text-sm">
                    <?php foreach ($cfg['fields'] as $k => [$label]): ?>
                        <div class="grid sm:grid-cols-[160px_1fr] gap-1">
                            <dt class="text-slate-500"><?= e($label) ?></dt>
                            <dd class="text-slate-200 whitespace-pre-line"><?= !empty($a['attr'][$k]) ? e($a['attr'][$k]) : '<span class="text-slate-600">—</span>' ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>

            <section class="card p-5">
                <h3 class="section-title mb-3">Galeri foto (<?= count($images) ?>)</h3>
                <?php if ($images): ?>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4">
                        <?php foreach ($images as $img): ?>
                            <figure class="rounded-xl overflow-hidden bg-ink-850 border <?= (int) $img['id'] === (int) $a['main_image_id'] ? 'border-accent-500' : 'border-white/5' ?>">
                                <img src="<?= url('/media/asset/' . $a['id'] . '/' . $img['id']) ?>" alt="" class="w-full aspect-square object-cover" loading="lazy">
                                <figcaption class="p-2 text-[11px] text-slate-400 space-y-1">
                                    <div><?= e(Asset::IMAGE_KINDS[$img['kind']] ?? $img['kind']) ?><?= $img['label'] ? ' · ' . e($img['label']) : '' ?></div>
                                    <?php if (!$locked && (int) $img['id'] !== (int) $a['main_image_id']): ?>
                                        <div class="flex gap-2">
                                            <form method="post" action="<?= url("$base/images/{$img['id']}/main") ?>"><?= csrf_field() ?><button class="text-accent-400">Jadikan utama</button></form>
                                            <form method="post" action="<?= url("$base/images/{$img['id']}/hide") ?>" data-confirm="Sembunyikan foto ini? File tetap tersimpan di server."><?= csrf_field() ?><button class="text-slate-500">Sembunyikan</button></form>
                                        </div>
                                    <?php endif; ?>
                                </figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!$locked && !$a['archived_at']): ?>
                    <form method="post" enctype="multipart/form-data" action="<?= url("$base/images") ?>" class="space-y-2 rounded-xl bg-ink-850 p-3">
                        <?= csrf_field() ?>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required class="file-input" data-preview="#img-preview">
                        <img id="img-preview" alt="" class="hidden w-40 rounded-lg">
                        <div class="grid sm:grid-cols-2 gap-2">
                            <select class="input" name="kind">
                                <?php foreach (Asset::IMAGE_KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $k === ($main ? 'reference' : 'main') ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select>
                            <input class="input" name="label" maxlength="120" placeholder="Label, mis. tersenyum / tampak samping">
                        </div>
                        <p class="text-[11px] text-slate-500">JPG/PNG/WEBP · maks <?= (int) $maxMb ?> MB. Gunakan gambar terbaik dari Google Flow sebagai foto utama.</p>
                        <button class="btn btn-secondary text-sm">Unggah foto</button>
                    </form>

                    <?php if ($images): ?>
                    <div class="rounded-xl bg-ink-850 p-3 mt-3 space-y-2" id="kartun">
                        <div class="text-sm text-slate-200">🎨 Jadikan kartun 2D dari foto asli</div>
                        <?php foreach ($cartoonJobs as $j): ?>
                            <div class="flex items-center gap-2 text-xs text-amber-200" data-job-poll="<?= url('/ai/jobs/' . $j['id']) ?>"><span class="spinner !h-3 !w-3 !border-2"></span> Sedang dibuat AIport · <span data-job-status><?= e($j['status']) ?></span> · <?= e(time_ago($j['created_at'])) ?></div>
                        <?php endforeach; ?>
                        <form method="post" action="<?= url("$base/cartoon") ?>" class="space-y-2" data-loading="Membuat kartun 2D…">
                            <?= csrf_field() ?>
                            <label class="label">Foto sumber</label>
                            <select class="input" name="image_id">
                                <?php foreach ($images as $img): ?><option value="<?= (int) $img['id'] ?>"><?= e((Asset::IMAGE_KINDS[$img['kind']] ?? '') . ($img['label'] ? ' · ' . $img['label'] : '') . ' #' . $img['id']) ?></option><?php endforeach; ?>
                            </select>
                            <div class="flex flex-wrap gap-3 text-xs text-slate-300">
                                <label class="flex items-center gap-1"><input type="radio" name="mode" value="sheet" checked> Character sheet (depan/samping/belakang + ekspresi)</label>
                                <label class="flex items-center gap-1"><input type="radio" name="mode" value="portrait"> Satu gambar badan penuh</label>
                            </div>
                            <div class="flex flex-wrap gap-3 text-xs text-slate-300">
                                <?php if ($aiportReady): ?><label class="flex items-center gap-1"><input type="radio" name="provider" value="aiport" checked> AIport — Rp <?= number_format($aiportPrice, 0, ',', '.') ?></label><?php endif; ?>
                                <?php if ($geminiImage !== ''): ?><label class="flex items-center gap-1"><input type="radio" name="provider" value="gemini" <?= $aiportReady ? '' : 'checked' ?>> Gemini (<?= e($geminiImage) ?>, tagihan Google)</label><?php endif; ?>
                            </div>
                            <?php if ($aiportReady): ?>
                                <label class="flex items-start gap-2 text-xs text-slate-300"><input type="checkbox" name="agree" value="1" class="mt-0.5"> <span>Jika memilih AIport: saya setuju saldo AIport dipotong sekitar Rp <?= number_format($aiportPrice, 0, ',', '.') ?>.</span></label>
                            <?php endif; ?>
                            <button class="btn btn-primary text-sm" <?= ($aiportReady || $geminiImage !== '') ? '' : 'disabled' ?>>🎨 Jadikan kartun 2D</button>
                        </form>
                        <p class="text-[11px] text-slate-500">Hasil masuk galeri di atas (foto asli tidak diubah). Pilih yang paling mirip → <b>Jadikan utama</b> → <b>Kunci</b>. Gunakan foto diri sendiri / keluarga yang sudah memberi izin. <?= ($aiportReady || $geminiImage !== '') ? '' : 'Isi AIport key atau pilih model gambar Gemini di API Connections dulu.' ?></p>
                    </div>
                    <?php endif; ?>

                    <?php if ($images): ?>
                    <form method="post" action="<?= url("$base/describe") ?>" class="space-y-2 rounded-xl bg-ink-850 p-3 mt-3" data-loading="AI sedang membaca foto…">
                        <?= csrf_field() ?>
                        <div class="text-sm text-slate-200">✨ Isi deskripsi dari foto (Gemini)</div>
                        <select class="input" name="image_id">
                            <?php foreach ($images as $img): ?><option value="<?= (int) $img['id'] ?>"><?= e((Asset::IMAGE_KINDS[$img['kind']] ?? '') . ($img['label'] ? ' · ' . $img['label'] : '') . ' #' . $img['id']) ?></option><?php endforeach; ?>
                        </select>
                        <label class="flex items-center gap-2 text-xs text-slate-400"><input type="checkbox" name="overwrite" value="1"> Timpa field yang sudah terisi (default: hanya mengisi yang kosong)</label>
                        <button class="btn btn-secondary text-sm" <?= $aiReady ? '' : 'disabled' ?>>Isi dari foto</button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>

        <aside class="space-y-5">
            <section class="card p-5">
                <h3 class="section-title mb-3">Dipakai di proyek</h3>
                <ul class="space-y-1 text-sm mb-3">
                    <?php foreach ($projects as $p): ?><li><a class="text-accent-400 hover:text-accent-300" href="<?= url('/projects/' . $p['uuid']) ?>"><?= e($p['title']) ?></a></li><?php endforeach; ?>
                    <?php if (!$projects): ?><li class="text-slate-500">Belum dipakai.</li><?php endif; ?>
                </ul>
                <?php if ($allProjects): ?>
                    <form method="post" action="<?= url("$base/attach") ?>" class="flex gap-2">
                        <?= csrf_field() ?>
                        <select class="input text-xs" name="project_id">
                            <?php foreach ($allProjects as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['title']) ?></option><?php endforeach; ?>
                        </select>
                        <button class="btn btn-secondary text-xs">Pakai</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="card p-5">
                <h3 class="section-title mb-3">Riwayat</h3>
                <ul class="space-y-2 text-xs">
                    <?php foreach ($revisions as $r): ?>
                        <li><span class="text-slate-300"><?= e($r['reason']) ?></span><br><span class="text-slate-500"><?= e($r['display_name'] ?? '') ?> · <?= e(time_ago($r['created_at'])) ?></span></li>
                    <?php endforeach; ?>
                    <?php if (!$revisions): ?><li class="text-slate-500">Belum ada perubahan.</li><?php endif; ?>
                </ul>
                <p class="text-[11px] text-slate-600 mt-3">Setiap perubahan menyimpan salinan desain sebelumnya.</p>
            </section>

            <?php if (!$locked && !$a['archived_at']): ?>
                <form method="post" action="<?= url("$base/archive") ?>" data-confirm="Arsipkan <?= e($a['name']) ?>? Data & foto tetap tersimpan.">
                    <?= csrf_field() ?><button class="btn btn-ghost text-xs w-full justify-center">Arsipkan</button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</div>
