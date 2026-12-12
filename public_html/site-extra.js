// Редактиране на текстовете и банера + подредба на ястията.
(() => {
  const q = s => document.querySelector(s);
  const targets = { eyebrow: q('.hero .eyebrow'), heading: q('.hero h1'), intro: q('.hero-copy p'), footer_note: q('.footer span') };
  const labels = { eyebrow: 'Малък надпис над заглавието', heading: 'Голямо заглавие', intro: 'Текст под заглавието', footer_note: 'Надпис в долната част на страницата' };
  const img = q('#heroImage'), originalBanner = img.src;
  let banner = '';

  const panel = document.createElement('form');
  panel.style.cssText = 'margin-bottom:28px';
  panel.innerHTML = '<h2>Надписи и банер</h2>' +
    Object.entries(labels).map(([k, t]) => `<div class="field"><label for="sc_${k}">${t}</label><input id="sc_${k}" maxlength="${k === 'intro' || k === 'footer_note' ? 600 : 255}"></div>`).join('') +
    '<div class="field"><label for="sc_file">Снимка за банера (широка, хоризонтална)</label><input id="sc_file" type="file" accept="image/jpeg,image/png,image/webp"><img id="sc_preview" alt="Преглед на банера" style="width:100%;max-height:180px;object-fit:cover;margin-top:8px"></div>' +
    '<button type="button" id="sc_reset">Върни първоначалната снимка</button> <button type="submit" class="primary-btn">Запази надписите и банера</button><div class="status" id="sc_status" aria-live="polite"></div>';
  q('#adminSettingsTab').prepend(panel);

  function apply(c) {
    if (c) {
      for (const k in targets) targets[k].textContent = c[k];
      banner = c.banner || '';
      img.src = banner || originalBanner;
    }
    for (const k in targets) q('#sc_' + k).value = targets[k].textContent;
    q('#sc_preview').src = img.src;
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
      q('#sc_preview').src = banner;
      q('#sc_status').textContent = 'Натисни „Запази“, за да се покаже на клиентите.';
    } catch { q('#sc_status').textContent = 'Снимката не може да се отвори. Избери JPG, PNG или WebP.'; }
  });
  q('#sc_reset').addEventListener('click', () => { banner = ''; q('#sc_file').value = ''; q('#sc_preview').src = originalBanner; });
  panel.addEventListener('submit', async e => {
    e.preventDefault();
    const body = { banner };
    for (const k in targets) body[k] = q('#sc_' + k).value;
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
