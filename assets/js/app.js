// Shared behaviour: theme, menu, toasts, delete dialog, table filter/sort, animated bars
(function () {
  const root = document.documentElement;
  const themeBtn = document.getElementById('themeBtn');
  const label = () => themeBtn && (themeBtn.querySelector('span').textContent = root.dataset.theme === 'dark' ? 'Light mode' : 'Dark mode');
  label();
  themeBtn && themeBtn.addEventListener('click', () => {
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    localStorage.setItem('sgt-theme', root.dataset.theme); label();
  });

  const side = document.getElementById('side');
  document.getElementById('menuBtn')?.addEventListener('click', () => side.classList.toggle('open'));
  document.addEventListener('click', e => { if (side.classList.contains('open') && !side.contains(e.target) && !e.target.closest('#menuBtn')) side.classList.remove('open'); });

  const toast = document.querySelector('.toast');
  if (toast) setTimeout(() => { toast.classList.add('out'); setTimeout(() => toast.remove(), 350); }, 4200);

  // Animated bars + rings
  requestAnimationFrame(() => setTimeout(() => {
    document.querySelectorAll('[data-w]').forEach(el => el.style.width = el.dataset.w + '%');
    document.querySelectorAll('[data-offset]').forEach(el => el.style.strokeDashoffset = el.dataset.offset);
  }, 60));

  // Delete confirmation dialog
  const dlg = document.getElementById('confirmDlg');
  document.querySelectorAll('form.js-delete').forEach(form => {
    form.addEventListener('submit', ev => {
      if (!dlg.showModal) return;               // old browser: let it submit
      ev.preventDefault();
      document.getElementById('dlgText').textContent = form.dataset.msg ||
        ('This permanently removes ' + form.dataset.name + (form.action.indexOf('delete_student') > -1 ? ' and all of their marks.' : '.'));
      dlg.returnValue = ''; dlg.showModal();
      dlg.onclose = () => { if (dlg.returnValue === 'ok') form.submit(); };
    });
  });

  // Student table: search, status filter, division filter, sort
  const table = document.getElementById('studentTable');
  if (!table) return;
  const rows = [...table.tBodies[0].rows].filter(r => r.dataset.search !== undefined);
  const q = document.getElementById('q'), div = document.getElementById('divFilter');
  const none = document.getElementById('noMatch');
  let status = 'all';
  function apply() {
    const term = q.value.trim().toLowerCase(); let shown = 0;
    rows.forEach(r => {
      const ok = (!term || r.dataset.search.includes(term)) &&
                 (status === 'all' || r.dataset.status === status) &&
                 (!div.value || r.dataset.div === div.value);
      r.hidden = !ok; if (ok) shown++;
    });
    none.hidden = shown !== 0;
  }
  q.addEventListener('input', apply); div.addEventListener('change', apply);
  document.querySelectorAll('.pill[data-filter]').forEach(p => p.addEventListener('click', () => {
    document.querySelectorAll('.pill[data-filter]').forEach(x => x.classList.remove('on'));
    p.classList.add('on'); status = p.dataset.filter; apply();
  }));
  table.querySelectorAll('th[data-sort]').forEach((th, _, all) => th.addEventListener('click', () => {
    const idx = th.cellIndex, dir = th.classList.contains('asc') ? -1 : 1;
    all.forEach(x => x.classList.remove('asc', 'desc'));
    th.classList.add(dir === 1 ? 'asc' : 'desc');
    const val = r => { const v = r.cells[idx].dataset.v ?? ''; return isNaN(v) || v === '' ? v.toLowerCase() : parseFloat(v); };
    rows.sort((a, b) => (val(a) > val(b) ? 1 : val(a) < val(b) ? -1 : 0) * dir)
        .forEach(r => table.tBodies[0].appendChild(r));
  }));
})();
