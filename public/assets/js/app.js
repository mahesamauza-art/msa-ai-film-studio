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

  // Cegah double submit
  document.querySelectorAll('form').forEach((f) =>
    f.addEventListener('submit', (e) => {
      if (e.defaultPrevented) return;
      f.querySelectorAll('button:not([type="button"])').forEach((b) => {
        setTimeout(() => { b.disabled = true; b.classList.add('opacity-60'); }, 0);
      });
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
