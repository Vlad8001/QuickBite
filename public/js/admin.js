// Панель персоналу: кухня, історія замовлень, меню, статистика, налаштування.
let me = null;
let view = 'kitchen';
let refreshTimer = null;
let menuData = [];
let editingItemId = null;

async function init() {
  try { me = await api('auth.php?action=me'); }
  catch { location.href = 'login.html'; return; }
  $('meName').textContent = me.name;
  $('meRole').textContent = me.role === 'admin' ? 'Адміністратор' : 'Кухар';
  // Кухар бачить лише кухню
  if (me.role !== 'admin') document.querySelectorAll('.admin-only').forEach(el => el.remove());

  document.querySelectorAll('.nav[data-view]').forEach(b => b.onclick = () => show(b.dataset.view));
  $('logout').onclick = async () => { await api('auth.php?action=logout', { method: 'POST' }); location.href = 'login.html'; };
  document.querySelectorAll('[data-close]').forEach(b => b.onclick = closeModal);
  $('itemForm').onsubmit = saveItem;
  show('kitchen');
}

function show(v) {
  view = v;
  clearTimeout(refreshTimer);
  document.querySelectorAll('.nav').forEach(n => n.classList.toggle('active', n.dataset.view === v));
  ({ kitchen: loadKitchen, history: loadHistory, menu: loadMenu, stats: loadStats, settings: loadSettings })[v]();
}

// ---------- Кухня: три колонки за статусом ----------
async function loadKitchen() {
  const orders = await api('orders.php');
  $('cntActive').textContent = orders.length || '';
  const cols = [
    ['new', '🆕 Нові'], ['cooking', '🔥 Готуються'], ['ready', '✅ Готові до видачі'],
  ];
  $('main').innerHTML = `<h1>Кухня <span class="spacer"></span><span class="prep">оновлюється кожні 15 с</span></h1>
    <div class="kitchen">${cols.map(([st, title]) => {
      const list = orders.filter(o => o.status === st);
      return `<div class="col"><h3>${title}<span>${list.length}</span></h3>${list.map(ticket).join('') || '<div class="empty">—</div>'}</div>`;
    }).join('')}</div>`;

  $('main').querySelectorAll('[data-to]').forEach(b => b.onclick = async () => {
    if (b.dataset.to === 'cancelled' && !confirmCancel(b)) return;
    try {
      await api('orders.php?id=' + b.dataset.id, { method: 'PUT', body: { status: b.dataset.to } });
      toast(`Замовлення № ${b.dataset.no}: ${STATUS[b.dataset.to]}`);
    } catch (err) { toast(err.message); }
    loadKitchen();
  });
  refreshTimer = setTimeout(() => view === 'kitchen' && loadKitchen(), 15000);
}

// Скасування — подвійне натискання замість системного діалогу
function confirmCancel(btn) {
  if (btn.dataset.armed) return true;
  btn.dataset.armed = '1';
  btn.textContent = 'Точно скасувати?';
  setTimeout(() => { delete btn.dataset.armed; btn.textContent = 'Скасувати'; }, 3000);
  return false;
}

