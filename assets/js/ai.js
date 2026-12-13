// AI Insights page: feedback, class Q&A, what-if predictor
(function () {
  const csrf = document.getElementById('csrf')?.value;
  const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  function render(text) {                       // tiny safe markdown: **bold**, "- " bullets
    const lines = esc(text).split('\n').map(l => l.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>'));
    let html = '', open = false;
    lines.forEach(l => {
      if (/^\s*[-•*]\s+/.test(l)) { if (!open) { html += '<ul>'; open = true; } html += '<li>' + l.replace(/^\s*[-•*]\s+/, '') + '</li>'; }
      else { if (open) { html += '</ul>'; open = false; } if (l.trim()) html += '<p>' + l + '</p>'; }
    });
    return html + (open ? '</ul>' : '');
  }
  async function post(data) {
    const fd = new FormData(); fd.append('csrf', csrf);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    try { return await (await fetch('ai_api.php', { method: 'POST', body: fd })).json(); }
    catch (e) { return { ok: false, error: 'Could not reach the server.' }; }
  }
  function show(box, r) {
    box.hidden = false;
    if (!r.ok) { box.className = 'ai-out err'; box.textContent = r.error; return; }
    box.className = 'ai-out';
    box.innerHTML = '<span class="src ' + r.source + '">' + (r.source === 'claude' ? 'Written by Claude' : 'Smart summary · offline') + '</span>'
      + render(r.text) + (r.note ? '<p class="muted sm">' + esc(r.note) + '</p>' : '');
  }

  const fb = document.getElementById('fbBtn');
  fb?.addEventListener('click', async () => {
    const box = document.getElementById('fbOut'); fb.disabled = true; fb.textContent = 'Thinking…';
    show(box, await post({ action: 'feedback', id: fb.dataset.id }));
    fb.disabled = false; fb.textContent = 'Regenerate';
  });

  const form = document.getElementById('askForm');
  form?.addEventListener('submit', async e => {
    e.preventDefault();
    const input = form.elements.q, log = document.getElementById('chatLog'), q = input.value.trim(); if (!q) return;
    log.insertAdjacentHTML('beforeend', '<div class="msg me">' + esc(q) + '</div>');
    const slot = document.createElement('div'); slot.className = 'msg bot'; slot.textContent = 'Thinking…'; log.appendChild(slot);
    input.value = ''; const btn = form.querySelector('button'); btn.disabled = true;
    const r = await post({ action: 'ask', q });
    slot.innerHTML = r.ok ? render(r.text) : '<span class="muted">' + esc(r.error) + '</span>';
    btn.disabled = false; log.scrollTop = log.scrollHeight;
  });
  document.querySelectorAll('.suggest button').forEach(b => b.addEventListener('click', () => { form.elements.q.value = b.textContent; form.requestSubmit(); }));

  // What-if: simple linear regression learned from the class
  const wf = document.getElementById('whatif');
  if (wf && window.REG) {
    const sel = document.getElementById('wfSub'), rng = document.getElementById('wfMark'), val = document.getElementById('wfVal'), out = document.getElementById('wfOut');
    const draw = () => {
      const i = sel.value, x = +rng.value; val.textContent = x; out.innerHTML = '';
      Object.entries(window.REG[i] || {}).forEach(([j, f]) => {
        const y = Math.max(0, Math.min(100, Math.round(f.b + f.m * x)));
        const col = y >= 90 ? 'o' : y >= 80 ? 'aplus' : y >= 70 ? 'a' : y >= 60 ? 'bplus' : y >= 50 ? 'b' : y >= 40 ? 'c' : 'f';
        out.insertAdjacentHTML('beforeend',
          '<div class="sub-row"><div class="top"><span>' + esc(window.SUBN[j]) + '</span><b class="tnum">≈ ' + y + '</b></div>' +
          '<div class="bar" style="--c:var(--c-' + col + ')"><b style="width:' + y + '%"></b></div>' +
          '<div class="meta">correlation r = ' + f.r + ' · learned from ' + f.n + ' students' + (Math.abs(f.r) < 0.4 ? ' · weak link, treat loosely' : '') + '</div></div>');
      });
      if (!out.innerHTML) out.innerHTML = '<p class="muted">Not enough data yet (needs 4+ students with both subjects).</p>';
    };
    sel.addEventListener('change', draw); rng.addEventListener('input', draw); draw();
  }
})();
