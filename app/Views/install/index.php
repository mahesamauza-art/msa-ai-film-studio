<div class="card p-8 shadow-2xl shadow-accent-900/20">
    <div class="flex flex-col items-center text-center mb-6">
        <img src="<?= asset('img/logo.svg') ?>" alt="" class="w-14 h-14 mb-3">
        <h1 class="text-lg font-bold tracking-wide text-white">Instalasi MSA AI FILM STUDIO</h1>
        <p class="text-sm text-slate-400 mt-1">Buat akun Owner. Halaman ini tertutup otomatis setelah selesai.</p>
    </div>

    <?php if (!$codeConfigured): ?>
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4">
            Kode setup belum diatur. Tambahkan baris <code>INSTALL_CODE=...</code> di file <code>.env</code>
            (skrip VPS mengisinya otomatis), lalu muat ulang halaman ini.
        </div>
    <?php else: ?>
        <form method="post" action="<?= url('/install') ?>" class="space-y-4" autocomplete="off">
            <?= csrf_field() ?>
            <div>
                <label class="label" for="install_code">Kode setup</label>
                <input class="input font-mono tracking-widest uppercase" id="install_code" name="install_code" required placeholder="XXXX-XXXX-XXXX" autocapitalize="characters">
                <p class="text-[11px] text-slate-500 mt-1">Ditampilkan di layar konsol VPS saat skrip pemasangan selesai.</p>
            </div>
            <div>
                <label class="label" for="username">Username Owner</label>
                <input class="input" id="username" name="username" value="<?= e($old['username'] ?? '') ?>" required minlength="3" maxlength="50" autocapitalize="none" autocomplete="username">
            </div>
            <div>
                <label class="label" for="display_name">Nama tampilan</label>
                <input class="input" id="display_name" name="display_name" value="<?= e($old['display_name'] ?? '') ?>" maxlength="100">
            </div>
            <div>
                <label class="label" for="password">Password (min. 10 karakter)</label>
                <input class="input" id="password" type="password" name="password" required minlength="10" autocomplete="new-password">
            </div>
            <div>
                <label class="label" for="password_confirm">Ulangi password</label>
                <input class="input" id="password_confirm" type="password" name="password_confirm" required minlength="10" autocomplete="new-password">
            </div>
            <button class="btn btn-primary w-full justify-center py-3">Buat Akun Owner</button>
        </form>
    <?php endif; ?>
</div>
