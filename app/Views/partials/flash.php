<?php foreach ($flash ?? [] as $f):
    $cls = match ($f['type']) {
        'success' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-200',
        'error' => 'border-rose-500/30 bg-rose-500/10 text-rose-200',
        default => 'border-accent-500/30 bg-accent-500/10 text-accent-100',
    }; ?>
    <div class="mb-4 rounded-xl border px-4 py-3 text-sm flex items-start gap-3 <?= $cls ?>" role="alert" data-flash>
        <span class="flex-1"><?= e($f['message']) ?></span>
        <button type="button" class="opacity-60 hover:opacity-100" data-dismiss aria-label="Tutup">&times;</button>
    </div>
<?php endforeach; ?>
