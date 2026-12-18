// Редактиране на банера и долния надпис + подредба на ястията.
(() => {
  const q = s => document.querySelector(s);
  const targets = { footer_note: q('.footer span') };
  const labels = { footer_note: 'Надпис в долната част на страницата' };
  const img = q('#heroImage');
  const email = q('#customerEmail');
  let showEmail = true;
  let banner = '', bannerKnown = false;
  const bannerFallback = () => { if (bannerKnown && !img.dataset.fb) { img.dataset.fb = '1'; img.src = banner || 'banner.jpg'; } };
  img.addEventListener('error', bannerFallback);

  const FONTS = ['Manrope', 'Cormorant', 'Arial', 'Georgia', 'Times New Roman', 'Verdana', 'Courier New'];
  const SIZES = [12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 60];
  const panel = document.createElement('div');
  panel.innerHTML =
    '<div class="field"><label for="sc_intro">Текст в горната част на сайта</label>' +
    '<div class="rte-bar" role="toolbar" aria-label="Форматиране">' +
    '<button type="button" data-cmd="bold" title="Получер"><b>B</b></button><button type="button" data-cmd="italic" title="Курсив"><i>I</i></button><button type="button" data-cmd="underline" title="Подчертан"><u>U</u></button>' +
    '<select id="rte_font" aria-label="Шрифт"><option value="">Шрифт</option>' + FONTS.map(f => `<option>${f}</option>`).join('') + '</select>' +
    '<select id="rte_size" aria-label="Големина"><option value="">Размер</option>' + SIZES.map(n => `<option value="${n}">${n}</option>`).join('') + '</select>' +
    '<button type="button" data-cmd="justifyLeft" title="Наляво">⬅</button><button type="button" data-cmd="justifyCenter" title="В центъра">↔</button><button type="button" data-cmd="justifyRight" title="Надясно">➡</button>' +
    '<label>Цвят на текста <input type="color" id="rte_color" value="#202124"></label>' +
    '<label>Основен цвят <input type="color" id="rte_base" value="#202124"></label>' +
    '<label>Фон на полето <input type="color" id="rte_bg" value="#ffffff"></label></div>' +
    '<div class="rte-bar"><span class="tiny">Преглед като на:</span><button type="button" data-view="1164" aria-pressed="true">Компютър</button><button type="button" data-view="354" aria-pressed="false">Телефон</button></div>' +
    '<div id="sc_wrap" style="overflow:hidden;margin:0 auto"><div id="sc_intro" class="intro" contenteditable="true" role="textbox" aria-multiline="true" style="margin:0;transform-origin:0 0"></div></div></div>' +
    '<div class="field"><label for="sc_file">Снимка за банера (широка, хоризонтална)</label><input id="sc_file" type="file" accept="image/jpeg,image/png,image/webp"><img id="sc_preview" alt="Преглед на банера" style="display:block;width:100%;height:auto;max-height:260px;object-fit:contain;object-position:center;background:#f7ece7;margin-top:8px" hidden></div>' +
    '<div class="field"><label for="sc_delivery">Доставка за гр. София (€)</label><input id="sc_delivery" type="number" min="0" max="1000" step="0.01" inputmode="decimal"></div>' +
    '<div class="field"><label for="sc_min">Минимална сума за поръчка (€, без доставката)</label><input id="sc_min" type="number" min="0" max="1000" step="0.01" inputmode="decimal"></div>' +
    Object.entries(labels).map(([k, t]) => `<div class="field"><label for="sc_${k}">${t}</label><input id="sc_${k}" maxlength="600"></div>`).join('') +
    '<button type="button" id="sc_email" style="display:block;margin-bottom:14px"></button><div class="status" id="sc_status" aria-live="polite"></div>';
  const settingsForm = q('#settingsForm');
  settingsForm.insertBefore(panel, q('#backupBlock'));
  panel.after(...[]); // панелът остава във формата; запазването е с общия бутон
  q('#settingTitle').required = false;

  const toggle = q('#sc_email');
  function applyEmail() {
    email.closest('.field').style.display = showEmail ? '' : 'none';
    email.disabled = !showEmail;
    if (!showEmail) email.value = '';
    toggle.textContent = showEmail ? 'Изключи полето „Имейл (по желание)“' : 'Включи полето „Имейл (по желание)“';
  }
  applyEmail();
  toggle.addEventListener('click', async () => {
    try {
      const j = await post({ action: 'email_field', show: !showEmail, footer_note: targets.footer_note.textContent });
      showEmail = !!Number(j.content.show_email); applyEmail();
      toast(showEmail ? 'Полето Имейл е включено.' : 'Полето Имейл е изключено.');
    } catch (err) { toast(err.message); }
  });

  // ---- Редактор на свободен текст ----
  const ed = q('#sc_intro'), pub = q('.intro'), wrap = q('#sc_wrap');
  // Същата ширина като на страницата за клиентите, смалена с transform, така че текстът се пренася съвсем еднакво.
  let viewW = 1164;
  function fit() {
    const avail = wrap.parentElement.clientWidth || viewW;
    const s = Math.min(1, avail / viewW);
    ed.style.width = viewW + 'px';
    const phone = viewW < 600;
    ed.style.padding = phone ? '8px 16px 11px' : ''; ed.style.borderRadius = phone ? '18px' : '';
    ed.style.transform = `scale(${s})`;
    wrap.style.width = Math.round(viewW * s) + 'px';
    wrap.style.height = Math.ceil(ed.offsetHeight * s) + 'px';
  }
  new ResizeObserver(fit).observe(ed);
  addEventListener('resize', fit);
  panel.querySelectorAll('[data-view]').forEach(b => b.addEventListener('click', () => {
    viewW = +b.dataset.view;
    panel.querySelectorAll('[data-view]').forEach(x => x.setAttribute('aria-pressed', x === b));
    fit();
  }));
  q('.tab-btn[data-tab="settings"]')?.addEventListener('click', () => setTimeout(fit, 0));
  let introHtml = '', introBg = '', introColor = '', saved = null;
  const esc = t => String(t || '').replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
  function defaultIntro() {
    const s = state.settings || {};
    return `<div><span style="font-family:Cormorant,Georgia,serif;font-size:40px">${esc(s.title)}</span></div><div><span style="font-size:14px">${esc(s.subtitle)}</span></div>` +
      `<div><b>${esc(s.deadline)}</b></div><div><span style="font-size:14px">${esc(s.contact)}</span></div>`;
  }
  function paint(el, html, bg, color) {
    el.innerHTML = html || defaultIntro();
    el.style.background = bg || ''; el.style.color = color || '';
  }
  // На страницата за клиентите се показва само запазеният текст; при празен текст рамката се скрива.
  function paintPublic(html, bg, color) {
    pub.innerHTML = html || '';
    pub.style.background = bg || ''; pub.style.color = color || '';
    try { localStorage.setItem('introCache', JSON.stringify({ html, bg, color })); } catch {}
  }
  renderHeader = () => { document.title = state.settings.title; };
  const hex = (v, d) => /^#[0-9a-f]{6}$/i.test(v || '') ? v : d;
  function syncPickers() { q('#rte_bg').value = hex(introBg, '#ffffff'); q('#rte_base').value = hex(introColor, '#202124'); }

  let range = null;
  document.addEventListener('selectionchange', () => {
    const sel = document.getSelection();
    if (sel.rangeCount && ed.contains(sel.anchorNode)) range = sel.getRangeAt(0);
  });
  function run(fn) {
    ed.focus();
    if (range) { const sel = document.getSelection(); sel.removeAllRanges(); sel.addRange(range); }
    document.execCommand('styleWithCSS', false, true);
    fn();
  }
  panel.querySelector('.rte-bar').addEventListener('mousedown', e => { if (e.target.closest('button')) e.preventDefault(); });
  panel.querySelectorAll('[data-cmd]').forEach(b => b.addEventListener('click', () => run(() => document.execCommand(b.dataset.cmd))));
  q('#rte_font').addEventListener('change', e => { if (e.target.value) run(() => document.execCommand('fontName', false, e.target.value)); e.target.value = ''; });
  q('#rte_size').addEventListener('change', e => {
    const px = e.target.value; e.target.value = '';
    if (!px) return;
    run(() => {
      document.execCommand('styleWithCSS', false, false); // дава <font size=7>, което после превръщаме в px
      document.execCommand('fontSize', false, '7');
      ed.querySelectorAll('font[size="7"]').forEach(f => { const sp = document.createElement('span'); sp.style.fontSize = px + 'px'; sp.innerHTML = f.innerHTML; f.replaceWith(sp); });
    });
  });
  q('#rte_color').addEventListener('input', e => run(() => document.execCommand('foreColor', false, e.target.value)));
  q('#rte_base').addEventListener('input', e => { introColor = e.target.value; ed.style.color = introColor; });
  q('#rte_bg').addEventListener('input', e => { introBg = e.target.value; ed.style.background = introBg; });
  ed.addEventListener('paste', e => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); });

  // Запазва се с общия бутон „Запази настройките“.
  settingsForm.addEventListener('submit', async () => {
    const body = { banner, delivery_fee: q('#sc_delivery').value, min_order: q('#sc_min').value, footer_note: q('#sc_footer_note').value, intro_html: ed.innerHTML, intro_bg: introBg, intro_color: introColor };
    try { apply((await post(body)).content); img.src = 'api/banner.php?' + Date.now(); q('#sc_status').textContent = 'Текстът, банерът и надписът са запазени.'; }
    catch (err) { q('#sc_status').textContent = err.message; }
  });

  function apply(c) {
    if (c) {
      showEmail = !!Number(c.show_email); applyEmail();
      if (c.delivery_fee !== null && c.delivery_fee !== undefined) DELIVERY_FEE = Number(c.delivery_fee);
      if (c.min_order !== null && c.min_order !== undefined) MIN_ORDER = Number(c.min_order);
      renderSummary();
      introHtml = c.intro_html || ''; introBg = c.intro_bg || ''; introColor = c.intro_color || '';
      for (const k in targets) targets[k].textContent = c[k];
      banner = c.banner || ''; bannerKnown = true;
      if (img.complete && !img.naturalWidth) bannerFallback();
      
    }
    paintPublic(introHtml, introBg, introColor); paint(ed, introHtml, introBg, introColor); syncPickers();
    q('#sc_delivery').value = DELIVERY_FEE; q('#sc_min').value = MIN_ORDER;
    for (const k in labels) q('#sc_' + k).value = targets[k].textContent;
    q('#sc_preview').hidden = !banner;
    if (banner) q('#sc_preview').src = banner;
  }

  async function post(body) {
    const r = await fetch('api/site.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': adminCsrf }, body: JSON.stringify(body) });
    const j = await r.json();
    if (!r.ok || !j.success) throw new Error(j.message || 'Грешка при запис.');
    return j;
  }

  // Смалява снимката до 1600px ширина, за да се зарежда бързо.
  q('#sc_file').addEventListener('change', async e => {
    const file = e.target.files[0];
    if (!file) return;
    try {
      const bmp = await createImageBitmap(file);
      const scale = Math.min(1, 1600 / bmp.width);
      const c = document.createElement('canvas');
      c.width = Math.round(bmp.width * scale); c.height = Math.round(bmp.height * scale);
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      banner = c.toDataURL('image/jpeg', 0.85);
      q('#sc_preview').src = banner; q('#sc_preview').hidden = false;
      q('#sc_status').textContent = 'Натисни „Запази“, за да се покаже на клиентите.';
    } catch { q('#sc_status').textContent = 'Снимката не може да се отвори. Избери JPG, PNG или WebP.'; }
  });

  // Стрелки за подредба под списъка с ястия.
  const list = q('#adminItemList');
  const original = renderAdminList;
  renderAdminList = selected => {
    original(selected);
    list.querySelectorAll('[data-item-id]').forEach((btn, i) => {
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;gap:4px;align-items:stretch';
      btn.before(row);
      btn.style.flex = '1';
      row.append(btn);
      for (const [step, sign, name] of [[-1, '↑', 'Премести нагоре'], [1, '↓', 'Премести надолу']]) {
        const b = document.createElement('button');
        b.type = 'button'; b.textContent = sign; b.title = name; b.setAttribute('aria-label', name);
        b.style.minWidth = '36px';
        b.disabled = !state.menu[i + step];
        b.onclick = () => move(i, step, selected);
        row.append(b);
      }
    });
  };
  async function move(i, step, selected) {
    const menu = [...state.menu];
    [menu[i], menu[i + step]] = [menu[i + step], menu[i]];
    try {
      await post({ action: 'reorder', ids: menu.map(p => p.id) });
      state.menu = menu; renderAdminList(selected); renderMenu(); toast('Подредбата е запазена.');
    } catch (err) { toast(err.message); }
  }

  fetch('api/site.php', { cache: 'no-store' }).then(r => r.json()).then(j => apply(j.content)).catch(() => apply(null));
})();

