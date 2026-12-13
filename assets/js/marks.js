// Live grade, SGPA ring and keyboard flow for add_result.php
const RING_C = 2 * Math.PI * 64;
function gradeFromMarks(m) {
  if (m >= 90) return { g: 'O',  p: 10, cls: 'g-o' };
  if (m >= 80) return { g: 'A+', p: 9,  cls: 'g-aplus' };
  if (m >= 70) return { g: 'A',  p: 8,  cls: 'g-a' };
  if (m >= 60) return { g: 'B+', p: 7,  cls: 'g-bplus' };
  if (m >= 50) return { g: 'B',  p: 6,  cls: 'g-b' };
  if (m >= 40) return { g: 'C',  p: 5,  cls: 'g-c' };
  return { g: 'F', p: 0, cls: 'g-f' };
}
function readMarks(id) {
  const v = document.getElementById('m' + id).value.trim();
  if (v === '' || isNaN(+v)) return null;
  return Math.min(100, Math.max(0, Math.round(+v)));
}
function updateAll() {
  let cr = 0, wp = 0, filled = 0, fails = 0, sum = 0;
  SUBJECTS.forEach(s => {
    const input = document.getElementById('m' + s.id);
    const cell = document.getElementById('grade_' + s.id);
    const m = readMarks(s.id);
    input.classList.toggle('bad', m !== null && (m < PASS_MARK || +input.value > 100));
    if (m === null) { cell.innerHTML = '<span class="muted">—</span>'; return; }
    const info = gradeFromMarks(m);
    cell.innerHTML = '<span class="chip ' + info.cls + '">' + info.g + '</span>';
    wp += info.p * s.credits; cr += s.credits; filled++; sum += m;
    if (m < PASS_MARK) fails++;
  });
  const done = filled === SUBJECTS.length;
  const sgpa = cr ? wp / cr : 0;
  const ring = document.getElementById('liveRing');
  ring.style.strokeDashoffset = RING_C * (1 - sgpa / 10);
  ring.style.stroke = !filled ? 'var(--line)' : (fails ? 'var(--fail)' : 'var(--pass)');
  document.getElementById('liveSGPA').textContent = filled ? sgpa.toFixed(2) : '—';
  document.getElementById('liveFilled').textContent = filled + ' / ' + SUBJECTS.length;
  document.getElementById('liveAvg').textContent = filled ? (sum / filled).toFixed(1) + '%' : '—';
  const st = document.getElementById('liveState');
  st.textContent = !filled ? 'Start typing marks' : !done ? 'Keep going…' : (fails ? 'Fail · ' + fails + ' subject' + (fails > 1 ? 's' : '') + ' below ' + PASS_MARK : 'Pass');
  st.style.color = done ? (fails ? 'var(--fail)' : 'var(--pass)') : 'var(--muted)';
}
function initMarks(subjects) {
  window.SUBJECTS = subjects;
  const inputs = subjects.map(s => document.getElementById('m' + s.id));
  inputs.forEach((el, i) => {
    el.addEventListener('input', updateAll);
    el.addEventListener('keydown', e => {            // Enter = next subject, not submit
      if (e.key === 'Enter' && i < inputs.length - 1) { e.preventDefault(); inputs[i + 1].focus(); inputs[i + 1].select(); }
    });
  });
  document.getElementById('clearBtn')?.addEventListener('click', () => { inputs.forEach(el => el.value = ''); updateAll(); inputs[0].focus(); });
  updateAll();
}
