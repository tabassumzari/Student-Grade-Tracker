const { JSDOM, CookieJar, requestInterceptor, VirtualConsole } = require('jsdom');
const B = 'http://127.0.0.1:8099'; let P = 0, F = 0;
const ok = (c, m, x = '') => { c ? P++ : F++; console.log((c ? 'PASS  ' : 'FAIL  ') + m + (c ? '' : '  ' + x)); };
const RES = { interceptors: [requestInterceptor(req => req.url.startsWith(B) ? undefined : new Response('', { status: 204 }))] };
const jar = new CookieJar();
async function signIn() {
  let r = await fetch(B + '/login.php'); const sid = r.headers.getSetCookie()[0].split(';')[0];
  const csrf = (await r.text()).match(/name="csrf" value="([a-f0-9]+)"/)[1];
  r = await fetch(B + '/login.php', { method: 'POST', redirect: 'manual', headers: { 'content-type': 'application/x-www-form-urlencoded', cookie: sid },
    body: new URLSearchParams({ csrf, username: 'admin', password: 'admin123' }) });
  const sid2 = (r.headers.getSetCookie()[0] || sid).split(';')[0]; jar.setCookieSync(sid2 + '; Path=/', B);
}
async function open(path) {
  const errs = [];
  const vc = new VirtualConsole(); vc.on('jsdomError', e => { if (!/fonts.googleapis/.test(e.message)) errs.push(e.message); }); vc.on('error', e => errs.push(String(e)));
  const dom = await JSDOM.fromURL(B + '/' + path, { runScripts: 'dangerously', resources: RES, cookieJar: jar, pretendToBeVisual: true, virtualConsole: vc,
    beforeParse(w) { w.matchMedia = () => ({ matches: false }); } });
  await new Promise(r => setTimeout(r, 700)); dom.errs = errs; return dom;
}
const $ = (d, s) => d.window.document.querySelector(s), $$ = (d, s) => [...d.window.document.querySelectorAll(s)];
const fire = (el, t) => el.dispatchEvent(new el.ownerDocument.defaultView.Event(t, { bubbles: true }));
(async () => {
  await signIn();
  // ---- Dashboard
  let d = await open('index.php');
  ok(d.errs.length === 0, 'index.php: no JS errors', d.errs.join('|'));
  const rows = () => $$(d, '#studentTable tbody tr[data-search]');
  const vis = () => rows().filter(r => !r.hidden).length;
  ok(rows().length === 8, 'dashboard lists 8 students');
  const q = $(d, '#q'); q.value = 'priya'; fire(q, 'input'); ok(vis() === 1, 'search "priya" -> 1 row', vis());
  q.value = '21ce00'; fire(q, 'input'); ok(vis() === 8, 'search by roll prefix -> 8 rows', vis());
  q.value = ''; fire(q, 'input');
  const pill = f => $$(d, '.pill').find(p => p.dataset.filter === f);
  pill('fail').click(); ok(vis() === 1, 'filter Fail -> 1 (Aditya)', vis());
  pill('incomplete').click(); ok(vis() === 1, 'filter Incomplete -> 1 (Karan)', vis());
  pill('pass').click(); ok(vis() === 6, 'filter Pass -> 6', vis());
  pill('all').click();
  const div = $(d, '#divFilter'); div.value = 'C'; fire(div, 'change'); ok(vis() === 2, 'division C -> 2', vis()); div.value = ''; fire(div, 'change');
  q.value = 'zzzz'; fire(q, 'input'); ok(!$(d, '#noMatch').hidden, 'empty-state shown when nothing matches'); q.value = ''; fire(q, 'input');
  const sgTh = $$(d, 'th[data-sort]')[4]; sgTh.click(); const first = rows()[0].dataset.search.split(' ')[0];
  sgTh.click(); const sg = () => rows().map(r => parseFloat(r.cells[4].dataset.v));
  ok(sg().every((v, i, a) => !i || a[i - 1] >= v), 'SGPA sort toggles to descending', sg().join());
  ok(rows()[0].dataset.search.startsWith('priya'), 'top of SGPA-desc is Priya (9.32)', rows()[0].dataset.search);
  ok(!!$(d, '.user-box') && /Administrator/.test($(d, '.user-box').textContent), 'sidebar shows signed-in user + sign-out');
  d.window.close();

  // ---- Marks entry (live SGPA ring)
  d = await open('add_result.php?id=7');
  ok(d.errs.length === 0, 'add_result.php: no JS errors', d.errs.join('|'));
  const inp = n => $(d, '#m' + n);
  ok($(d, '#liveSGPA').textContent === '—' || $(d, '#liveFilled').textContent.startsWith('3'), 'prefilled marks counted (3/6)', $(d, '#liveFilled').textContent);
  [[4, 70], [5, 60], [6, 50]].forEach(([n, v]) => { inp(n).value = v; fire(inp(n), 'input'); });
  // 55,47,60,70,60,50 -> pts 6,5,7,8,7,6 -> (6+5+7+8)*4 + (7+6)*3 = 104+39 = 143/22 = 6.50
  ok($(d, '#liveSGPA').textContent === '6.50', 'live SGPA = 6.50 (hand-calc 143/22)', $(d, '#liveSGPA').textContent);
  ok($(d, '#liveState').textContent === 'Pass', 'state says Pass', $(d, '#liveState').textContent);
  inp(2).value = 35; fire(inp(2), 'input');
  ok(/Fail/.test($(d, '#liveState').textContent) && inp(2).classList.contains('bad'), 'mark 35 -> Fail state + red input', $(d, '#liveState').textContent);
  ok($(d, '#grade_2').textContent.trim() === 'F', 'grade chip updates to F');
  inp(1).focus(); inp(1).dispatchEvent(new d.window.KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
  ok(d.window.document.activeElement === inp(2), 'Enter moves focus to next subject');
  $(d, '#clearBtn').click(); ok($$(d, '.mark-row input').every(i => i.value === '') && $(d, '#liveSGPA').textContent === '—', 'Clear all resets inputs and ring');
  d.window.close();

  // ---- AI page: what-if predictor
  d = await open('ai_insights.php?id=7');
  ok(d.errs.length === 0, 'ai_insights.php: no JS errors', d.errs.join('|'));
  const sel = $(d, '#wfSub'), rng = $(d, '#wfMark');
  ok(!!sel && $$(d, '#wfOut .sub-row').length === 5, 'what-if renders 5 predicted subjects', $$(d, '#wfOut .sub-row').length);
  rng.value = 90; fire(rng, 'input'); const hi = parseInt($(d, '#wfOut .top b').textContent.replace(/\D/g, ''));
  rng.value = 40; fire(rng, 'input'); const lo = parseInt($(d, '#wfOut .top b').textContent.replace(/\D/g, ''));
  ok(hi > lo && hi <= 100 && lo >= 0, 'what-if prediction rises with input and stays in 0-100', `90->${hi}, 40->${lo}`);
  ok(/<(?!\/)(script)/i.test($(d, '#chatLog').innerHTML) === false, 'chat log has no injected scripts');
  // chat XSS: simulate a malicious bot reply through render path via fetch stub
  d.window.fetch = async () => ({ json: async () => ({ ok: true, source: 'claude', text: '- **hi** <img src=x onerror=alert(1)>\n- two' }) });
  const form = $(d, '#askForm'); form.elements.q.value = 'test'; fire(form, 'submit'); await new Promise(r => setTimeout(r, 300));
  const bot = [...$$(d, '.msg.bot')].pop();
  ok(bot.querySelectorAll('li').length === 2 && !bot.querySelector('img') && bot.querySelector('strong'), 'chat renders bullets/bold and escapes HTML (XSS-safe)', bot.innerHTML);
  d.window.close();

  // ---- Theme toggle, toast, marksheet
  d = await open('view_student.php?id=2');
  ok(d.errs.length === 0, 'view_student.php: no JS errors', d.errs.join('|'));
  const before = d.window.document.documentElement.dataset.theme; $(d, '#themeBtn').click();
  ok(d.window.document.documentElement.dataset.theme !== before && d.window.localStorage.getItem('sgt-theme') === d.window.document.documentElement.dataset.theme, 'dark-mode toggle works and persists');
  ok($$(d, '.bar b[data-w]').every(b => b.style.width !== ''), 'progress bars animate to their widths');
  ok($(d, '.ring .val').style.strokeDashoffset !== '', 'SGPA ring animates');
  d.window.close();

  // ---- Subjects page: row inputs really belong to their row's form (browser-level check)
  d = await open('manage_subjects.php');
  ok(d.errs.length === 0, 'manage_subjects.php: no JS errors', d.errs.join('|'));
  const f1 = $(d, 'form#f1');
  ok(!!f1 && ['code', 'name', 'credits', 'semester', 'id', 'csrf'].every(n => f1.elements[n]), 'row form #f1 owns code/name/credits/semester + id + csrf (Save will submit them)', f1 && [...f1.elements].map(e => e.name).join(','));
  const fd = new d.window.FormData(f1); fd.set('credits', '3');
  ok(fd.get('code') === 'CS501' && fd.get('credits') === '3' && fd.get('id') === '1', 'FormData for the row carries its own values (CS501, id 1)');
  ok(f1.elements.credits !== $$(d, 'form#f2')[0].elements.credits, 'each row has its own separate inputs');
  ok($$(d, 'form.js-delete')[0].dataset.msg.includes('mark(s)'), 'delete confirmation message mentions the marks that will go');
  d.window.close();

  // ---- Term switcher + import page + history
  d = await open('index.php');
  const sem = $(d, 'select[name=sem]'), yr = $(d, 'select[name=year]');
  ok(sem && yr && sem.getAttribute('onchange') && [...sem.options].some(o => o.value === '4') && [...yr.options].some(o => o.value === '2023'), 'term switcher has Sem 4 / 2023 and submits on change');
  ok(sem.closest('form').action.endsWith('set_term.php') && sem.closest('form').querySelector('[name=csrf]') && sem.closest('form').querySelector('[name=back]').value === 'index.php', 'switcher posts to set_term.php with CSRF + return page');
  ok($$(d, 'a').some(a => /marksheet_pdf\.php\?all=1/.test(a.href)), 'dashboard links to the bulk PDF');
  d.window.close();
  d = await open('import.php');
  const fi = $(d, 'input[type=file]'); ok(fi && fi.required && /csv/.test(fi.accept) && fi.form.enctype === 'multipart/form-data', 'import form: required .csv file input, multipart');
  ok($$(d, 'a').some(a => /template=1/.test(a.href)), 'import page links the template download');
  d.window.close();
  d = await open('view_student.php?id=1');
  ok($$(d, '.board .bar b[data-w]').length >= 2, 'semester history bars rendered (Sem 4 + Sem 5)');
  ok($$(d, 'a').some(a => /marksheet_pdf\.php\?id=1/.test(a.href)), 'marksheet has Download PDF button');
  d.window.close();
  console.log(`TOTAL: ${P} passed, ${F} failed`); process.exit(F ? 1 : 0);
})().catch(e => { console.log('HARNESS ERROR', e); process.exit(2); });
