<?php
$g = $gemini;
$u = $g['usage'];
$purposeLabel = [
    'script_idea' => 'Ide cerita', 'script_outline' => 'Outline', 'script_full' => 'Naskah',
    'script_revise_outline' => 'Revisi outline', 'script_revise_script' => 'Revisi naskah', 'list_models' => 'Tes koneksi',
    'asset_import' => 'Impor aset dari outline', 'asset_describe' => 'Baca foto aset', 'scene_image' => 'Gambar adegan',
];
?>
<div class="max-w-4xl space-y-6">
    <div class="rounded-xl border border-accent-500/20 bg-accent-500/5 text-sm text-slate-300 p-4">
        API key disimpan <b>hanya di file <code>.env</code> di server</b> dan tidak pernah dikirim ke browser.
        Untuk mengisi/mengganti key, jalankan di Termius:
        <code class="block mt-2 text-accent-300 break-all">cd /var/www/msa-film-studio && php bin/set-key.php gemini</code>
    </div>

    <section class="card p-5 sm:p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold text-white">Gemini API</h2>
                <p class="text-sm text-slate-400">AI Film Director — ide, outline, naskah, dialog (aktif sejak PHASE 2)</p>
            </div>
            <span class="badge <?= $g['configured'] ? 'badge-emerald' : 'badge-amber' ?>"><?= $g['configured'] ? 'Terkonfigurasi' : 'Belum diisi' ?></span>
        </div>

        <?php if ($g['configured']): ?>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-lg font-bold text-white"><?= (int) $u['n'] ?></div><div class="text-[11px] text-slate-500">Permintaan 30 hari</div></div>
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-lg font-bold text-emerald-300"><?= (int) $u['ok'] ?></div><div class="text-[11px] text-slate-500">Berhasil</div></div>
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-lg font-bold text-rose-300"><?= (int) $u['err'] ?></div><div class="text-[11px] text-slate-500">Gagal</div></div>
                <div class="rounded-xl bg-ink-850 p-3"><div class="text-lg font-bold text-white"><?= number_format((int) $u['tin'] + (int) $u['tout'], 0, ',', '.') ?></div><div class="text-[11px] text-slate-500">Token</div></div>
            </div>

            <div class="flex flex-wrap gap-2 items-center">
                <form method="post" action="<?= url('/api-connections/gemini/test') ?>"><?= csrf_field() ?><button class="btn btn-secondary text-sm">Tes koneksi & muat daftar model</button></form>
                <span class="text-xs text-slate-500">Tes ini gratis (tidak membuat teks).</span>
            </div>

            <form method="post" action="<?= url('/api-connections/gemini/model') ?>" class="space-y-2">
                <?= csrf_field() ?>
                <label class="label" for="model">Model untuk naskah</label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <?php if ($g['models']): ?>
                        <select class="input" id="model" name="model">
                            <?php foreach ($g['models'] as $m): ?><option value="<?= e($m) ?>" <?= $m === $g['model'] ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input class="input" id="model" name="model" value="<?= e($g['model']) ?>">
                    <?php endif; ?>
                    <button class="btn btn-primary text-sm justify-center">Simpan model</button>
                </div>
                <p class="text-[11px] text-slate-500">Aktif sekarang: <b class="text-slate-300"><?= e($g['model']) ?></b>. Model "flash" lebih cepat & hemat; "pro" lebih kuat tetapi lebih lambat dan kuotanya lebih kecil. Model ini juga dipakai untuk membaca foto referensi.</p>
            </form>

            <?php if ($g['models']): ?>
            <form method="post" action="<?= url('/api-connections/gemini/model') ?>" class="space-y-2">
                <?= csrf_field() ?><input type="hidden" name="which" value="fallback">
                <label class="label" for="fallback">Model cadangan <span class="text-slate-500 font-normal">(dipakai otomatis jika model utama penuh/limit)</span></label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <select class="input" id="fallback" name="model">
                        <option value="">— Tidak ada —</option>
                        <?php foreach ($g['models'] as $m): ?><option value="<?= e($m) ?>" <?= $m === $g['fallback'] ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-secondary text-sm justify-center">Simpan cadangan</button>
                </div>
            </form>

            <form method="post" action="<?= url('/api-connections/gemini/model') ?>" class="space-y-2">
                <?= csrf_field() ?><input type="hidden" name="which" value="image">
                <label class="label" for="imgmodel">Model gambar <span class="text-slate-500 font-normal">(opsional — untuk tombol "Buat gambar" di adegan)</span></label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <select class="input" id="imgmodel" name="model">
                        <option value="">— Tidak dipakai (unggah gambar dari Flow) —</option>
                        <?php foreach ($g['models'] as $m): if (!preg_match('/image|banana/i', $m)) continue; ?><option value="<?= e($m) ?>" <?= $m === $g['image'] ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-secondary text-sm justify-center">Simpan model gambar</button>
                </div>
                <p class="text-[11px] text-slate-500">Pembuatan gambar mungkin tidak tersedia di Free tier atau memakai kuota lebih besar.</p>
            </form>
            <?php endif; ?>

            <form method="post" action="<?= url('/api-connections/gemini/video') ?>" class="space-y-2 border-t border-white/5 pt-4" id="gemini-video">
                <?= csrf_field() ?>
                <label class="label">Video Gemini (Veo) — untuk tombol "Buat video (Gemini Veo)"</label>
                <div class="grid sm:grid-cols-3 gap-2">
                    <select class="input" name="video_model">
                        <?php foreach (\App\Services\Gemini::VIDEO_MODELS as $id => [$label, $price]): ?><option value="<?= e($id) ?>" <?= $id === \App\Services\Gemini::videoModel() ? 'selected' : '' ?>><?= e($label) ?> — $<?= $price['720p'] ?>/dtk</option><?php endforeach; ?>
                    </select>
                    <select class="input" name="video_resolution"><?php foreach (['720p', '1080p'] as $r): ?><option <?= $r === \App\Services\Gemini::videoResolution() ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
                    <input class="input" name="usd_rate" inputmode="numeric" value="<?= \App\Services\Gemini::usdRate() ?>" title="Kurs USD → Rp untuk perkiraan">
                </div>
                <button class="btn btn-secondary text-sm">Simpan pengaturan video</button>
                <p class="text-[11px] text-slate-500">Kolom ketiga = kurs USD→Rp untuk perkiraan biaya. Veo tidak punya kuota gratis: butuh billing Google aktif di AI Studio. Tanpa billing, permintaan ditolak (tidak ada biaya).</p>
            </form>

            <?php if ($g['recent']): ?>
                <div class="overflow-x-auto -mx-2">
                    <table class="table text-xs">
                        <thead><tr><th>Waktu</th><th>Tujuan</th><th>Status</th><th>Token</th><th>Durasi</th></tr></thead>
                        <tbody>
                        <?php foreach ($g['recent'] as $r): ?>
                            <tr>
                                <td class="whitespace-nowrap"><?= e(time_ago($r['created_at'])) ?></td>
                                <td><?= e($purposeLabel[$r['purpose']] ?? $r['purpose']) ?></td>
                                <td><?= $r['status'] === 'success' ? '<span class="text-emerald-400">OK</span>' : '<span class="text-rose-400" title="' . e($r['error']) . '">Gagal</span>' ?></td>
                                <td><?= $r['input_tokens'] !== null ? number_format((int) $r['input_tokens'] + (int) $r['output_tokens'], 0, ',', '.') : '—' ?></td>
                                <td><?= $r['duration_ms'] ? e(round($r['duration_ms'] / 1000, 1)) . ' dtk' : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <p class="text-[11px] text-slate-500">Pemakaian Gemini mengikuti kuota/tagihan akun Google Anda. Cek di <a class="text-accent-400" href="https://aistudio.google.com/" target="_blank" rel="noopener noreferrer">Google AI Studio ↗</a>.</p>
        <?php else: ?>
            <p class="text-sm text-slate-400">Isi key dengan perintah di atas, lalu muat ulang halaman ini.</p>
        <?php endif; ?>
    </section>

    <?php $a = $aiport; $rp = fn($v) => 'Rp ' . number_format((int) $v, 0, ',', '.'); ?>
    <section class="card p-5 sm:p-6 space-y-4" id="aiport">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <h2 class="font-semibold text-white">AIport</h2>
                <p class="text-sm text-slate-400">Gambar & video adegan otomatis (bayar per pemakaian, rupiah)</p>
            </div>
            <span class="badge <?= $a['configured'] ? 'badge-emerald' : 'badge-amber' ?>"><?= $a['configured'] ? 'Terkonfigurasi' : 'Belum diisi' ?></span>
        </div>
        <?php if (!$a['configured']): ?>
            <p class="text-sm text-slate-400">Isi key di Termius: <code class="text-accent-300 break-all">cd /var/www/msa-film-studio && php bin/set-key.php aiport</code></p>
        <?php else: ?>
            <div class="flex flex-wrap items-center gap-2">
                <form method="post" action="<?= url('/api-connections/aiport/balance') ?>"><?= csrf_field() ?><button class="btn btn-secondary text-sm">Cek saldo & koneksi</button></form>
                <span class="text-xs text-slate-500">Terpakai 30 hari: <?= $rp($a['spent30']) ?></span>
                <?php $pollOk = $a['pollLast'] && (time() - strtotime($a['pollLast'])) < 300; ?>
                <span class="text-xs <?= $pollOk ? 'text-emerald-300' : 'text-amber-300' ?>">
                    Pengecek hasil otomatis: <?= $pollOk ? 'aktif (' . e(time_ago($a['pollLast'])) . ')' : 'belum aktif — jalankan deploy/update.sh sekali lagi' ?>
                </span>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= url('/api-connections/aiport') ?>" class="grid sm:grid-cols-2 gap-3">
            <?= csrf_field() ?>
            <div>
                <label class="label">Model gambar</label>
                <select class="input" name="image_model">
                    <?php foreach (\App\Services\AIport::IMAGE_MODELS as $id => [$label, , $price]): ?><option value="<?= e($id) ?>" <?= $id === $a['imageModel'] ? 'selected' : '' ?>><?= e($label) ?> — <?= $rp($price['1k']) ?>/gambar</option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label">Resolusi gambar</label>
                <select class="input" name="image_resolution"><?php foreach (['1k', '2k', '4k'] as $r): ?><option <?= $r === $a['imageRes'] ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
            </div>
            <div>
                <label class="label">Model video</label>
                <select class="input" name="video_model">
                    <?php foreach (\App\Services\AIport::VIDEO_MODELS as $id => [$label, , $price]): ?><option value="<?= e($id) ?>" <?= $id === $a['videoModel'] ? 'selected' : '' ?>><?= e($label) ?> — mulai <?= $rp(min($price)) ?>/dtk</option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label">Resolusi video</label>
                <select class="input" name="video_resolution"><?php foreach (['480p', '720p', '1080p'] as $r): ?><option <?= $r === $a['videoRes'] ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select>
            </div>
            <div class="sm:col-span-2 flex items-center gap-3">
                <button class="btn btn-primary text-sm">Simpan pengaturan AIport</button>
                <span class="text-[11px] text-slate-500">Tarif dari aiport.id/pricing (14 Des 2026), dipakai untuk perkiraan.</span>
            </div>
        </form>
        <?php if ($a['jobs']): ?>
            <div class="overflow-x-auto -mx-2">
                <table class="table text-xs">
                    <thead><tr><th>Waktu</th><th>Adegan</th><th>Jenis</th><th>Status</th><th>Biaya</th></tr></thead>
                    <tbody>
                    <?php foreach ($a['jobs'] as $j): ?>
                        <tr>
                            <td class="whitespace-nowrap"><?= e(time_ago($j['created_at'])) ?></td>
                            <td><?= $j['scene_number'] !== null ? (int) $j['scene_number'] : '—' ?></td>
                            <td><?= $j['kind'] === 'video' ? 'Video' : 'Gambar' ?></td>
                            <td><?= e(['imported' => 'Selesai', 'failed' => 'Gagal', 'done' => 'Mengunduh', 'processing' => 'Diproses', 'pending' => 'Antre'][$j['status']] ?? $j['status']) ?><?php if ($j['error']): ?><div class="text-[10px] text-rose-300 max-w-[14rem] break-words"><?= e(mb_substr($j['error'], 0, 160)) ?></div><?php endif; ?></td>
                            <td><?= $j['credits_used'] !== null ? $rp($j['credits_used']) : '±' . $rp($j['estimated_idr']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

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