// Изрязване и центриране на снимката на ястие + преглед в цял размер.
(() => {
  const RW = 1200, RH = 750; // 16:10, същото съотношение като картата в менюто
  const css = document.createElement('style');
  css.textContent = '.product-photo{height:auto!important;aspect-ratio:16/10;cursor:zoom-in}.upload-preview{width:128px;height:80px}' +
    '#photoModal{border:0;padding:0;background:transparent;max-width:96vw;max-height:96vh}#photoModal::backdrop{background:rgba(0,0,0,.85)}' +
    '#photoModal img{display:block;max-width:96vw;max-height:88vh;margin:auto}#photoModal button{display:block;margin:0 0 8px auto}';
  document.head.append(css);

  const modal = document.createElement('dialog');
  modal.id = 'photoModal';
  modal.innerHTML = '<form method="dialog"><button>✕ Затвори</button></form><img alt="">';
  document.body.append(modal);
  modal.addEventListener('click', e => { if (e.target.tagName !== 'BUTTON') modal.close(); });
  document.addEventListener('click', e => {
    const photo = e.target.closest('.product-photo');
    if (!photo) return;
    const big = modal.querySelector('img');
    big.src = photo.src; big.alt = photo.alt;
    modal.showModal();
  });

  const input = document.querySelector('#productImageFile');
  const preview = document.querySelector('#productPreview');
  const box = document.createElement('div');
  box.hidden = true;
  box.innerHTML = '<canvas width="1200" height="750" style="width:100%;max-width:480px;touch-action:none;cursor:move;border:1px solid var(--line);border-radius:8px"></canvas>' +
    '<label style="display:block">Увеличение <input type="range" step="0.01" style="width:220px;vertical-align:middle"></label>' +
    '<span class="tiny">Плъзни снимката, за да я центрираш. Така ще се вижда в менюто. После запази ястието.</span>';
  const adjust = document.createElement('button');
  adjust.type = 'button';
  adjust.textContent = 'Настрой кадъра на текущата снимка';
  input.closest('.field').append(adjust, box);
  const canvas = box.querySelector('canvas'), ctx = canvas.getContext('2d'), zoom = box.querySelector('input');
  let pic = null, x = 0, y = 0, drag = null;

  function draw() {
    const w = pic.width * zoom.value, h = pic.height * zoom.value;
    // При голяма снимка не остават празни полета; при малка тя може да се мести в рамката.
    x = Math.min(Math.max(x, Math.min(0, RW - w)), Math.max(0, RW - w));
    y = Math.min(Math.max(y, Math.min(0, RH - h)), Math.max(0, RH - h));
    ctx.fillStyle = '#eaded4'; ctx.fillRect(0, 0, RW, RH);
    ctx.drawImage(pic, x, y, w, h);
  }
  function commit() { editorImage = canvas.toDataURL('image/jpeg', 0.85); preview.src = editorImage; }
  function open(img) {
    pic = img;
    const cover = Math.max(RW / img.width, RH / img.height), contain = Math.min(RW / img.width, RH / img.height);
    zoom.min = contain; zoom.max = cover * 4; zoom.value = cover;
    x = (RW - img.width * cover) / 2; y = (RH - img.height * cover) / 2;
    box.hidden = false;
    draw();
  }
  function load(src, done) {
    const img = new Image();
    img.onload = () => { open(img); done?.(); };
    img.onerror = () => toast('Снимката не може да се отвори.');
    img.src = src;
  }
  // Прихваща избора на файл преди стария код.
  document.addEventListener('change', e => {
    if (e.target !== input) return;
    e.stopPropagation();
    const file = input.files[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    load(url, () => { commit(); URL.revokeObjectURL(url); });
  }, true);
  adjust.addEventListener('click', () => load(preview.src));
  zoom.addEventListener('input', () => {
    // Увеличава спрямо центъра на рамката.
    const k = zoom.value / (+zoom.dataset.last || zoom.value);
    x = RW / 2 - (RW / 2 - x) * k; y = RH / 2 - (RH / 2 - y) * k;
    zoom.dataset.last = zoom.value; draw();
  });
  zoom.addEventListener('pointerdown', () => { zoom.dataset.last = zoom.value; });
  zoom.addEventListener('keydown', () => { zoom.dataset.last = zoom.value; });
  zoom.addEventListener('change', commit);
  canvas.addEventListener('pointerdown', e => { drag = [e.clientX, e.clientY]; canvas.setPointerCapture(e.pointerId); });
  canvas.addEventListener('pointermove', e => {
    if (!drag) return;
    const s = RW / canvas.clientWidth;
    x += (e.clientX - drag[0]) * s; y += (e.clientY - drag[1]) * s;
    drag = [e.clientX, e.clientY]; draw();
  });
  canvas.addEventListener('pointerup', () => { drag = null; commit(); });
  // Скрива редактора при избор на друго ястие.
  document.addEventListener('click', e => {
    if (e.target.closest('#adminItemList [data-item-id], #addProduct')) { box.hidden = true; input.value = ''; }
  });
})();

// Връзки от страницата с поръчките: index.html?admin=settings|menu
(() => {
  const tab = new URLSearchParams(location.search).get('admin');
  if (!['settings', 'menu'].includes(tab)) return;
  fetch('api/admin-auth.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'status' }) })
    .then(r => r.json())
    .then(async j => {
      if (!j.success) return document.querySelector('#loginDialog').showModal();
      adminCsrf = j.csrf;
      await fetchMenuState(); renderHeader(); renderMenu(); showAdmin(); showTab(tab);
    }).catch(() => {});
})();

// Телефон: само цифри и + # ( ) и интервал.
(() => {
  const phone = document.querySelector('#customerPhone');
  const clean = () => { const v = phone.value.replace(/[^0-9+#() ]/g, ''); if (v !== phone.value) phone.value = v; };
  phone.addEventListener('input', clean);
  phone.addEventListener('beforeinput', e => { if (e.data && /[^0-9+#() ]/.test(e.data)) e.preventDefault(); });
})();

// Добавки: редове с три полета (име, грамаж/количество, цена) + отметка „Показвай“.
(() => {
  const root = document.querySelector('#addonRows');
  function row(a = {}) {
    const d = document.createElement('div');
    d.className = 'addon-row'; d.dataset.id = a.id || '';
    d.innerHTML = '<input class="ar-name" placeholder="Име на добавката" maxlength="220" aria-label="Име на добавката">' +
      '<input class="ar-amount" placeholder="Грамаж / количество" maxlength="60" aria-label="Грамаж или количество">' +
      '<input class="ar-price" type="number" min="0" step="0.01" inputmode="decimal" placeholder="Цена в €" aria-label="Цена в евро">' +
      '<label class="ar-on"><input type="checkbox" class="ar-enabled"> Показвай</label>' +
      '<button type="button" class="ar-add" title="Добави ред" aria-label="Добави ред">+</button>' +
      '<button type="button" class="ar-del" title="Изтрий реда" aria-label="Изтрий реда">🗑</button>';
    d.querySelector('.ar-name').value = a.label || '';
    d.querySelector('.ar-amount').value = a.amount || '';
    d.querySelector('.ar-price').value = a.price === undefined ? '' : Number(a.price).toFixed(2);
    d.querySelector('.ar-enabled').checked = a.enabled !== false;
    return d;
  }
  window.setAddonRows = list => {
    root.replaceChildren(...(list.length ? list : [{}]).map(row));
  };
  window.readAddonRows = () => [...root.children].map(r => ({
    id: r.dataset.id || makeId('addon'),
    label: r.querySelector('.ar-name').value.trim(),
    amount: r.querySelector('.ar-amount').value.trim(),
    priceText: r.querySelector('.ar-price').value.trim(),
    enabled: r.querySelector('.ar-enabled').checked
  })).filter(a => a.label || a.amount || a.priceText).map(a => {
    const price = Number(a.priceText.replace(',', '.'));
    if (!a.label) throw new Error('Въведи име на добавката.');
    if (a.priceText === '' || !Number.isFinite(price) || price < 0) throw new Error(`Въведи цена за добавка „${a.label}“.`);
    return { id: a.id, label: a.label, amount: a.amount, price: Number(price.toFixed(2)), enabled: a.enabled };
  });
  root.addEventListener('click', e => {
    const r = e.target.closest('.addon-row');
    if (!r) return;
    if (e.target.closest('.ar-add')) { const n = row(); r.after(n); n.querySelector('.ar-name').focus(); }
    if (e.target.closest('.ar-del')) { r.remove(); if (!root.children.length) root.append(row()); }
  });
  setAddonRows([]);
})();

// Печат: само текстът на поръчката под „Поръчката е записана успешно“.
document.addEventListener('click', e => {
  if (!e.target.closest('#printOrder')) return;
  e.stopImmediatePropagation();
  document.querySelector('#printSheet')?.remove();
  const sheet = document.createElement('pre');
  sheet.id = 'printSheet';
  sheet.textContent = document.querySelector('#orderText').textContent.split('\n\n').filter(p => !p.startsWith('Поръчката е записана')).join('\n\n');
  document.body.append(sheet);
  document.body.classList.add('printing-order');
  window.print();
}, true);
addEventListener('afterprint', () => { document.body.classList.remove('printing-order'); document.querySelector('#printSheet')?.remove(); });
