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
