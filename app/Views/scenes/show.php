<?php
use App\Core\View;
use App\Models\Asset;
use App\Models\Scene;

$base = '/projects/' . $p['uuid'];
$sb = $base . '/scenes/' . $s['id'];
$ratioCls = ['9:16' => 'aspect-[9/16]', '16:9' => 'aspect-video', '1:1' => 'aspect-square'][$p['aspect_ratio']] ?? 'aspect-video';
$st = $s['status'];
$statusForm = function (string $action, string $label, string $cls, string $confirm = '') use ($sb) {
    echo '<form method="post" action="' . url($sb . '/status') . '"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><button class="btn ' . $cls . ' text-sm">' . e($label) . '</button></form>';
};
?>
<div class="max-w-5xl">
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <a href="<?= url($base . '/storyboard') ?>" class="text-slate-400 hover:text-white">← Storyboard</a>
        <span class="flex-1"></span>
        <?php if ($prev): ?><a class="tab" href="<?= url($base . '/scenes/' . $prev['id']) ?>">‹ <?= (int) $prev['scene_number'] ?></a><?php endif; ?>
        <span class="tab tab-active">Adegan <?= (int) $s['scene_number'] ?></span>
        <?php if ($next): ?><a class="tab" href="<?= url($base . '/scenes/' . $next['id']) ?>"><?= (int) $next['scene_number'] ?> ›</a><?php endif; ?>
    </div>

    <section class="card p-5 mb-5 space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xl font-bold text-white">Adegan <?= (int) $s['scene_number'] ?></h2>
            <?php View::partial('scene_badge', ['status' => $st]); ?>
            <span class="text-xs text-slate-500"><?= (int) $s['duration_sec'] ?> dtk · versi <?= (int) $s['version'] ?></span>
        </div>
        <?php if ($s['heading']): ?><p class="text-xs font-mono text-slate-400"><?= e($s['heading']) ?></p><?php endif; ?>
        <?php if ($st === 'revision_required' && $s['revision_note']): ?>
            <p class="rounded-lg bg-violet-500/10 text-violet-200 text-sm px-3 py-2">Catatan revisi: <?= e($s['revision_note']) ?></p>
        <?php endif; ?>
        <?php if (!$editable && !$p['archived_at']): ?>
            <p class="text-xs text-slate-500">🔒 Adegan ini terkunci (<?= e(Scene::STATUSES[$st][0]) ?>). Isi, gambar, dan prompt tidak berubah otomatis. Gunakan "Minta revisi" untuk membukanya — adegan lain tidak terpengaruh.</p>
        <?php endif; ?>
        <?php if (!$p['archived_at']): ?>
        <div class="flex flex-wrap gap-2 pt-1">
            <?php if (in_array($st, ['draft', 'revision_required'], true)) { $statusForm('approve', '✓ Setujui & kunci adegan', 'btn-primary', 'Setujui adegan ini? Setelah disetujui, isi dan prompt-nya dikunci.'); $statusForm('submit', 'Ajukan untuk ditinjau', 'btn-ghost'); } ?>
            <?php if ($st === 'waiting_approval') { $statusForm('approve', '✓ Setujui & kunci adegan', 'btn-primary'); } ?>
            <?php if ($st === 'approved') { $statusForm('generating', '▶ Tandai: sedang dibuat di Google Flow', 'btn-secondary'); } ?>
            <?php if ($st === 'generating') { $statusForm('cancel_generating', 'Batal (kembali ke Disetujui)', 'btn-ghost'); } ?>
        </div>
        <?php if (in_array($st, ['waiting_approval', 'approved', 'generating', 'completed'], true)): ?>
            <details class="rounded-xl bg-ink-850 p-3">
                <summary class="cursor-pointer text-sm text-slate-300">↺ Minta revisi adegan ini…</summary>
                <form method="post" action="<?= url($sb . '/status') ?>" class="mt-3 space-y-2">
                    <?= csrf_field() ?><input type="hidden" name="action" value="revise">
                    <textarea class="input min-h-16" name="note" required minlength="3" maxlength="1000" placeholder="Apa yang perlu diubah? mis. ekspresi Mikwo kurang malu-malu"></textarea>
                    <button class="btn btn-secondary text-sm">Buka untuk revisi</button>
                </form>
            </details>
        <?php endif; ?>
        <form method="post" action="<?= url($base . '/scenes/insert') ?>" data-confirm="Tambah adegan baru setelah Adegan <?= (int) $s['scene_number'] ?>? Adegan sesudahnya hanya bergeser nomor; isinya tidak berubah.">
            <?= csrf_field() ?><input type="hidden" name="after" value="<?= (int) $s['scene_number'] ?>">
            <button class="btn btn-ghost text-xs">＋ Tambah adegan setelah adegan ini</button>
        </form>
        <?php endif; ?>
    </section>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-5">
        <div class="space-y-5 min-w-0">
            <section class="card p-5 space-y-3" id="gambar">
                <h3 class="section-title">Gambar referensi (Image Studio)</h3>
                <div class="grid sm:grid-cols-[220px_1fr] gap-4">
                    <div class="relative <?= $ratioCls ?> rounded-xl overflow-hidden bg-gradient-to-br from-ink-800 to-ink-900">
                        <?php if ($s['image_id']): ?>
                            <img src="<?= url('/media/scene/' . $s['id'] . '/' . $s['image_id']) ?>" alt="" class="absolute inset-0 w-full h-full object-cover">
                        <?php else: ?>
                            <div class="absolute inset-0 grid place-items-center text-xs text-slate-500 p-4 text-center">Belum ada gambar</div>
                        <?php endif; ?>
                    </div>
                    <div class="space-y-3 text-sm">
                        <?php if ($editable): ?>
                            <form method="post" enctype="multipart/form-data" action="<?= url($sb . '/image') ?>" class="space-y-2 rounded-xl bg-ink-850 p-3">
                                <?= csrf_field() ?>
                                <div class="text-slate-200">Unggah gambar dari Google Flow</div>
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required class="file-input">
                                <p class="text-[11px] text-slate-500">Salin "Prompt gambar" di bawah ke Flow, buat gambarnya, lalu unggah hasil terbaik di sini. Maks <?= (int) $maxMb ?> MB.</p>
                                <button class="btn btn-secondary text-sm">Unggah</button>
                            </form>
                            <?php if ($imageModel): ?>
                                <form method="post" action="<?= url($sb . '/image/ai') ?>" class="rounded-xl bg-ink-850 p-3 space-y-2" data-loading="AI sedang menggambar adegan…">
                                    <?= csrf_field() ?>
                                    <div class="text-slate-200">✨ Buat gambar dengan Gemini</div>
                                    <p class="text-[11px] text-slate-500">Model: <?= e($imageModel) ?>. Foto utama karakter/lokasi/properti adegan ini ikut dikirim sebagai referensi. Memakai kuota Gemini.</p>
                                    <button class="btn btn-secondary text-sm">Buat gambar</button>
                                </form>
                            <?php else: ?>
                                <p class="text-[11px] text-slate-500">Ingin membuat gambar langsung dari aplikasi? Pilih "Model gambar" di API Connections (opsional).</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ($s['image_id'] && !$p['archived_at']): ?>
                    <div class="rounded-xl p-3 space-y-2 text-sm <?= !$review ? 'bg-ink-850' : ($review['status'] === 'ok' ? 'bg-emerald-400/10 border border-emerald-400/30' : 'bg-amber-400/10 border border-amber-400/40') ?>" id="periksa">
                        <div class="font-semibold text-slate-100">🔍 Pemeriksa Gambar AI
                            <?php if ($review): ?><span class="<?= $review['status'] === 'ok' ? 'text-emerald-300' : 'text-amber-300' ?>"><?= $review['status'] === 'ok' ? '— lolos ✓' : '— ' . count($review['issues']) . ' masalah ⚠' ?></span><?php endif; ?>
                        </div>
                        <?php if ($review): ?>
                            <?php if ($review['summary'] !== ''): ?><p class="text-xs text-slate-300"><?= e($review['summary']) ?></p><?php endif; ?>
                            <?php foreach ($review['issues'] as $i): ?><div class="text-xs text-amber-200">⚠ <?= e($i) ?></div><?php endforeach; ?>
                            <p class="text-[11px] text-slate-500">Diperiksa <?= e(time_ago($review['at'])) ?> · biaya ±Rp <?= number_format($review['cost'], 0, ',', '.') ?></p>
                            <?php if ($review['status'] !== 'ok'): ?><p class="text-[11px] text-slate-400">Perbaiki dengan "Minta revisi" → buat ulang gambar, atau pilih gambar lain di galeri lalu periksa lagi.</p><?php endif; ?>
                        <?php else: ?>
                            <p class="text-xs text-slate-400">Gemini melihat gambar ini dan mencocokkannya dengan isi adegan: jari, benda benar-benar digenggam, pembagian tangan, tutup panci, properti dobel, serta latar belakang &amp; tokoh harus sama dengan foto referensi. Video mengikuti gambar — periksa dulu supaya tidak membayar video dari gambar yang cacat.</p>
                        <?php endif; ?>
                        <?php if ($reviewReady): ?>
                            <form method="post" action="<?= url($sb . '/image/review') ?>" data-loading="Gemini sedang memeriksa gambar… (10–40 detik)" class="space-y-2">
                                <?= csrf_field() ?>
                                <label class="flex items-start gap-2 text-xs text-slate-300">
                                    <input type="checkbox" name="agree_cost" value="1" required class="mt-0.5">
                                    <span>Saya setuju biaya ±Rp <?= number_format($reviewEst, 0, ',', '.') ?> ditagih ke akun Google (billing Gemini).</span>
                                </label>
                                <button class="btn btn-secondary text-xs"><?= $review ? 'Periksa ulang' : 'Periksa gambar' ?> (±Rp <?= number_format($reviewEst, 0, ',', '.') ?>)</button>
                            </form>
                        <?php else: ?>
                            <p class="text-[11px] text-slate-500">Isi Gemini API key di Koneksi API untuk memakai pemeriksa ini.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if (count($images) > 1): ?>
                    <div class="grid grid-cols-4 sm:grid-cols-6 gap-2">
                        <?php foreach ($images as $img): ?>
                            <div class="space-y-1">
                                <img src="<?= url('/media/scene/' . $s['id'] . '/' . $img['id']) ?>" alt="" class="w-full aspect-square object-cover rounded-lg border <?= (int) $img['id'] === (int) $s['image_id'] ? 'border-accent-500' : 'border-white/5' ?>" loading="lazy">
                                <div class="text-[10px] text-slate-500"><?= $img['source'] === 'ai' ? 'AI' : 'Unggahan' ?></div>
                                <?php if ($editable && (int) $img['id'] !== (int) $s['image_id']): ?>
                                    <form method="post" action="<?= url($sb . '/image/' . $img['id'] . '/use') ?>"><?= csrf_field() ?><button class="text-[10px] text-accent-400">Pakai</button></form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <?php if (!$p['archived_at']): ?>
            <section class="card p-5 space-y-3" id="komentar">
                <h3 class="section-title">💬 Komentar netizen (opsional)</h3>
                <p class="text-[11px] text-slate-500">Gelembung komentar gaya TikTok ditempel di atas video saat "6. Jadi film" — huruf rapi, tidak digambar AI, tanpa biaya. Bisa diubah walau adegan terkunci.</p>
                <form method="post" action="<?= url($sb . '/comment') ?>" class="space-y-2">
                    <?= csrf_field() ?>
                    <div class="grid grid-cols-[1fr_90px] gap-2">
                        <div><label class="label">Nama akun</label><input class="input" name="comment_user" value="<?= e((string) ($s['comment_user'] ?? '')) ?>" placeholder="mis. Hafis Indri"></div>
                        <div><label class="label">Tampil (dtk)</label><input class="input" name="comment_until" inputmode="decimal" value="<?= $s['comment_until'] !== null && isset($s['comment_until']) ? e((string) (float) $s['comment_until']) : '' ?>" placeholder="semua"></div>
                    </div>
                    <div><label class="label">Isi komentar</label><textarea class="input min-h-16" name="comment_text" maxlength="300" placeholder="Kosongkan untuk menghapus"><?= e((string) ($s['comment_text'] ?? '')) ?></textarea></div>
                    <button class="btn btn-secondary text-sm">Simpan komentar</button>
                </form>
                <?php if (!empty($s['comment_text'])): ?>
                    <div class="rounded-xl bg-white text-slate-900 p-3 max-w-xs shadow">
                        <div class="text-[11px] text-slate-500">Membalas komentar <?= e((string) $s['comment_user']) ?></div>
                        <div class="text-sm font-semibold"><?= e((string) $s['comment_text']) ?></div>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="card p-5 space-y-3" id="ai">
                <h3 class="section-title">⚡ Produksi otomatis (AIport / Gemini)</h3>
                <?php foreach ($aiJobs as $j): ?>
                    <div class="rounded-xl bg-ink-850 p-3 text-sm flex items-center gap-3" data-job-poll="<?= url($base . '/ai/jobs/' . $j['id']) ?>">
                        <span class="spinner !h-5 !w-5 !border-2" data-job-spinner></span>
                        <span class="flex-1"><?= $j['kind'] === 'video' ? 'Video' : 'Gambar' ?> sedang dibuat <?= $j['provider'] === 'gemini' ? 'Gemini' : 'AIport' ?> (<?= e($j['model']) ?>) · <span data-job-status><?= e($j['status']) ?></span></span>
                        <span class="text-[11px] text-slate-500 text-right">±Rp <?= number_format((int) $j['estimated_idr'], 0, ',', '.') ?><br>dikirim <?= e(time_ago($j['created_at'])) ?></span>
                    </div>
                <?php endforeach; ?>
                <?php if ($s['video_path']): ?>
                    <div class="space-y-1">
                        <div class="text-xs text-slate-500">Video adegan</div>
                        <video controls playsinline preload="metadata" class="w-full max-w-xs rounded-xl bg-black" src="<?= url('/media/scene-video/' . $s['id']) ?>"></video>
                    </div>
                <?php endif; ?>
                <?php if (!$p['archived_at']): ?>
                <div class="flex flex-wrap gap-2">
                    <?php if ($editable): ?>
                        <a class="btn btn-secondary text-sm" href="<?= url($base . '/ai/confirm?kind=image&scene=' . $s['id'] . ($s['image_id'] ? '&regen=1' : '')) ?>">🖼️ <?= $s['image_id'] ? 'Buat ulang gambar' : 'Buat gambar' ?> (AIport)</a>
                    <?php endif; ?>
                    <?php if (in_array($st, ['approved', 'completed'], true) && $s['image_id']): ?>
                        <a class="btn btn-primary text-sm" href="<?= url($base . '/ai/confirm?kind=video&scene=' . $s['id'] . ($s['video_path'] ? '&regen=1' : '')) ?>">🎬 <?= $s['video_path'] ? 'Buat ulang video' : 'Buat video' ?> (AIport)</a>
                        <a class="btn btn-secondary text-sm" href="<?= url($base . '/ai/confirm?kind=video&provider=gemini&scene=' . $s['id'] . ($s['video_path'] ? '&regen=1' : '')) ?>">🎬 <?= $s['video_path'] ? 'Buat ulang video' : 'Buat video' ?> (Gemini Veo)</a>
                    <?php endif; ?>
                </div>
                <p class="text-[11px] text-slate-500">
                    <?= $editable ? 'Gambar dibuat dari "Prompt gambar" + foto utama aset sebagai referensi. ' : '' ?>
                    Video hanya untuk adegan yang sudah disetujui dan punya gambar. Selalu ada perkiraan biaya & persetujuan dulu.
                </p>
                <?php endif; ?>
            </section>

            <section class="card p-5 space-y-3">
                <h3 class="section-title">Isi adegan</h3>
                <div class="text-sm space-y-3">
                    <div><div class="text-slate-500 text-xs">Visual</div><div class="text-slate-200"><?= e($s['visual_description'] ?: '—') ?></div></div>
                    <?php if ($s['camera']): ?><div><div class="text-slate-500 text-xs">Kamera</div><div class="text-slate-200"><?= e($s['camera']) ?></div></div><?php endif; ?>
                    <?php if ($s['sound']): ?><div><div class="text-slate-500 text-xs">Suara</div><div class="text-slate-200"><?= e($s['sound']) ?></div></div><?php endif; ?>
                    <?php if ($s['dlg']): ?>
                        <div>
                            <div class="text-slate-500 text-xs mb-1">Dialog (persis dari naskah)</div>
                            <?php foreach ($s['dlg'] as $d): ?>
                                <p class="text-slate-100"><b class="text-accent-300"><?= e($d['speaker']) ?></b><?= $d['emotion'] !== '' ? ' <span class="text-slate-500">(' . e($d['emotion']) . ')</span>' : '' ?>: “<?= e($d['line']) ?>”</p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($s['narration']): ?><div><div class="text-slate-500 text-xs">Narasi</div><div class="text-slate-200"><?= e($s['narration']) ?></div></div><?php endif; ?>
                </div>
            </section>

            <section class="card p-5 space-y-4" id="prompts">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="section-title">Prompt untuk Google Flow</h3>
                    <?php if ($editable): ?>
                        <form method="post" action="<?= url($sb . '/rebuild') ?>"><?= csrf_field() ?><button class="btn btn-ghost text-xs">↻ Susun ulang dari data terbaru</button></form>
                    <?php endif; ?>
                </div>
                <p class="text-[11px] text-slate-500">Disusun otomatis: isi adegan + deskripsi tetap karakter, lokasi, dan properti (disalin apa adanya dari Studio).<?= $editable ? '' : ' Terkunci bersama adegan.' ?></p>
                <div>
                    <div class="flex items-center justify-between mb-1"><span class="text-sm text-slate-300">Prompt gambar</span><button type="button" class="btn btn-secondary text-xs" data-copy="#p-img">Salin</button></div>
                    <div id="p-img" class="script-text text-xs"><?= e($s['image_prompt'] ?: '—') ?></div>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1"><span class="text-sm text-slate-300">Prompt video</span><button type="button" class="btn btn-secondary text-xs" data-copy="#p-vid">Salin</button></div>
                    <div id="p-vid" class="script-text text-xs"><?= e($s['video_prompt'] ?: '—') ?></div>
                </div>
                <a href="https://labs.google/fx/tools/flow" target="_blank" rel="noopener noreferrer" class="btn btn-ghost text-xs">Buka Google Flow ↗</a>
            </section>

            <?php if ($editable): ?>
            <section class="card p-5" id="edit">
                <details<?= ($st === 'draft' && !$s['visual_description']) ? ' open' : '' ?>>
                    <summary class="cursor-pointer section-title">✏️ Sunting adegan ini</summary>
                    <form method="post" action="<?= url($sb) ?>" class="space-y-4 mt-4">
                        <?= csrf_field() ?>
                        <div class="grid sm:grid-cols-[1fr_120px] gap-3">
                            <div><label class="label">Judul</label><input class="input" name="title" value="<?= e($s['title']) ?>" maxlength="200"></div>
                            <div><label class="label">Durasi (dtk)</label><input class="input" type="number" min="2" max="60" name="duration_sec" value="<?= (int) $s['duration_sec'] ?>"></div>
                        </div>
                        <div><label class="label">Tempat — Waktu</label><input class="input" name="heading" value="<?= e((string) $s['heading']) ?>" maxlength="255" placeholder="mis. Garang Rumah Rakit — Sore Hari / Senja / Menjelang Magrib / Malam"></div>
                        <div>
                            <label class="label">Lokasi</label>
                            <select class="input" name="location_asset_id">
                                <option value="">— tidak ada —</option>
                                <?php foreach ($projectAssets['location'] as $a): ?><option value="<?= (int) $a['id'] ?>" <?= (int) $a['id'] === (int) $s['location_asset_id'] ? 'selected' : '' ?>><?= e($a['name']) ?><?= $a['is_locked'] ? ' 🔒' : '' ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <span class="label">Karakter & properti yang tampil</span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                                <?php foreach (['character', 'prop'] as $t): foreach ($projectAssets[$t] as $a): ?>
                                    <label class="flex items-center gap-2 text-sm text-slate-300 py-0.5"><input type="checkbox" name="asset_ids[]" value="<?= (int) $a['id'] ?>" <?= in_array((int) $a['id'], $assetIds, true) ? 'checked' : '' ?>> <?= e($a['name']) ?> <span class="text-[10px] text-slate-500"><?= e(Asset::TYPES[$t]['label']) ?><?= $a['is_locked'] ? ' 🔒' : '' ?></span></label>
                                <?php endforeach; endforeach; ?>
                            </div>
                        </div>
                        <div><label class="label">Visual (yang terlihat)</label><textarea class="input min-h-24" name="visual_description"><?= e($s['visual_description']) ?></textarea></div>
                        <div><label class="label">Aksi untuk video</label><textarea class="input min-h-20" name="character_action"><?= e($s['character_action']) ?></textarea></div>
                        <div class="grid sm:grid-cols-2 gap-3">
                            <div><label class="label">Kamera</label><input class="input" name="camera" value="<?= e($s['camera']) ?>"></div>
                            <div><label class="label">Suasana</label><input class="input" name="mood" value="<?= e($s['mood']) ?>" placeholder="mis. hangat, lucu"></div>
                        </div>
                        <div><label class="label">Suara latar</label><input class="input" name="sound" value="<?= e($s['sound']) ?>"></div>
                        <div>
                            <label class="label">Dialog</label>
                            <textarea class="input min-h-24 font-mono text-xs" name="dialogue" placeholder='MIKWO (bangga): "kalimat"'><?= e(Scene::dialogueText($s['dlg'])) ?></textarea>
                            <p class="text-[11px] text-slate-500 mt-1">Satu baris per ucapan: NAMA (emosi): "kalimat". Kata-kata disimpan persis seperti yang Anda tulis.</p>
                        </div>
                        <div><label class="label">Narasi</label><textarea class="input min-h-16" name="narration"><?= e($s['narration']) ?></textarea></div>
                        <details class="rounded-xl bg-ink-850 p-3">
                            <summary class="cursor-pointer text-sm text-slate-300">Sunting prompt manual (lanjutan)</summary>
                            <div class="space-y-3 mt-3">
                                <div><label class="label">Prompt gambar</label><textarea class="input min-h-40 font-mono text-xs" name="image_prompt"><?= e($s['image_prompt']) ?></textarea></div>
                                <div><label class="label">Prompt video</label><textarea class="input min-h-40 font-mono text-xs" name="video_prompt"><?= e($s['video_prompt']) ?></textarea></div>
                            </div>
                        </details>
                        <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" name="rebuild" value="1" checked> Susun ulang prompt otomatis setelah disimpan</label>
                        <button class="btn btn-primary">Simpan adegan</button>
                    </form>
                </details>
            </section>
            <?php endif; ?>
        </div>

        <aside class="space-y-5">
            <section class="card p-5">
                <h3 class="section-title mb-3">Aset di adegan ini</h3>
                <?php $any = false; foreach ($assets as $t => $list): foreach ($list as $a): $any = true; ?>
                    <a href="<?= url('/' . Asset::TYPES[$t]['slug'] . '/' . $a['id']) ?>" class="flex items-center gap-2 py-1.5 text-sm">
                        <?php if ($a['main_image_id']): ?><img src="<?= url('/media/asset/' . $a['id'] . '/' . $a['main_image_id']) ?>" alt="" class="w-9 h-9 rounded-lg object-cover"><?php else: ?><span class="w-9 h-9 rounded-lg bg-white/5"></span><?php endif; ?>
                        <span class="min-w-0"><span class="block text-slate-200 truncate"><?= e($a['name']) ?></span><span class="block text-[10px] <?= $a['is_locked'] ? 'text-emerald-400' : 'text-amber-400' ?>"><?= e(Asset::TYPES[$t]['label']) ?> · <?= $a['is_locked'] ? '🔒 terkunci' : 'belum dikunci' ?></span></span>
                    </a>
                <?php endforeach; endforeach; ?>
                <?php if (!$any): ?><p class="text-sm text-slate-500">Belum ada aset terpasang.</p><?php endif; ?>
            </section>
            <section class="card p-5">
                <h3 class="section-title mb-3">Riwayat adegan</h3>
                <ul class="space-y-2 text-xs">
                    <?php foreach ($versions as $v): ?>
                        <li><span class="text-slate-300"><?= e($v['reason']) ?></span><br><span class="text-slate-500">v<?= (int) $v['version'] ?> · <?= e($v['display_name'] ?? '') ?> · <?= e(time_ago($v['created_at'])) ?></span></li>
                    <?php endforeach; ?>
                    <?php if (!$versions): ?><li class="text-slate-500">Belum ada perubahan.</li><?php endif; ?>
                </ul>
            </section>
        </aside>
    </div>
</div>
