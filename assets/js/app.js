(function () {
  const drawQr = root => root.querySelectorAll('[data-qr]').forEach(el => {
    if (el.firstChild) return;
    if (!window.qrcode) return;
    const q = qrcode(0, 'M');
    q.addData(el.dataset.qr);
    q.make();
    el.innerHTML = q.createSvgTag({ cellSize: 4, margin: 4, scalable: true });
  });
  drawQr(document);

  document.addEventListener('click', e => {
    const t = e.target.closest('[data-confirm],[data-print],[data-menu],[data-copy],[data-select]');
    if (!t) return;
    if (t.dataset.confirm && !window.confirm(t.dataset.confirm)) { e.preventDefault(); return; }
    if (t.hasAttribute('data-print')) window.print();
    if (t.hasAttribute('data-menu')) document.body.classList.toggle('menu-open');
    if (t.hasAttribute('data-select')) t.select();
    if (t.dataset.copy) {
      (navigator.clipboard ? navigator.clipboard.writeText(t.dataset.copy) : Promise.reject())
        .then(() => { t.textContent = 'คัดลอกแล้ว ✓'; })
        .catch(() => window.prompt('คัดลอกลิงก์', t.dataset.copy));
    }
  });

  /* ---------- เล่นวิดีโอในแฟ้มผลงาน (กดพร้อม Ctrl/⌘ ยังเปิดแท็บใหม่ได้) ---------- */
  document.addEventListener('click', e => {
    const v = e.target.closest('[data-video]');
    if (!v || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const f = document.createElement('iframe');
    f.className = 'video no-print';
    f.title = v.getAttribute('aria-label');
    f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
    f.allowFullscreen = true;
    f.referrerPolicy = 'strict-origin-when-cross-origin'; // YouTube ไม่ยอมเล่นถ้าไม่ได้รับ origin
    f.src = v.dataset.video;
    v.replaceWith(f);
  });

  const role = document.querySelector('[data-role-select]');
  if (role) {
    const org = document.querySelector('[data-org]');
    const sync = () => { org.hidden = role.value === 'student'; };
    role.addEventListener('change', sync);
    sync();
  }
  document.querySelectorAll('[data-preset]').forEach(s => s.addEventListener('change', () => {
    const f = s.form;
    if (!s.value) return;
    f.elements.base_url.value = s.value;
    f.elements.name.value = s.options[s.selectedIndex].text;
  }));
  document.querySelectorAll('[data-filter]').forEach(i => i.addEventListener('input', () => {
    const k = i.value.toLowerCase();
    document.querySelectorAll(i.dataset.filter + ' label').forEach(l => { l.hidden = !l.textContent.toLowerCase().includes(k); });
  }));
  document.querySelectorAll('[data-filter]').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }));

  /* ---------- ฟอร์มใน dialog ---------- */
  document.addEventListener('click', e => {
    const open = e.target.closest('[data-open]');
    if (open) {
      const d = document.getElementById(open.dataset.open);
      if (d) { drawQr(d); d.showModal(); }
      return;
    }
    if (e.target.closest('[data-close]')) e.target.closest('dialog')?.close();
  });
  document.querySelectorAll('dialog[data-autoopen]').forEach(d => d.showModal());

  /* ---------- ตารางข้อมูล: เปลี่ยนเฉพาะผลลัพธ์ ไม่โหลดทั้งหน้า ---------- */
  let dtRun = 0;
  async function dtGo(box, href) {
    const run = ++dtRun;
    const out = box.querySelector('[data-dt-results]');
    out.classList.add('loading');
    try {
      const r = await fetch(href, { credentials: 'same-origin' });
      if (!r.ok || r.redirected) throw new Error('reload');
      const next = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('[data-dt-results]');
      if (!next) throw new Error('reload');
      if (run !== dtRun) return;
      out.innerHTML = next.innerHTML;
      out.classList.remove('loading');
      history.replaceState(null, '', href); // ฟอร์มที่ไม่มี action จะส่งกลับมาหน้าเดิมพร้อมตัวกรอง
    } catch {
      if (run === dtRun) location.href = href;
    }
  }
  function dtFilter(form) {
    const p = new URLSearchParams(location.search);
    ['pg', 'edit'].forEach(k => p.delete(k));
    new FormData(form).forEach((v, k) => {
      if (['sort', 'dir', 'per'].includes(k)) return;
      if (v === '') p.delete(k); else p.set(k, v);
    });
    dtGo(form.closest('[data-dt]'), 'index.php?' + p);
  }
  let dtTimer;
  document.addEventListener('submit', e => {
    if (!e.target.matches('.dt-tools')) return;
    e.preventDefault();
    clearTimeout(dtTimer);
    dtFilter(e.target);
  });
  document.addEventListener('input', e => {
    const form = e.target.closest('.dt-tools');
    if (!form) return;
    clearTimeout(dtTimer);
    dtTimer = setTimeout(() => dtFilter(form), e.target.matches('select') ? 0 : 350);
  });
  document.addEventListener('change', e => {
    if (e.target.matches('[data-dt-size]')) dtGo(e.target.closest('[data-dt]'), e.target.value);
  });
  document.addEventListener('click', e => {
    const a = e.target.closest('.dt-pages a, a.dt-sort');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    e.preventDefault();
    dtGo(a.closest('[data-dt]'), a.getAttribute('href'));
  });

  /* ภาพเคลื่อนไหวระหว่างรอ (git / migration / ทดสอบ API) */
  let overlay, timers = [];
  function show(form) {
    form.closest('dialog')?.close(); // dialog อยู่ชั้นบนสุด จะบังภาพรอ
    overlay = document.createElement('div');
    overlay.className = 'busy-overlay';
    overlay.innerHTML = '<div class="busy-box" role="alertdialog" aria-live="polite"><div class="busy-spin"></div><p class="busy-title"></p><div class="busy-step"></div>' +
      '<div class="busy-bar"></div><div class="busy-meta">ผ่านไป <span>0:00</span> นาที</div><div class="busy-warn">กรุณาอย่าปิดหรือรีเฟรชหน้านี้</div></div>';
    document.body.appendChild(overlay);
    const steps = (form.dataset.busySteps || 'กำลังดำเนินการ').split('|');
    const step = overlay.querySelector('.busy-step');
    const time = overlay.querySelector('.busy-meta span');
    overlay.querySelector('.busy-title').textContent = form.dataset.busy;
    step.textContent = steps[0] + '…';
    const start = Date.now();
    let i = 0;
    timers = [
      setInterval(() => { const s = Math.floor((Date.now() - start) / 1000); time.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }, 1000),
      setInterval(() => { if (i < steps.length - 1) step.textContent = steps[++i] + '…'; }, 5000)
    ];
    form.querySelectorAll('button').forEach(b => { b.disabled = true; });
  }
  document.addEventListener('submit', e => {
    const form = e.target.closest('form[data-busy]');
    if (!form) return;
    const btn = e.submitter;
    // ปุ่มจะถูกปิด จึงคัดลอกค่า name/value ของปุ่มไว้ก่อน
    if (btn && btn.name) {
      const h = document.createElement('input');
      h.type = 'hidden'; h.name = btn.name; h.value = btn.value;
      form.appendChild(h);
    }
    setTimeout(() => { if (!e.defaultPrevented) show(form); }, 0);
  });
  window.addEventListener('pageshow', e => {
    if (!e.persisted || !overlay) return;
    timers.forEach(clearInterval);
    overlay.remove();
    document.querySelectorAll('form[data-busy] button').forEach(b => { b.disabled = false; });
  });
})();
