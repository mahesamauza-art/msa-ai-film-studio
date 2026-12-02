<div class="card p-8 shadow-2xl shadow-accent-900/20">
    <div class="flex flex-col items-center text-center mb-8">
        <img src="<?= asset('img/logo.svg') ?>" alt="" class="w-16 h-16 mb-4">
        <h1 class="text-xl font-bold tracking-wide text-white">MSA AI FILM STUDIO</h1>
        <p class="text-xs uppercase tracking-[0.25em] text-accent-400 mt-1">Professional AI Film Production System</p>
    </div>

    <?php if (!$hasAdmin): ?>
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4">
            Belum ada akun admin.
            <a class="underline font-semibold text-amber-100" href="<?= url('/install') ?>">Buka halaman instalasi</a>
            untuk membuat akun Owner (butuh kode setup dari konsol VPS), atau jalankan <b>install.bat</b> di Windows.
        </div>
    <?php else: ?>
        <form method="post" action="<?= url('/login') ?>" class="space-y-4" autocomplete="on">
            <?= csrf_field() ?>
            <div>
                <label class="label" for="username">Username</label>
                <input class="input" id="username" name="username" value="<?= e($old['username'] ?? '') ?>" required autofocus autocomplete="username" maxlength="50">
            </div>
            <div>
                <label class="label" for="password">Password</label>
                <input class="input" id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <button class="btn btn-primary w-full justify-center py-3">Masuk ke Studio</button>
        </form>
    <?php endif; ?>
</div>
<p class="text-center text-xs text-slate-600 mt-6">Akses khusus Owner & Admin</p>
