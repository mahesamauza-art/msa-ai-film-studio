<?php
$base = '/projects/' . $p['uuid'];
?>
<div class="max-w-3xl space-y-4">
    <a href="<?= url($base . '/storyboard') ?>" class="text-sm text-slate-400">← Storyboard</a>
    <section class="card p-5 space-y-3">
        <h2 class="section-title">📥 Impor susunan adegan (JSON)</h2>
        <p class="text-xs text-slate-400">Menyusun ulang banyak adegan sekaligus. Adegan yang disebut nomornya dibuka (status <b>Perlu revisi</b>), isinya diganti, aset dicentang sesuai nama, dan prompt disusun ulang. Item dengan <code>"new": true</code> ditambahkan di akhir. Setiap adegan disimpan salinan versi sebelumnya; gambar & video lama tetap di galeri. Tidak ada biaya AI.</p>
        <p class="text-[11px] text-slate-500">Nama aset yang dikenali: <?= e(implode(', ', $names)) ?></p>
        <form method="post" action="<?= url($base . '/scenes/import') ?>" class="space-y-3">
            <?= csrf_field() ?>
            <textarea class="input min-h-80 font-mono text-xs" name="json" required placeholder='{"scenes":[{"scene":1,"title":"…","heading":"Garang Rumah Rakit — Sore Hari","duration":8,"location":"Rumah Rakit Biru Mikwo (Muara Medak)","assets":["MIKWO","HP merah marun"],"visual":"…","action":"…","camera":"…","sound":"…","dialogue":"MIKWO (ceria): \"…\"","comment_user":"","comment_text":""}]}'></textarea>
            <label class="flex items-start gap-2 text-sm text-slate-200"><input type="checkbox" name="agree" value="1" required class="mt-0.5"><span>Saya paham adegan yang disebut akan dibuka &amp; isinya diganti (versi lama tersimpan di riwayat).</span></label>
            <button class="btn btn-primary">Terapkan susunan</button>
        </form>
    </section>
</div>
