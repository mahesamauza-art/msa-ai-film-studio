// MSA AI FILM STUDIO — interaksi UI (tanpa API key, tanpa inline script)
(function () {
  'use strict';

  // Sidebar mobile
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebar-backdrop');
  const toggle = (open) => {
    if (!sidebar) return;
    sidebar.classList.toggle('-translate-x-full', !open);
    backdrop && backdrop.classList.toggle('hidden', !open);
  };
  document.querySelectorAll('[data-sidebar-open]').forEach((b) => b.addEventListener('click', () => toggle(true)));
  document.querySelectorAll('[data-sidebar-close]').forEach((b) => b.addEventListener('click', () => toggle(false)));

  // Progress bar (lebar diatur via JS karena CSP melarang inline style)
  document.querySelectorAll('.progress-bar[data-w]').forEach((el) => {
    const w = Math.max(0, Math.min(100, parseInt(el.dataset.w, 10) || 0));
    requestAnimationFrame(() => { el.style.width = w + '%'; });
  });

  // Lebar segmen timeline adegan sesuai durasi
  document.querySelectorAll('.scene-seg[data-flex]').forEach((el) => {
    el.style.flexGrow = String(parseInt(el.dataset.flex, 10) || 1);
    el.style.flexBasis = '0';
  });

  // Pantau job AI (AIport) sampai selesai, lalu muat ulang halaman
  document.querySelectorAll('[data-job-poll]').forEach((box) => {
    const url = box.dataset.jobPoll;
    const label = box.querySelector('[data-job-status]');
    const names = { queued: 'antre', pending: 'menunggu antrean', processing: 'diproses', done: 'mengunduh hasil', imported: 'selesai', failed: 'gagal' };
    let tries = 0;
    const tick = async () => {
      tries++;
      try {
        const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const j = await r.json();
        if (label) label.textContent = names[j.status] || j.status;
        if (j.done) { setTimeout(() => location.reload(), 800); return; }
      } catch (e) { /* coba lagi */ }
      if (tries < 240) setTimeout(tick, 5000);
    };
    setTimeout(tick, 3000);
  });

  // Tutup flash
  document.querySelectorAll('[data-dismiss]').forEach((b) =>
    b.addEventListener('click', () => b.closest('[data-flash]').remove())
  );

  // Konfirmasi sebelum submit
  document.querySelectorAll('form[data-confirm]').forEach((f) =>
    f.addEventListener('submit', (e) => {
      if (!window.confirm(f.dataset.confirm)) e.preventDefault();
    })
  );

  // Overlay saat menunggu AI (form dengan data-loading)
  document.querySelectorAll('form[data-loading]').forEach((f) =>
    f.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      const o = document.createElement('div');
      o.className = 'loading-overlay';
      const sp = document.createElement('div'); sp.className = 'spinner';
      const t = document.createElement('div'); t.className = 'text-white font-medium'; t.textContent = f.dataset.loading;
      const n = document.createElement('div'); n.className = 'text-xs text-slate-400 max-w-xs';
      n.textContent = 'Jangan tutup atau muat ulang halaman ini. Hasil akan tampil otomatis.';
      const c = document.createElement('div'); c.className = 'text-xs text-slate-500 font-mono'; c.textContent = '0 dtk';
      o.append(sp, t, n, c);
      document.body.appendChild(o);
      const start = Date.now();
      setInterval(() => { c.textContent = Math.round((Date.now() - start) / 1000) + ' dtk'; }, 1000);
    })
  );

  // Cegah double submit
  document.querySelectorAll('form').forEach((f) =>
    f.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      f.querySelectorAll('button:not([type="button"])').forEach((b) => {
        setTimeout(() => { b.disabled = true; b.classList.add('opacity-60'); }, 0);
      });
    })
  );

  // Tombol salin teks (prompt) ke clipboard
  document.querySelectorAll('[data-copy]').forEach((b) =>
    b.addEventListener('click', async () => {
      const el = document.querySelector(b.dataset.copy);
      if (!el) return;
      const text = el.innerText.trim();
      try { await navigator.clipboard.writeText(text); }
      catch (e) {
        const ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta);
        ta.select(); document.execCommand('copy'); ta.remove();
      }
      const old = b.textContent; b.textContent = 'Tersalin ✓';
      setTimeout(() => { b.textContent = old; }, 1500);
    })
  );

  // Preview gambar sebelum upload
  document.querySelectorAll('input[type="file"][data-preview]').forEach((input) =>
    input.addEventListener('change', () => {
      const img = document.querySelector(input.dataset.preview);
      const file = input.files && input.files[0];
      if (!img || !file || !file.type.startsWith('image/')) return;
      img.src = URL.createObjectURL(file);
      img.classList.remove('hidden');
    })
  );
})();
