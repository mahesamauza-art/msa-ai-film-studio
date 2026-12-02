<?php use App\Core\Audit; ?>
<form method="get" action="<?= url('/audit-log') ?>" class="card p-3 mb-4 flex flex-wrap gap-2 items-center">
    <select class="input max-w-xs" name="action">
        <option value="">Semua aksi</option>
        <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e(Audit::label($a)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-secondary">Filter</button>
    <span class="ml-auto text-sm text-slate-500"><?= (int) $total ?> catatan</span>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Objek</th><th>Detail</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="whitespace-nowrap text-xs"><?= e(date('d M Y H:i:s', strtotime($r['created_at']))) ?></td>
                <td><?= e($r['display_name'] ?? '—') ?></td>
                <td><?= e(Audit::label($r['action'])) ?></td>
                <td class="text-xs text-slate-400"><?= e(trim(($r['entity_type'] ?? '') . ' ' . ($r['entity_id'] ?? ''))) ?: '—' ?></td>
                <td class="text-xs text-slate-500 max-w-xs truncate" title="<?= e($r['details']) ?>"><?= e($r['details'] ?? '') ?></td>
                <td class="text-xs text-slate-500"><?= e($r['ip_address']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-slate-500 py-8">Tidak ada catatan.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($pages > 1): ?>
    <nav class="flex flex-wrap justify-center gap-1 mt-6">
        <?php for ($i = max(1, $page - 5); $i <= min($pages, $page + 5); $i++): ?>
            <a class="tab <?= $i === $page ? 'tab-active' : '' ?>" href="<?= url('/audit-log') . '?' . e(http_build_query(array_filter(['action' => $action, 'page' => $i]))) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </nav>
<?php endif; ?>
