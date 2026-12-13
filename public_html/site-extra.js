// Редактиране на банера и долния надпис + подредба на ястията.
(() => {
  const q = s => document.querySelector(s);
  const targets = { footer_note: q('.footer span') };
  const labels = { footer_note: 'Надпис в долната част на страницата' };
  const img = q('#heroImage');
  const email = q('#customerEmail');
  let showEmail = true;
  let banner = '';

  const panel = document.createElement('form');
  panel.style.cssText = 'margin-bottom:28px';
  panel.innerHTML = '<h2>Банер и надпис</h2>' +
    Object.entries(labels).map(([k, t]) => `<div class="field"><label for="sc_${k}">${t}</label><input id="sc_${k}" maxlength="${k === 'intro' || k === 'footer_note' ? 600 : 255}"></div>`).join('') +
    '<div class="field"><label for="sc_file">Снимка за банера (широка, хоризонтална)</label><input id="sc_file" type="file" accept="image/jpeg,image/png,image/webp"><img id="sc_preview" alt="Преглед на банера" style="width:100%;max-height:180px;object-fit:cover;margin-top:8px"></div>' +
    '<button type="submit" class="primary-btn">Запази</button><div class="status" id="sc_status" aria-live="polite"></div>';
  q('#adminSettingsTab').prepend(panel);

  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.style.cssText = 'display:block;margin-bottom:14px';
  panel.querySelector('h2').after(toggle);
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

  function apply(c) {
    if (c) {
      showEmail = !!Number(c.show_email); applyEmail();
      for (const k in targets) targets[k].textContent = c[k];
      banner = c.banner || '';
      if (banner) img.src = banner;
      img.hidden = !banner;
    }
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
  panel.addEventListener('submit', async e => {
    e.preventDefault();
    const body = { banner };
    for (const k in targets) body[k] = k in labels ? q('#sc_' + k).value : targets[k].textContent;
    try { apply((await post(body)).content); q('#sc_status').textContent = 'Запазено за всички клиенти.'; }
    catch (err) { q('#sc_status').textContent = err.message; }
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
