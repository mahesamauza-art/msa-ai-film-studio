<?php

use App\Core\Catalog;
use App\Core\View;

$qs = fn(array $extra) => '?' . http_build_query(array_filter(array_merge([
    'q' => $filters['q'], 'status' => $filters['status'], 'type' => $filters['type'],
    'view' => $filters['archived'] ? 'archived' : '',
], $extra), fn($v) => $v !== '' && $v !== null));
?>
<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="<?= url('/projects') ?>" class="tab <?= !$filters['archived'] ? 'tab-active' : '' ?>">Aktif</a>
    <a href="<?= url('/projects?view=archived') ?>" class="tab <?= $filters['archived'] ? 'tab-active' : '' ?>">Arsip</a>
    <span class="flex-1"></span>
    <a href="<?= url('/projects/create') ?>" class="btn btn-primary sm:hidden">+ New Film</a>
</div>

<form method="get" action="<?= url('/projects') ?>" class="card p-3 mb-6 grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]">
    <?php if ($filters['archived']): ?><input type="hidden" name="view" value="archived"><?php endif; ?>
    <input class="input" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari judul, logline, genre…">
    <select class="input" name="status">
        <option value="">Semua status</option>
        <?php foreach (Catalog::STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <select class="input" name="type">
        <option value="">Semua jenis</option>
        <?php foreach (Catalog::FILM_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $filters['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-secondary justify-center">Filter</button>
</form>

<p class="text-sm text-slate-500 mb-3"><?= (int) $result['total'] ?> proyek</p>

<?php if (!$result['rows']): ?>
    <div class="card p-10 text-center text-slate-400">
        <?= $filters['archived'] ? 'Tidak ada proyek di arsip.' : 'Tidak ada proyek yang cocok.' ?>
        <?php if (!$filters['archived']): ?><div class="mt-4"><a class="btn btn-primary" href="<?= url('/projects/create') ?>">Buat Film Baru</a></div><?php endif; ?>
    </div>
<?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-4">
        <?php foreach ($result['rows'] as $p) { View::partial('project_card', ['p' => $p]); } ?>
    </div>
    <?php if ($result['pages'] > 1): ?>
        <nav class="flex justify-center gap-1 mt-8">
            <?php for ($i = 1; $i <= $result['pages']; $i++): ?>
                <a href="<?= url('/projects') . e($qs(['page' => $i])) ?>" class="tab <?= $i === $filters['page'] ? 'tab-active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
