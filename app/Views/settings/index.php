<?php use App\Core\Catalog; ?>
<div class="grid lg:grid-cols-2 gap-6 max-w-6xl">
    <section class="card p-5 sm:p-6">
        <h2 class="section-title mb-4">Pengaturan Umum</h2>
        <form method="post" action="<?= url('/settings/general') ?>" class="space-y-4">
            <?= csrf_field() ?>
            <div>
                <label class="label" for="ar">Rasio default film baru</label>
                <select class="input" id="ar" name="default_aspect_ratio">
                    <?php foreach (Catalog::ASPECT_RATIOS as $k => $l): ?><option value="<?= $k ?>" <?= $settings['default_aspect_ratio'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label" for="lang">Bahasa default</label>
                <select class="input" id="lang" name="default_language">
                    <?php foreach (Catalog::LANGUAGES as $k => $l): ?><option value="<?= $k ?>" <?= $settings['default_language'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="label" for="mt">Model Gemini (teks)</label>
                    <input class="input" id="mt" name="gemini_model_text" value="<?= e($settings['gemini_model_text']) ?>" placeholder="kosong = pakai .env">
                </div>
                <div>
                    <label class="label" for="mi">Model Gemini (gambar)</label>
                    <input class="input" id="mi" name="gemini_model_image" value="<?= e($settings['gemini_model_image']) ?>" placeholder="opsional">
                </div>
            </div>
            <p class="text-[11px] text-slate-500">Model dapat diganti kapan saja tanpa mengubah kode. Dipakai mulai PHASE 2.</p>
            <button class="btn btn-primary">Simpan</button>
        </form>
    </section>

    <section class="card p-5 sm:p-6">
        <h2 class="section-title mb-1">Akun Owner</h2>
        <p class="text-sm text-slate-500 mb-4"><?= e($user['display_name']) ?> (<?= e($user['username']) ?>)</p>
        <form method="post" action="<?= url('/settings/password') ?>" class="space-y-4">
            <?= csrf_field() ?>
            <div><label class="label" for="cp">Password saat ini</label><input class="input" id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
            <div><label class="label" for="np">Password baru (min. 10 karakter)</label><input class="input" id="np" type="password" name="new_password" minlength="10" required autocomplete="new-password"></div>
            <div><label class="label" for="cf">Ulangi password baru</label><input class="input" id="cf" type="password" name="confirm_password" minlength="10" required autocomplete="new-password"></div>
            <button class="btn btn-secondary">Ganti Password</button>
        </form>
    </section>

    <section class="card p-5 sm:p-6 lg:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h2 class="section-title">Backup Database</h2>
                <p class="text-xs text-slate-500">Disimpan di <code>storage/backups/</code>. Buat backup sebelum memperbarui aplikasi. File media proyek ada di <code>storage/projects/</code> — salin folder itu juga.</p>
            </div>
            <div class="flex gap-2">
                <a href="<?= url('/audit-log') ?>" class="btn btn-ghost text-sm">Audit Log</a>
                <form method="post" action="<?= url('/settings/backup') ?>"><?= csrf_field() ?><button class="btn btn-primary text-sm">Buat Backup Sekarang</button></form>
            </div>
        </div>
        <?php if (!$backups): ?>
            <p class="text-sm text-slate-500">Belum ada backup.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>File</th><th>Ukuran</th><th>Waktu</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($backups, 0, 20) as $b): ?>
                        <tr>
                            <td class="font-mono text-xs"><?= e($b['name']) ?></td>
                            <td><?= e(human_bytes($b['size'])) ?></td>
                            <td><?= e(date('d M Y H:i', $b['time'])) ?></td>
                            <td class="text-right"><a class="text-accent-400 hover:text-accent-300 text-sm" href="<?= url('/settings/backup/' . $b['name']) ?>">Unduh</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
