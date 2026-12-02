<?php

use App\Core\Catalog;

$p = $project ?? [];
$v = fn(string $k, $def = '') => $old[$k] ?? ($p[$k] ?? ($defaults[$k] ?? $def));
$err = fn(string $k) => isset($errors[$k]) ? '<p class="text-xs text-rose-400 mt-1">' . e($errors[$k]) . '</p>' : '';
$action = $project ? url('/projects/' . $project['uuid']) : url('/projects');
?>
<form method="post" action="<?= $action ?>" class="max-w-4xl space-y-6">
    <?= csrf_field() ?>

    <section class="card p-5 sm:p-6 space-y-5">
        <h2 class="section-title">Identitas Film</h2>
        <div>
            <label class="label" for="title">Judul film *</label>
            <input class="input" id="title" name="title" value="<?= e($v('title')) ?>" required maxlength="200" placeholder="mis. Malam di Rakit Nenek">
            <?= $err('title') ?>
        </div>

        <div>
            <span class="label">Jenis film *</span>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                <?php foreach (Catalog::FILM_TYPES as $k => $label): ?>
                    <label class="choice">
                        <input type="radio" name="film_type" value="<?= $k ?>" class="sr-only peer" <?= $v('film_type', 'cartoon_2d') === $k ? 'checked' : '' ?>>
                        <span class="choice-box"><?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?= $err('film_type') ?>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="genre">Genre</label>
                <input class="input" id="genre" name="genre" value="<?= e($v('genre')) ?>" maxlength="100" placeholder="Drama keluarga, horor ringan, edukasi…">
            </div>
            <div>
                <label class="label" for="language">Bahasa</label>
                <select class="input" id="language" name="language">
                    <?php foreach (Catalog::LANGUAGES as $k => $l): ?><option value="<?= $k ?>" <?= $v('language', 'id') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>

        <div>
            <label class="label" for="logline">Logline <span class="text-slate-500 font-normal">(ringkasan 1 kalimat)</span></label>
            <input class="input" id="logline" name="logline" value="<?= e($v('logline')) ?>" maxlength="500">
        </div>
        <div>
            <label class="label" for="synopsis">Sinopsis / ide cerita</label>
            <textarea class="input min-h-32" id="synopsis" name="synopsis" rows="5" maxlength="20000"><?= e($v('synopsis')) ?></textarea>
            <p class="text-[11px] text-slate-500 mt-1">Di PHASE 2, AI Scriptwriter akan mengembangkan ide ini menjadi naskah.</p>
        </div>
    </section>

    <section class="card p-5 sm:p-6 space-y-5">
        <h2 class="section-title">Format Produksi</h2>
        <div>
            <span class="label">Rasio video *</span>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <?php foreach (Catalog::ASPECT_RATIOS as $k => $label): ?>
                    <label class="choice">
                        <input type="radio" name="aspect_ratio" value="<?= $k ?>" class="sr-only peer" <?= $v('aspect_ratio', '16:9') === $k ? 'checked' : '' ?>>
                        <span class="choice-box"><?= e($label) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?= $err('aspect_ratio') ?>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="target_duration_sec">Target durasi (detik) *</label>
                <input class="input" id="target_duration_sec" type="number" min="5" max="7200" name="target_duration_sec" value="<?= e($v('target_duration_sec', 60)) ?>" required>
                <?= $err('target_duration_sec') ?>
            </div>
            <div>
                <label class="label" for="status">Status</label>
                <select class="input" id="status" name="status">
                    <?php foreach (Catalog::STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $v('status', 'idea') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div>
            <label class="label" for="visual_style">Gaya visual global</label>
            <input class="input" id="visual_style" name="visual_style" value="<?= e($v('visual_style')) ?>" maxlength="255" placeholder="mis. kartun 2D hangat, garis tebal, warna senja Sungai Musi">
        </div>
    </section>

    <div class="flex flex-wrap gap-3">
        <button class="btn btn-primary"><?= $project ? 'Simpan Perubahan' : 'Buat Proyek' ?></button>
        <a href="<?= $project ? url('/projects/' . $project['uuid']) : url('/projects') ?>" class="btn btn-ghost">Batal</a>
    </div>
</form>
