<?php
use App\Models\Script;

$base = '/projects/' . $p['uuid'] . '/script';
$srcLabel = ['ai' => 'AI', 'manual' => 'Suntingan manual', 'revision' => 'Revisi AI'];
$canAi = $configured && !$readonly;
$sel = $selected;
$isApproved = $sel && $sel['status'] === 'approved';
$activeId = $approved[$tab]['id'] ?? null;
?>
<div class="max-w-5xl">
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <a href="<?= url('/scriptwriter') ?>" class="text-slate-400 hover:text-white">← AI Scriptwriter</a>
        <span class="text-slate-600">/</span>
        <a href="<?= url('/projects/' . $p['uuid']) ?>" class="text-accent-400 hover:text-accent-300">Buka proyek</a>
        <span class="ml-auto text-xs text-slate-500">Model: <?= e($model) ?></span>
    </div>

    <?php if (!$configured): ?>
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4 mb-4">
            Gemini API key belum diisi — tombol AI dinonaktifkan. Jalankan di Termius:
            <code class="block mt-2 break-all">cd /var/www/msa-film-studio && php bin/set-key.php gemini</code>
        </div>
    <?php endif; ?>
    <?php if ($readonly): ?>
        <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 text-amber-200 text-sm p-4 mb-4">Proyek diarsipkan — hanya bisa dibaca.</div>
    <?php endif; ?>

    <nav class="grid grid-cols-3 gap-2 mb-5">
        <?php $i = 0; foreach (Script::KINDS as $k => $label): $i++; $c = $counts[$k]; ?>
            <a href="<?= url($base . '?tab=' . $k) ?>" class="rounded-xl border px-3 py-2.5 text-center text-sm transition <?= $tab === $k ? 'border-accent-500 bg-accent-500/10 text-white' : 'border-white/5 bg-ink-900 text-slate-400 hover:text-white' ?>">
                <div class="font-medium"><?= $i ?>. <?= e($label) ?></div>
                <div class="text-[11px] <?= $c['approved'] ? 'text-emerald-400' : 'text-slate-500' ?>"><?= $c['approved'] ? '✓ disetujui' : ($c['count'] ? $c['count'] . ' versi' : 'belum ada') ?></div>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">

        <?php if ($tab === 'idea'): ?>
            <section class="card p-5">
                <h2 class="section-title mb-1">Kembangkan ide dengan AI</h2>
                <p class="text-xs text-slate-500 mb-4">Tulis ide kasar Anda. AI memberi 3 usulan judul, logline, sinopsis, dan tokoh. Anda memilih mana yang diterapkan ke proyek.</p>
                <form method="post" action="<?= url($base . '/idea') ?>" class="space-y-3" data-loading="AI sedang mengembangkan ide…">
                    <?= csrf_field() ?>
                    <div>
                        <label class="label" for="idea">Ide singkat *</label>
                        <textarea class="input min-h-28" id="idea" name="idea" required minlength="10" maxlength="4000" placeholder="mis. Nenek bercerita kepada cucunya tentang hantu sungai pada malam hari di rumah rakit…" <?= $canAi ? '' : 'disabled' ?>><?= e($old['idea'] ?? ($p['synopsis'] ?? '')) ?></textarea>
                    </div>
                    <div>
                        <label class="label" for="direction">Arahan tambahan <span class="text-slate-500 font-normal">(opsional)</span></label>
                        <input class="input" id="direction" name="direction" maxlength="2000" value="<?= e($old['direction'] ?? '') ?>" placeholder="mis. akhir yang hangat, ada sedikit humor, cocok untuk anak-anak" <?= $canAi ? '' : 'disabled' ?>>
                    </div>
                    <button class="btn btn-primary" <?= $canAi ? '' : 'disabled' ?>>✨ Kembangkan dengan AI</button>
                </form>
            </section>

            <?php if ($sel): $d = json_decode($sel['content'], true) ?: []; ?>
                <section class="card p-5 space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="section-title">Konsep v<?= (int) $sel['version'] ?></h2>
                        <?php if ($isApproved): ?><span class="badge badge-emerald">Sudah diterapkan</span><?php endif; ?>
                        <span class="ml-auto text-[11px] text-slate-500"><?= e(time_ago($sel['created_at'])) ?></span>
                    </div>
                    <form method="post" action="<?= url($base . '/idea/' . $sel['id'] . '/apply') ?>" class="space-y-4">
                        <?= csrf_field() ?>
                        <div>
                            <div class="label">Judul</div>
                            <label class="flex items-center gap-2 text-sm text-slate-300 py-1"><input type="radio" name="title_choice" value="keep" checked> Tetap: <b><?= e($p['title']) ?></b></label>
                            <?php foreach ($d['title_options'] ?? [] as $ti => $t): ?>
                                <label class="flex items-center gap-2 text-sm text-slate-300 py-1"><input type="radio" name="title_choice" value="<?= (int) $ti ?>"> <?= e($t) ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div>
                            <label class="flex items-center gap-2 label"><input type="checkbox" name="apply_logline" value="1" checked> Logline</label>
                            <p class="text-sm text-slate-300"><?= e($d['logline'] ?? '') ?></p>
                        </div>
                        <div>
                            <label class="flex items-center gap-2 label"><input type="checkbox" name="apply_synopsis" value="1" checked> Sinopsis</label>
                            <p class="text-sm text-slate-300 whitespace-pre-line leading-relaxed"><?= e($d['synopsis'] ?? '') ?></p>
                        </div>
                        <?php if (!empty($d['characters'])): ?>
                            <div>
                                <label class="flex items-center gap-2 label"><input type="checkbox" name="apply_characters" value="1" checked> Sertakan daftar tokoh di sinopsis</label>
                                <ul class="space-y-1 text-sm">
                                    <?php foreach ($d['characters'] as $c): ?>
                                        <li class="text-slate-300"><b class="text-white"><?= e($c['name'] ?? '') ?></b> — <?= e($c['role'] ?? '') ?><br><span class="text-slate-500"><?= e($c['description'] ?? '') ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($d['themes'])): ?><p class="text-xs text-slate-500">Tema: <?= e(implode(', ', $d['themes'])) ?></p><?php endif; ?>
                        <?php if (!$readonly): ?><button class="btn btn-secondary">Terapkan ke proyek</button><?php endif; ?>
                    </form>
                </section>
            <?php endif; ?>

        <?php else: /* outline / script */ ?>

            <?php if ($tab === 'script'): ?>
                <div class="rounded-xl border px-4 py-3 text-sm <?= $approved['outline'] ? 'border-emerald-500/20 bg-emerald-500/5 text-emerald-200' : 'border-amber-500/30 bg-amber-500/10 text-amber-200' ?>">
                    <?= $approved['outline']
                        ? 'Naskah dibuat dari <b>Outline v' . (int) $approved['outline']['version'] . '</b> (disetujui).'
                        : 'Naskah AI dibuat dari outline yang disetujui (<a class="underline" href="' . url($base . '?tab=outline') . '">buka outline</a>) — atau langsung <b>tempel naskah sendiri</b> di bawah.' ?>
                </div>
            <?php endif; ?>

            <?php if ($sel): ?>
                <section class="card p-5 space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="section-title"><?= e(Script::KINDS[$tab]) ?> v<?= (int) $sel['version'] ?></h2>
                        <?= $isApproved ? '<span class="badge badge-emerald">🔒 Disetujui</span>' : '<span class="badge badge-amber">Draft</span>' ?>
                        <?php if ((int) $sel['id'] === (int) $activeId): ?><span class="badge badge-sky">Aktif</span><?php endif; ?>
                        <span class="ml-auto text-[11px] text-slate-500">
                            <?= e($srcLabel[$sel['source']] ?? $sel['source']) ?><?= $sel['model_used'] ? ' · ' . e($sel['model_used']) : '' ?> · <?= number_format(Script::wordCount($sel['content']), 0, ',', '.') ?> kata · <?= e(time_ago($sel['created_at'])) ?>
                        </span>
                    </div>
                    <?php if ($sel['direction']): ?>
                        <p class="text-xs text-slate-500"><?= $sel['source'] === 'revision' ? 'Instruksi revisi' : 'Arahan' ?>: <?= e($sel['direction']) ?></p>
                    <?php endif; ?>

                    <div class="script-text"><?= e($sel['content']) ?></div>

                    <?php if (!$readonly): ?>
                    <div class="flex flex-wrap gap-2 pt-2 border-t border-white/5">
                        <?php if (!$isApproved): ?>
                            <form method="post" action="<?= url($base . '/' . $sel['id'] . '/approve') ?>" data-confirm="Setujui versi ini? Setelah disetujui, versi ini dikunci dan tidak akan diubah AI.">
                                <?= csrf_field() ?><button class="btn btn-primary text-sm">✓ Setujui & kunci</button>
                            </form>
                        <?php endif; ?>
                        <a class="btn btn-ghost text-sm" href="<?= url($base . '/' . $sel['id'] . '/download') ?>">Unduh .txt</a>
                    </div>

                    <details class="rounded-xl bg-ink-850 p-3">
                        <summary class="cursor-pointer text-sm text-slate-200">✨ Revisi dengan AI</summary>
                        <form method="post" action="<?= url($base . '/' . $sel['id'] . '/revise') ?>" class="space-y-2 mt-3" data-loading="AI sedang merevisi…">
                            <?= csrf_field() ?>
                            <textarea class="input min-h-20" name="instruction" required minlength="5" maxlength="2000" placeholder="mis. Adegan 3 dibuat lebih lucu; dialog Makwo di adegan 5 lebih pendek" <?= $canAi ? '' : 'disabled' ?>></textarea>
                            <p class="text-[11px] text-slate-500">Hasil revisi menjadi versi baru. Versi ini tetap tersimpan.</p>
                            <button class="btn btn-secondary text-sm" <?= $canAi ? '' : 'disabled' ?>>Buat revisi</button>
                        </form>
                    </details>

                    <details class="rounded-xl bg-ink-850 p-3">
                        <summary class="cursor-pointer text-sm text-slate-200">✏️ <?= $isApproved ? 'Sunting sebagai versi baru' : 'Sunting manual' ?></summary>
                        <form method="post" action="<?= url($base . '/' . $sel['id'] . '/save') ?>" class="space-y-2 mt-3">
                            <?= csrf_field() ?>
                            <textarea class="input min-h-96 font-mono text-xs leading-relaxed" name="content" required><?= e($sel['content']) ?></textarea>
                            <p class="text-[11px] text-slate-500"><?= $isApproved ? 'Versi disetujui terkunci; suntingan disimpan sebagai versi draft baru.' : 'Draft disunting langsung.' ?></p>
                            <button class="btn btn-secondary text-sm">Simpan</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if (!$readonly && in_array($tab, ['outline', 'script'], true)): ?>
                <details class="card p-5" <?= (!$sel && $tab === 'script' && !$approved['outline']) ? 'open' : '' ?>>
                    <summary class="cursor-pointer section-title">📋 Tempel <?= $tab === 'script' ? 'naskah' : 'outline' ?> sendiri (tanpa AI)</summary>
                    <form method="post" action="<?= url($base . '/' . $tab . '/manual') ?>" class="space-y-3 mt-3">
                        <?= csrf_field() ?>
                        <?php if ($tab === 'script'): ?>
                            <p class="text-xs text-slate-500">Format: <code>ADEGAN 1 — INT. KAMAR RAKIT — MALAM (8 detik)</code>, lalu <code>[VISUAL] …</code> <code>[KAMERA] …</code> <code>[SUARA] …</code>, dan dialog <code>MIKWO (kaget): "…"</code>. Dialog disalin persis.</p>
                        <?php endif; ?>
                        <textarea class="input min-h-60 font-mono text-xs" name="content" required maxlength="200000"></textarea>
                        <button class="btn btn-secondary">Simpan sebagai versi baru</button>
                    </form>
                </details>
            <?php endif; ?>

            <?php if (!$readonly && ($tab === 'outline' || $approved['outline'])): ?>
                <section class="card p-5">
                    <h2 class="section-title mb-1"><?= $sel ? 'Buat versi baru dengan AI' : 'Buat ' . e(strtolower(Script::KINDS[$tab])) . ' dengan AI' ?></h2>
                    <p class="text-xs text-slate-500 mb-3">
                        <?= $tab === 'outline'
                            ? 'Memakai judul, sinopsis, durasi (' . (int) $p['target_duration_sec'] . ' dtk), rasio, bahasa, dan gaya visual proyek.'
                            : 'Memakai outline yang disetujui. Dialog ditulis dalam bahasa proyek.' ?>
                        Versi lama tidak ditimpa.
                    </p>
                    <form method="post" action="<?= url($base . '/' . $tab . '/generate') ?>" class="space-y-3" data-loading="AI sedang menulis <?= $tab === 'script' ? 'naskah' : 'outline' ?>… biasanya 20–90 detik.">
                        <?= csrf_field() ?>
                        <textarea class="input min-h-20" name="direction" maxlength="3000" placeholder="Arahan (opsional), mis. 7 adegan, kamera wide frontal rakit utuh, bangku panjang selalu terlihat" <?= $canAi ? '' : 'disabled' ?>><?= e($old['direction'] ?? '') ?></textarea>
                        <button class="btn btn-primary" <?= $canAi ? '' : 'disabled' ?>>✨ Buat <?= $tab === 'script' ? 'naskah & dialog' : 'outline' ?></button>
                    </form>
                </section>
            <?php endif; ?>
        <?php endif; ?>
        </div>

        <aside class="space-y-5">
            <section class="card p-5">
                <h3 class="section-title mb-3">Riwayat versi</h3>
                <?php if (!$versions): ?>
                    <p class="text-sm text-slate-500">Belum ada versi.</p>
                <?php else: ?>
                    <ul class="space-y-1">
                        <?php foreach ($versions as $v): ?>
                            <li>
                                <a href="<?= url($base . '?tab=' . $tab . '&v=' . $v['id']) ?>" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm <?= $sel && (int) $sel['id'] === (int) $v['id'] ? 'bg-accent-500/15 text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white' ?>">
                                    <span class="font-mono text-xs">v<?= (int) $v['version'] ?></span>
                                    <span class="flex-1 truncate text-xs"><?= e($srcLabel[$v['source']] ?? $v['source']) ?> · <?= e(time_ago($v['created_at'])) ?></span>
                                    <?= $v['status'] === 'approved' ? '<span class="text-emerald-400 text-xs">🔒</span>' : '' ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <section class="card p-5 text-xs text-slate-500 space-y-2">
                <p><b class="text-slate-300">🔒 Disetujui</b> = terkunci. AI tidak pernah mengubahnya; revisi selalu menjadi versi baru.</p>
                <p><b class="text-slate-300">Aktif</b> = versi disetujui terbaru yang dipakai tahap berikutnya.</p>
                <p>Pemakaian AI memakai kuota Gemini akun Anda.</p>
            </section>
        </aside>
    </div>
</div>
