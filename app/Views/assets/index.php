<?php $slug = $cfg['slug']; ?>
<div class="flex flex-wrap gap-2 mb-3">
    <?php foreach (['characters' => '👤 Karakter', 'locations' => '📍 Lokasi', 'props' => '📦 Properti'] as $sl => $lb): ?>
        <a href="<?= url("/$sl") ?>" class="btn <?= $sl === $slug ? 'btn-primary' : 'btn-secondary' ?> text-sm"><?= $lb ?></a>
    <?php endforeach; ?>
</div>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="<?= url("/$slug") ?>" class="tab <?= !$archived ? 'tab-active' : '' ?>">Aktif</a>
    <a href="<?= url("/$slug?view=archived") ?>" class="tab <?= $archived ? 'tab-active' : '' ?>">Arsip</a>
    <span class="flex-1"></span>
    <a href="<?= url("/$slug/create") ?>" class="btn btn-primary">+ Tambah <?= e($cfg['label']) ?></a>
</div>

<form method="get" action="<?= url("/$slug") ?>" class="card p-3 mb-4 flex gap-2">
    <?php if ($archived): ?><input type="hidden" name="view" value="archived"><?php endif; ?>
    <input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari nama…">
    <button class="btn btn-secondary">Cari</button>
</form>

<p class="text-xs text-slate-500 mb-4">Satu <?= e(mb_strtolower($cfg['label'])) ?> bisa dipakai di banyak film. 🔒 = desain final.</p>

<?php if (!$items): ?>
    <div class="card p-10 text-center text-slate-400">
        <?= $archived ? 'Tidak ada arsip.' : 'Belum ada ' . e(mb_strtolower($cfg['label'])) . '.' ?>
    </div>
<?php else: ?>
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
        <?php foreach ($items as $a): ?>
            <a href="<?= url("/$slug/{$a['id']}") ?>" class="card card-hover overflow-hidden flex flex-col">
                <div class="relative aspect-square bg-gradient-to-br from-ink-800 to-ink-900">
                    <?php if ($a['img_id']): ?>
                        <img src="<?= url('/media/asset/' . $a['id'] . '/' . $a['img_id']) ?>" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                    <?php else: ?>
                        <div class="absolute inset-0 grid place-items-center text-slate-600 text-xs">Belum ada foto</div>
                    <?php endif; ?>
                    <?php if ($a['is_locked']): ?><span class="absolute top-2 left-2 badge bg-black/70 text-emerald-300">🔒 Terkunci</span><?php endif; ?>
                </div>
                <div class="p-3">
                    <div class="font-semibold text-white truncate"><?= e($a['name']) ?></div>
                    <div class="text-[11px] text-slate-500 line-clamp-2"><?= e($a['summary'] ?: ($a['attr']['role'] ?? $a['attr']['category'] ?? $a['attr']['setting'] ?? '')) ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
