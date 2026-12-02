<?php
$slug = $cfg['slug'];
$v = fn(string $k) => $old[$k] ?? ($a ? ($k === 'name' || $k === 'summary' ? $a[$k] : ($a['attr'][$k] ?? '')) : '');
?>
<form method="post" action="<?= $a ? url("/$slug/{$a['id']}") : url("/$slug") ?>" class="max-w-3xl space-y-5">
    <?= csrf_field() ?>
    <?php if ($projectId): ?><input type="hidden" name="project_id" value="<?= (int) $projectId ?>"><?php endif; ?>
    <section class="card p-5 sm:p-6 space-y-4">
        <div>
            <label class="label" for="name">Nama <?= e(mb_strtolower($cfg['label'])) ?> *</label>
            <input class="input" id="name" name="name" value="<?= e($v('name')) ?>" required maxlength="120">
            <?php if (isset($errors['name'])): ?><p class="text-xs text-rose-400 mt-1"><?= e($errors['name']) ?></p><?php endif; ?>
        </div>
        <div>
            <label class="label" for="summary">Ringkasan (1 kalimat)</label>
            <input class="input" id="summary" name="summary" value="<?= e($v('summary')) ?>" maxlength="300">
        </div>
        <?php foreach ($cfg['fields'] as $k => [$label, $hint, $long]): ?>
            <div>
                <label class="label" for="f_<?= $k ?>"><?= e($label) ?></label>
                <?php if ($long): ?>
                    <textarea class="input min-h-20" id="f_<?= $k ?>" name="<?= $k ?>" maxlength="2000" placeholder="<?= e($hint) ?>"><?= e($v($k)) ?></textarea>
                <?php else: ?>
                    <input class="input" id="f_<?= $k ?>" name="<?= $k ?>" value="<?= e($v($k)) ?>" maxlength="300" placeholder="<?= e($hint) ?>">
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p class="text-[11px] text-slate-500">Tulis ciri yang <b>tetap</b> dan terlihat (warna, bentuk, bahan, posisi). Teks ini nanti disalin apa adanya ke setiap prompt gambar & video.</p>
    </section>
    <div class="flex gap-3">
        <button class="btn btn-primary"><?= $a ? 'Simpan perubahan' : 'Simpan' ?></button>
        <a class="btn btn-ghost" href="<?= $a ? url("/$slug/{$a['id']}") : url("/$slug") ?>">Batal</a>
    </div>
</form>
