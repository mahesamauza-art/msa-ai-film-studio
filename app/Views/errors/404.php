<div class="card p-10 text-center max-w-lg mx-auto">
    <div class="text-5xl font-bold text-accent-400 mb-2"><?= http_response_code() ?></div>
    <h2 class="text-white font-semibold mb-2"><?= e($title ?? 'Halaman tidak ditemukan') ?></h2>
    <a href="<?= url('/') ?>" class="btn btn-primary mt-4">Kembali ke Dashboard</a>
</div>
