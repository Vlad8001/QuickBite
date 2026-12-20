// Сторінка меню: перегляд позицій, кошик, оформлення замовлення.
let categories = [];
const items = {};          // id → позиція меню
let cart = loadCart();     // id → кількість

// Кошик зберігається в браузері, щоб не зникав при перезавантаженні сторінки
function loadCart() {
  try { return JSON.parse(localStorage.getItem('qb_cart')) || {}; } catch { return {}; }
}
function saveCart() {
  try { localStorage.setItem('qb_cart', JSON.stringify(cart)); } catch { /* приватний режим */ }
}

async function init() {
  categories = await api('menu.php');
  categories.forEach(c => c.items.forEach(i => items[i.id] = i));
  // прибрати з кошика позиції, яких уже немає в меню
  Object.keys(cart).forEach(id => { if (!items[id]) delete cart[id]; });
  renderMenu();
  renderCart();
}

function renderMenu() {
  $('tabs').innerHTML = categories.map((c, i) =>
    `<button class="tab ${i === 0 ? 'active' : ''}" data-cat="${c.id}">${esc(c.icon)} ${esc(c.name)}</button>`).join('');
  $('menu').innerHTML = categories.map(c => `
    <h2 class="cat-title" id="cat-${c.id}">${esc(c.icon)} ${esc(c.name)}</h2>
    <div class="grid">${c.items.map(itemCard).join('')}</div>`).join('');

  $('tabs').querySelectorAll('.tab').forEach(t => t.onclick = () => {
    $('tabs').querySelectorAll('.tab').forEach(x => x.classList.remove('active'));
    t.classList.add('active');
    const el = $('cat-' + t.dataset.cat);
    window.scrollTo({ top: el.getBoundingClientRect().top + scrollY - 130, behavior: 'smooth' });
  });
  bindQty($('menu'));
}

function itemCard(i) {
  return `<div class="item">
      <div class="pic">${esc(i.icon)}</div>
      <h3>${esc(i.name)}</h3>
      <div class="desc">${esc(i.description || '')}</div>
      <div class="row"><span class="price">${money(i.price)}</span><span class="prep">⏱ ~${i.prep_minutes} хв</span></div>
      <div class="row" data-ctrl="${i.id}">${qtyControl(i.id)}</div>
    </div>`;
}

function qtyControl(id) {
  const q = cart[id] || 0;
  return q === 0
    ? `<button class="btn btn-brand" style="width:100%" data-add="${id}">+ Додати</button>`
    : `<span class="qty"><button data-dec="${id}">−</button><span>${q}</span><button data-inc="${id}">+</button></span>
       <b>${money(items[id].price * q)}</b>`;
}

function bindQty(root) {
  root.querySelectorAll('[data-add],[data-inc]').forEach(b => b.onclick = () => change(b.dataset.add || b.dataset.inc, 1));
  root.querySelectorAll('[data-dec]').forEach(b => b.onclick = () => change(b.dataset.dec, -1));
}

function change(id, delta) {
  const q = Math.max(0, Math.min(20, (cart[id] || 0) + delta));
  if (q === 0) delete cart[id]; else cart[id] = q;
  saveCart();
  // оновлюємо лише блок кількості цієї позиції, щоб сторінка не «стрибала»
  const ctrl = document.querySelector(`[data-ctrl="${id}"]`);
  if (ctrl) { ctrl.innerHTML = qtyControl(id); bindQty(ctrl); }
  renderCart();
}

function renderCart() {
  const ids = Object.keys(cart);
  const count = ids.reduce((s, id) => s + cart[id], 0);
  const total = ids.reduce((s, id) => s + items[id].price * cart[id], 0);
  $('cartCount').textContent = count;
  $('cartCount').classList.toggle('hidden', !count);
  $('cartSum').textContent = count ? '· ' + money(total) : '';
  $('total').textContent = money(total);
  $('orderBtn').disabled = !count;
  $('checkout').classList.toggle('hidden', !count);

  $('cartLines').innerHTML = count ? ids.map(id => `
    <div class="cart-line">
      <span class="ic">${esc(items[id].icon)}</span>
      <span class="nm">${esc(items[id].name)}<small>${money(items[id].price)} × ${cart[id]}</small></span>
      <span class="qty"><button data-dec="${id}">−</button><span>${cart[id]}</span><button data-inc="${id}">+</button></span>
    </div>`).join('') : '<div class="empty">🛒<br>Кошик порожній.<br>Додайте щось смачне з меню.</div>';
  bindQty($('cartLines'));

  // Підказка: власний час приготування T_own = max(t_i) + 0,5 · (Q − 1) (без урахування черги)
  if (count) {
    const own = Math.max(...ids.map(id => items[id].prep_minutes)) + 0.5 * (count - 1);
    $('etaHint').textContent = `Приготування — від ${Math.ceil(own)} хв; точний час з урахуванням черги кухні покажемо після оформлення.`;
  } else $('etaHint').textContent = '';
}

function openCart(open) {
  $('drawer').classList.toggle('hidden', !open);
  $('drawerBg').classList.toggle('hidden', !open);
}
$('cartBtn').onclick = () => openCart(true);
$('closeCart').onclick = $('drawerBg').onclick = () => openCart(false);
document.addEventListener('keydown', e => { if (e.key === 'Escape') openCart(false); });

$('checkout').onsubmit = async e => {
  e.preventDefault();
  $('orderBtn').disabled = true;
  try {
    const res = await api('orders.php', { method: 'POST', body: {
      customer_name: $('cName').value,
      phone: $('cPhone').value,
      order_type: document.querySelector('input[name=type]:checked').value,
      comment: $('cComment').value,
      items: Object.keys(cart).map(id => ({ id: +id, qty: cart[id] })),
    } });
    cart = {};
    saveCart();
    location.href = 'track.html?t=' + res.token;
  } catch (err) {
    $('orderError').textContent = err.message;
    $('orderError').classList.remove('hidden');
    $('orderBtn').disabled = false;
  }
};

init();
