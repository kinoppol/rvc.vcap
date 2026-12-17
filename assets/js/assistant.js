(function () {
  const providers = JSON.parse(document.getElementById('ai-config').textContent);
  const csrf = document.querySelector('meta[name=csrf]').content;
  const KEY = 'vcap_chat_' + csrf.slice(0, 16);
  let history = [];
  try { history = JSON.parse(sessionStorage.getItem(KEY)) || []; } catch (e) {}

  const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  };

  const SPARK = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.8 4.7 4.7 1.8-4.7 1.8L12 16l-1.8-4.7-4.7-1.8 4.7-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/></svg>';
  const fab = el('button', 'ai-fab no-print');
  fab.innerHTML = SPARK;
  fab.type = 'button';
  fab.title = 'ผู้ช่วย AI';
  const panel = el('section', 'ai-panel no-print');
  panel.hidden = true;
  const head = el('header');
  const select = el('select');
  providers.forEach(p => p.models.forEach(m => {
    const o = el('option', '', p.name + ' · ' + m);
    o.value = JSON.stringify([p.id, m]);
    select.appendChild(o);
  }));
  const clear = el('button', 'btn tiny', 'ล้าง');
  const close = el('button', 'btn tiny', '✕');
  const title = el('b', 'ai-title');
  title.innerHTML = SPARK + '<span>ผู้ช่วย AI</span>';
  head.append(title, select, clear, close);
  const log = el('div', 'ai-log');
  const form = el('form', 'ai-input');
  const mic = el('button', 'btn');
  mic.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>';
  mic.type = 'button';
  const text = el('textarea');
  text.rows = 2;
  text.placeholder = 'พิมพ์หรือกดไมค์เพื่อพูด...';
  const send = el('button', 'btn primary', 'ส่ง');
  form.append(mic, text, send);
  panel.append(head, log, form);
  document.body.append(fab, panel);

  const add = (cls, content) => {
    const n = el('div', 'msg ' + cls, content);
    log.appendChild(n);
    log.scrollTop = log.scrollHeight;
    return n;
  };
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(history.slice(-20))); } catch (e) {} };
  const greet = () => add('assistant', 'สวัสดีครับ ถามเรื่องแฟ้มผลงาน หรือสั่งให้ช่วยทำงานตามสิทธิ์ของคุณได้เลย');
  greet();
  history.forEach(m => add(m.role, m.content));

  fab.onclick = () => { panel.hidden = !panel.hidden; if (!panel.hidden) text.focus(); };
  close.type = clear.type = 'button';
  close.onclick = () => { panel.hidden = true; };
  clear.onclick = () => { history = []; save(); log.textContent = ''; greet(); };

  async function post(page, data) {
    const r = await fetch('index.php?p=' + page, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(data)
    });
    const j = await r.json().catch(() => null);
    if (!j) throw new Error('เซิร์ฟเวอร์ตอบผิดรูปแบบ (เข้าสู่ระบบใหม่แล้วลองอีกครั้ง)');
    if (j.error) throw new Error(j.error);
    return j;
  }

  function pendingCard(p) {
    const card = add('confirm', p.text);
    const row = el('div', 'row');
    const yes = el('button', 'btn small primary', 'ยืนยัน');
    const no = el('button', 'btn small', 'ยกเลิก');
    const answer = async ok => {
      yes.disabled = no.disabled = true;
      try {
        const j = await post('ai_confirm', { id: p.id, ok: ok });
        row.textContent = j.message;
        history.push({ role: 'assistant', content: j.message + ': ' + p.text });
        save();
        if (j.changed) {
          const reload = el('button', 'btn small', 'โหลดหน้าใหม่เพื่อดูผล');
          reload.type = 'button';
          reload.onclick = () => location.reload();
          row.append(' ', reload);
        }
      } catch (e) { row.textContent = e.message; }
    };
    yes.type = no.type = 'button';
    yes.onclick = () => answer(true);
    no.onclick = () => answer(false);
    row.append(yes, no);
    card.appendChild(row);
    log.scrollTop = log.scrollHeight;
  }

  form.onsubmit = async e => {
    e.preventDefault();
    const q = text.value.trim();
    if (!q || send.disabled) return;
    const [provider, model] = JSON.parse(select.value);
    text.value = '';
    add('user', q);
    history.push({ role: 'user', content: q });
    send.disabled = true;
    const wait = add('assistant typing', 'กำลังคิด...');
    try {
      const j = await post('ai_chat', { provider: provider, model: model, messages: history });
      wait.remove();
      if (j.note) add('note', j.note);
      add('assistant', j.reply);
      history.push({ role: 'assistant', content: j.reply });
      j.pending.forEach(pendingCard);
    } catch (err) {
      wait.remove();
      add('note', err.message);
      history.pop();
    }
    save();
    send.disabled = false;
  };
  text.onkeydown = e => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
  };

  /* เสียงเป็นข้อความด้วย Web Speech API ของเบราว์เซอร์ */
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  let rec = null;
  mic.title = 'พูดแทนการพิมพ์';
  mic.onclick = () => {
    if (!SR) { add('note', 'เบราว์เซอร์นี้ไม่รองรับการแปลงเสียงเป็นข้อความ ใช้ Chrome หรือ Edge'); return; }
    if (rec) { rec.stop(); return; }
    rec = new SR();
    rec.lang = 'th-TH';
    rec.interimResults = true;
    rec.continuous = false;
    const before = text.value ? text.value + ' ' : '';
    rec.onresult = ev => { text.value = before + Array.from(ev.results).map(r => r[0].transcript).join(''); };
    rec.onerror = ev => add('note', ev.error === 'not-allowed' ? 'ยังไม่ได้อนุญาตไมโครโฟน (ต้องใช้ https หรือ localhost)' : 'รับเสียงไม่สำเร็จ: ' + ev.error);
    rec.onend = () => { rec = null; mic.classList.remove('rec'); };
    mic.classList.add('rec');
    rec.start();
  };
})();