// Дата РРРР-ММ-ДД за місцевим часом
function localDate(d) { const p = n => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`; }

function minutesSince(dt) { return Math.floor((Date.now() - new Date(dt.replace(' ', 'T'))) / 60000); }

function ticket(o) {
  const passed = minutesSince(o.created_at);
  const late = o.status !== 'ready' && passed > o.estimated_minutes;
  const next = { new: ['cooking', '🔥 Почати'], cooking: ['ready', '✅ Готово'], ready: ['completed', '🛍 Видано'] }[o.status];
  return `<div class="ticket ${o.status}">
    <div class="top"><span class="no">№ ${o.number}</span>
      <span class="time ${late ? 'late' : ''}">${passed} хв з ${o.estimated_minutes}${late ? ' ⚠' : ''}<br>${TYPE[o.order_type]}</span></div>
    <ul>${o.items.map(i => `<li><b>${i.quantity}×</b> ${esc(i.icon)} ${esc(i.name)}</li>`).join('')}</ul>
    ${o.comment ? `<div class="note">💬 ${esc(o.comment)}</div>` : ''}
    <div class="meta">${esc(o.customer_name)} · ${money(o.total)}</div>
    <div class="acts">
      <button class="btn btn-brand btn-sm" data-id="${o.id}" data-no="${o.number}" data-to="${next[0]}">${next[1]}</button>
      ${me.role === 'admin' && o.status !== 'ready' ? `<button class="btn btn-ghost btn-sm" data-id="${o.id}" data-no="${o.number}" data-to="cancelled">Скасувати</button>` : ''}
    </div></div>`;
}

// ---------- Історія замовлень за день ----------
async function loadHistory(date) {
  date = date || localDate(new Date());
  const orders = await api('orders.php?date=' + date);
  const sum = orders.filter(o => o.status !== 'cancelled').reduce((s, o) => s + o.total, 0);
  $('main').innerHTML = `<h1>Замовлення <span class="spacer"></span>
      <input class="input" type="date" id="hDate" value="${date}" style="width:auto"></h1>
    <p class="prep">Замовлень: ${orders.length} · виручка: <b>${money(sum)}</b></p>
    <table class="table"><thead><tr><th>№</th><th>Час</th><th>Клієнт</th><th>Склад</th><th>Тип</th><th>Сума</th><th>Прогноз / факт</th><th>Статус</th></tr></thead>
    <tbody>${orders.map(o => {
      const fact = o.ready_at ? Math.round((new Date(o.ready_at.replace(' ', 'T')) - new Date(o.created_at.replace(' ', 'T'))) / 60000) + ' хв' : '—';
      return `<tr><td><b>${o.number}</b></td><td>${o.created_at.slice(11, 16)}</td><td>${esc(o.customer_name)}</td>
        <td>${o.items.map(i => `${esc(i.name)} ×${i.quantity}`).join(', ')}</td><td>${TYPE[o.order_type]}</td>
        <td>${money(o.total)}</td><td>${o.estimated_minutes} хв / ${fact}</td><td>${STATUS[o.status]}</td></tr>`;
    }).join('') || '<tr><td colspan="8" class="empty">Замовлень немає</td></tr>'}</tbody></table>`;
  $('hDate').onchange = e => loadHistory(e.target.value);
}

// ---------- Меню ----------
async function loadMenu() {
  menuData = await api('menu.php?all=1');
  $('main').innerHTML = `<h1>Меню <span class="spacer"></span><button class="btn btn-brand" id="addItem">+ Позиція</button></h1>
    ${menuData.map(c => `<div class="panel"><h3>${esc(c.icon)} ${esc(c.name)} <span class="prep">(${c.items.length})</span></h3>
      <table class="table"><thead><tr><th></th><th>Назва</th><th>Ціна</th><th>Норматив</th><th>Наявність</th><th></th></tr></thead>
      <tbody>${c.items.map(i => `<tr><td style="font-size:22px">${esc(i.icon)}</td>
        <td><b>${esc(i.name)}</b><br><span class="prep">${esc(i.description || '')}</span></td>
        <td>${money(i.price)}</td><td>${i.prep_minutes} хв</td>
        <td><button class="pill ${i.is_available ? 'on' : 'off'}" style="border:0;cursor:pointer" data-toggle="${i.id}">${i.is_available ? 'в наявності' : 'стоп-лист'}</button></td>
        <td><button class="btn btn-sm" data-edit="${i.id}">Змінити</button></td></tr>`).join('')}</tbody></table></div>`).join('')}`;

  $('addItem').onclick = () => openItem(null);
  $('main').querySelectorAll('[data-edit]').forEach(b => b.onclick = () => openItem(findItem(b.dataset.edit)));
  $('main').querySelectorAll('[data-toggle]').forEach(b => b.onclick = async () => {
    const i = findItem(b.dataset.toggle);
    await api('menu.php?id=' + i.id, { method: 'PUT', body: { is_available: !i.is_available } });
    toast(i.is_available ? `«${i.name}» у стоп-листі` : `«${i.name}» знову в наявності`);
    loadMenu();
  });
}

function findItem(id) { return menuData.flatMap(c => c.items).find(i => i.id == id); }

function openItem(i) {
  editingItemId = i ? i.id : null;
  $('itemTitle').textContent = i ? 'Редагування позиції' : 'Нова позиція';
  $('iCat').innerHTML = menuData.map(c => `<option value="${c.id}">${esc(c.icon)} ${esc(c.name)}</option>`).join('');
  $('iName').value = i?.name ?? '';
  $('iIcon').value = i?.icon ?? '🍔';
  $('iDesc').value = i?.description ?? '';
  $('iCat').value = i?.category_id ?? menuData[0]?.id;
  $('iPrice').value = i?.price ?? '';
  $('iPrep').value = i?.prep_minutes ?? 5;
  $('iAvail').value = i ? (i.is_available ? '1' : '0') : '1';
  $('itemErr').classList.add('hidden');
  $('itemModal').classList.remove('hidden');
}

async function saveItem(e) {
  e.preventDefault();
  const body = {
    name: $('iName').value, icon: $('iIcon').value, description: $('iDesc').value,
    category_id: +$('iCat').value, price: +$('iPrice').value, prep_minutes: +$('iPrep').value,
    is_available: $('iAvail').value === '1',
  };
  try {
    if (editingItemId) await api('menu.php?id=' + editingItemId, { method: 'PUT', body });
    else await api('menu.php', { method: 'POST', body });
    closeModal();
    toast('Позицію збережено');
    loadMenu();
  } catch (err) { $('itemErr').textContent = err.message; $('itemErr').classList.remove('hidden'); }
}

function closeModal() { $('itemModal').classList.add('hidden'); }

// ---------- Статистика ----------
async function loadStats(days = 14) {
  const s = await api('stats.php?days=' + days);
  const m = s.summary;
  const pct = v => v === null ? '—' : Math.round(v * 100) + '%';
  $('main').innerHTML = `<h1>Статистика <span class="spacer"></span>
      <select class="input" id="sDays" style="width:auto">${[7, 14, 30].map(d => `<option value="${d}" ${d === days ? 'selected' : ''}>${d} днів</option>`).join('')}</select>
      <a class="btn btn-ghost" href="report.html?days=${days}" target="_blank">🖨 Звіт</a>
      <a class="btn btn-ghost" href="../../api/export.php?days=${days}">⬇ CSV</a></h1>
    <div class="cards">
      <div class="card"><div class="l">Замовлень</div><div class="v">${m.orders}</div></div>
      <div class="card"><div class="l">Виручка</div><div class="v">${money(m.revenue)}</div></div>
      <div class="card"><div class="l">Середній чек</div><div class="v">${money(m.avg_check)}</div></div>
      <div class="card"><div class="l">Скасовано</div><div class="v">${m.cancelled}</div></div>
      <div class="card"><div class="l">Сер. час готовності</div><div class="v">${m.avg_actual_minutes ?? '—'} хв</div></div>
      <div class="card"><div class="l">Похибка прогнозу (MAE)</div><div class="v">${m.mae_minutes ?? '—'} хв</div></div>
      <div class="card"><div class="l">Готові вчасно</div><div class="v">${pct(m.on_time_rate)}</div></div>
      <div class="card"><div class="l">У закладі / з собою</div><div class="v">${s.types.dine_in} / ${s.types.takeaway}</div></div>
    </div>
    <div class="panel chart"><h3>Виручка по днях, ₴</h3>${bars(s.daily.map(d => ({ label: d.date.slice(8, 10) + '.' + d.date.slice(5, 7), value: d.revenue })), '#ff5a1f')}</div>
    <div class="two">
      <div class="panel"><h3>ABC-аналіз продажів</h3>
        <table class="table"><thead><tr><th>Позиція</th><th>Шт.</th><th>Виручка</th><th>Частка</th><th>Накоп.</th><th>Клас</th></tr></thead>
        <tbody>${s.items.map(i => `<tr><td>${esc(i.icon)} ${esc(i.name)}</td><td>${i.qty}</td><td>${money(i.revenue)}</td>
          <td>${(i.share * 100).toFixed(1)}%</td><td>${(i.cum * 100).toFixed(1)}%</td><td><span class="pill ${i.class}">${i.class}</span></td></tr>`).join('')}</tbody></table></div>
      <div class="panel chart"><h3>Замовлення за годинами доби</h3>${bars(s.hours.map((v, h) => ({ label: String(h), value: v })).slice(9, 23), '#2b1d14')}</div>
    </div>`;
  $('sDays').onchange = e => loadStats(+e.target.value);
}

// Стовпчикова діаграма у форматі SVG
function bars(data, color) {
  const W = 700, H = 210, pad = 26, n = data.length;
  const max = Math.max(1, ...data.map(d => d.value));
  const bw = (W - pad * 2) / n;
  return `<svg viewBox="0 0 ${W} ${H}" preserveAspectRatio="none">${data.map((d, i) => {
    const h = d.value / max * (H - pad * 2), x = pad + i * bw + bw * .15, y = H - pad - h;
    return `<rect x="${x}" y="${y}" width="${bw * .7}" height="${h}" rx="4" fill="${color}"><title>${d.label}: ${d.value}</title></rect>
      <text x="${x + bw * .35}" y="${H - 8}" font-size="10" text-anchor="middle" fill="#8a7466">${d.label}</text>`;
  }).join('')}</svg>`;
}

// ---------- Налаштування ----------
async function loadSettings() {
  const s = await api('settings.php');
  $('main').innerHTML = `<h1>Налаштування</h1>
    <form class="panel" id="setForm" style="max-width:520px">
      <h3>Параметри моделі прогнозу часу готовності</h3>
      <p class="prep">T = ⌈ Σr<sub>k</sub> / N + max(t<sub>i</sub>) + δ·(Q − 1) ⌉</p>
      <label for="sCooks">Кількість кухарів на зміні, N</label>
      <input class="input" id="sCooks" type="number" min="1" max="20" value="${s.cooks_count}">
      <label for="sExtra">Додатковий час на кожну додаткову одиницю, δ (хв)</label>
      <input class="input" id="sExtra" type="number" min="0" max="10" step="0.1" value="${s.extra_item_minutes}">
      <button class="btn btn-brand" style="margin-top:16px">Зберегти</button>
    </form>`;
  $('setForm').onsubmit = async e => {
    e.preventDefault();
    try {
      await api('settings.php', { method: 'PUT', body: { cooks_count: +$('sCooks').value, extra_item_minutes: +$('sExtra').value } });
      toast('Налаштування збережено');
    } catch (err) { toast(err.message); }
  };
}

init();
