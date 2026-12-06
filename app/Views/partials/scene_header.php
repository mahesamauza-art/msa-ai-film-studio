<?php
use App\Models\Scene;

$base = '/projects/' . $p['uuid'];
$target = (int) $p['target_duration_sec'];
$g = \App\Services\ProjectGuide::build($p);
$high = array_filter($g['issues'], fn($i) => $i[0] === 'high');
?>
<?php if ($g['issues'] || $g['next']): ?>
    <a href="<?= url($base . '#panduan') ?>" class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border <?= $high ? 'border-rose-500/30 bg-rose-500/10' : 'border-white/10 bg-white/[0.03]' ?> px-4 py-3 text-sm">
        <?php if ($g['issues']): ?><span class="<?= $high ? 'text-rose-200' : 'text-amber-200' ?>">⚠️ <?= count($g['issues']) ?> hal perlu dibereskan agar konsisten</span><?php endif; ?>
        <?php if ($g['next']): ?><span class="text-slate-300">· Berikutnya: <b class="text-white"><?= e($g['next']['label']) ?></b></span><?php endif; ?>
        <span class="ml-auto text-accent-300">Lihat panduan →</span>
    </a>
<?php endif; ?>
<section class="card p-5 mb-5 space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-white"><?= e($p['title']) ?></h2>
            <p class="text-xs text-slate-500"><?= count($scenes) ?> adegan · total <?= (int) $total ?> dtk dari target <?= $target ?> dtk · <?= e($p['aspect_ratio']) ?></p>
        </div>
        <?php if (!$p['archived_at']): ?>
            <?php if ($script): ?>
                <form method="post" action="<?= url($base . '/scenes/breakdown') ?>" data-confirm="<?= $scenes ? 'Perbarui adegan dari naskah v' . (int) $script['version'] . '? Hanya adegan berstatus Draft/Perlu revisi yang diperbarui; adegan yang sudah disetujui TIDAK diubah.' : 'Pecah naskah v' . (int) $script['version'] . ' menjadi adegan?' ?>">
                    <?= csrf_field() ?>
                    <button class="btn <?= $scenes ? 'btn-secondary' : 'btn-primary' ?> text-sm"><?= $scenes ? '↻ Perbarui dari naskah v' : '✂️ Pecah naskah v' ?><?= (int) $script['version'] ?> jadi adegan</button>
                </form>
            <?php else: ?>
                <a href="<?= url($base . '/script?tab=script') ?>" class="btn btn-secondary text-sm">Setujui naskah dulu →</a>
            <?php endif; ?>
            <a href="<?= url($base . '/scenes/import') ?>" class="btn btn-secondary text-sm">🤖 Asisten Film / Impor</a>
        <?php endif; ?>
    </div>

    <?php if ($scenes): ?>
        <div class="flex h-3 rounded-full overflow-hidden bg-white/5" title="Timeline adegan">
            <?php
            $colors = ['draft' => 'bg-slate-500', 'waiting_approval' => 'bg-amber-500', 'approved' => 'bg-emerald-500', 'generating' => 'bg-sky-500', 'completed' => 'bg-indigo-500', 'revision_required' => 'bg-violet-500'];
            $sum = max(1, $total);
            foreach ($scenes as $s): ?>
                <a href="<?= url($base . '/scenes/' . $s['id']) ?>" class="scene-seg <?= $colors[$s['status']] ?> border-r border-ink-950" data-flex="<?= (int) $s['duration_sec'] ?>" title="Adegan <?= (int) $s['scene_number'] ?> · <?= (int) $s['duration_sec'] ?> dtk"></a>
            <?php endforeach; ?>
        </div>
        <div class="flex flex-wrap gap-2 text-[11px]">
            <?php foreach (Scene::STATUSES as $k => [$label, $c]): if (!$counts[$k]) continue; ?>
                <span class="badge badge-<?= $c ?>"><?= e($label) ?>: <?= (int) $counts[$k] ?></span>
            <?php endforeach; ?>
        </div>
        <?php if (!$p['archived_at']):
            $aiBudget = \App\Services\AiProduction::budget((int) $p['id']);
            $aiSpent = \App\Services\AiProduction::spent((int) $p['id']); ?>
            <div class="rounded-xl bg-ink-850 p-3 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="text-slate-300 font-medium">⚡ Produksi otomatis</span>
                    <span class="text-slate-500">Anggaran AI: Rp <?= number_format($aiSpent, 0, ',', '.') ?> / <?= $aiBudget > 0 ? 'Rp ' . number_format($aiBudget, 0, ',', '.') : 'belum diatur' ?></span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="<?= url($base . '/ai/confirm?kind=image&scene=all') ?>" class="btn btn-primary text-xs">🖼️ Gambar semua adegan</a>
                    <a href="<?= url($base . '/ai/confirm?kind=video&scene=all') ?>" class="btn btn-secondary text-xs">🎬 Video adegan disetujui</a>
                </div>

                <?php
                $mId = \App\Services\AiProduction::masterSceneId((int) $p['id']);
                $alw = \App\Services\AiProduction::alwaysMap((int) $p['id']);
                $pa = \App\Models\Asset::forProject((int) $p['id']);
                $pAssets = array_merge($pa['character'], $pa['prop']);
                $withImg = array_filter($scenes, fn($s) => $s['image_id']);
                $nApproved = count(array_filter($scenes, fn($s) => in_array($s['status'], ['approved', 'waiting_approval'], true) && !$s['video_path']));
                ?>
                <details class="text-xs rounded-lg border border-white/10 p-2" <?= ($mId || $alw) ? '' : 'open' ?>>
                    <summary class="cursor-pointer text-slate-200 font-medium">🎯 Konsistensi film <?= $mId ? '· master latar: adegan ' . (int) (array_values(array_filter($scenes, fn($s) => (int) $s['id'] === $mId))[0]['scene_number'] ?? 0) : '· belum diatur' ?></summary>
                    <form method="post" action="<?= url($base . '/ai/consistency') ?>" class="mt-3 space-y-3">
                        <?= csrf_field() ?>
                        <div>
                            <label class="label">Master latar (gambar contoh tempat untuk semua adegan)</label>
                            <select name="master_scene" class="input text-xs">
                                <option value="0">— tidak ada —</option>
                                <?php foreach ($withImg as $s): ?>
                                    <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $mId ? 'selected' : '' ?>>Adegan <?= (int) $s['scene_number'] ?> — <?= e(mb_substr((string) $s['visual_description'], 0, 50)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-[11px] text-slate-500 mt-1">Pilih gambar adegan yang tempat &amp; latarnya paling benar. Gambar itu dikirim sebagai referensi pertama: bangunan, warna, perabot, dan pemandangan ditiru persis; sudut kamera, waktu, dan cahaya tetap mengikuti tiap adegan.</p>
                        </div>
                        <?php if ($pAssets): ?>
                            <div class="space-y-2">
                                <div class="label">Selalu ada di setiap adegan (walau tidak disebut naskah)</div>
                                <?php foreach ($pAssets as $a): $on = array_key_exists((int) $a['id'], $alw) || array_key_exists((string) $a['id'], $alw); ?>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="flex items-center gap-1 min-w-36"><input type="checkbox" name="always[<?= (int) $a['id'] ?>]" value="1" <?= $on ? 'checked' : '' ?>> <span class="text-slate-200"><?= e($a['name']) ?></span></label>
                                        <input class="input text-xs flex-1 min-w-40" name="note[<?= (int) $a['id'] ?>]" value="<?= e($alw[$a['id']] ?? '') ?>" placeholder="<?= $a['type'] === 'character' ? 'keadaan bila tidak disebut, mis. tidur pulas di kasur di samping Mikwo' : 'posisi, mis. tergantung di tiang atas kiri' ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <button class="btn btn-secondary text-xs">Simpan konsistensi</button>
                    </form>
                    <?php if ($nApproved): ?>
                        <form method="post" action="<?= url($base . '/scenes/reopen') ?>" class="mt-3 border-t border-white/5 pt-3" data-confirm="Buka kunci <?= $nApproved ?> adegan yang disetujui agar bisa dibuat ulang? Gambar lama tetap tersimpan di galeri adegan.">
                            <?= csrf_field() ?>
                            <button class="btn btn-ghost text-xs">🔓 Buka kunci <?= $nApproved ?> adegan disetujui (untuk dibuat ulang)</button>
                        </form>
                    <?php endif; ?>
                </details>
                <details class="text-xs">
                    <summary class="cursor-pointer text-slate-400">Pilihan lain</summary>
                    <div class="mt-2 space-y-2">
                        <div class="flex flex-wrap gap-2">
                            <?php if (\App\Services\Gemini::imageModel() !== ''):
                                $needImg = count(array_filter($scenes, fn($x) => !$x['image_id'] && \App\Models\Scene::editable($x))); ?>
                                <form method="post" action="<?= url($base . '/ai/gemini-batch') ?>" data-confirm="Buat gambar <?= $needImg ?> adegan yang belum bergambar dengan Gemini (<?= e(\App\Services\Gemini::imageModel()) ?>)? Biaya ditagih ke akun Google Anda, bukan saldo AIport.">
                                    <?= csrf_field() ?><button class="btn btn-ghost text-xs">✨ Gambar pakai Gemini</button>
                                </form>
                            <?php endif; ?>
                            <a href="<?= url($base . '/ai/confirm?kind=video&provider=gemini&scene=all') ?>" class="btn btn-ghost text-xs">🎬 Video pakai Gemini Veo</a>
                            <a href="<?= url($base . '/flow') ?>" class="btn btn-ghost text-xs">🎬 Video gratis lewat Flow</a>
                        </div>
                        <?php $co = \App\Services\AiProduction::charsOnly((int) $p['id']); ?>
                        <form method="post" action="<?= url($base . '/ai/mode') ?>" class="flex flex-wrap items-center gap-2">
                            <?= csrf_field() ?>
                            <input type="hidden" name="chars_only" value="<?= $co ? '0' : '1' ?>">
                            <span class="text-slate-400">Dikirim ke AI: <b class="text-white"><?= $co ? 'hanya karakter' : 'karakter + lokasi + properti' ?></b></span>
                            <button class="btn btn-ghost text-xs !px-2 !py-1"><?= $co ? 'Nyalakan lagi lokasi & properti' : 'Matikan lokasi & properti' ?></button>
                        </form>
                    </div>
                </details>
                <p class="text-[11px] text-slate-500">Selalu ada perkiraan biaya & persetujuan sebelum saldo dipakai.</p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <p class="text-sm text-slate-400">
            <?= $script
                ? 'Belum ada adegan. Ketuk "Pecah naskah" — aplikasi membaca naskah yang disetujui, membuat satu kartu per ADEGAN, menyalin dialog persis, memasang karakter/lokasi/properti yang cocok, dan menyusun prompt gambar & video. Tidak memakai kuota AI.'
                : 'Belum ada naskah yang disetujui. Setujui naskah di AI Scriptwriter terlebih dahulu.' ?>
        </p>
    <?php endif; ?>
</section>
