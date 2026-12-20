// Спільні функції: запити до REST API, екранування, форматування.
const API_BASE = (location.pathname.includes('/staff/') ? '../../' : '../') + 'api/';

async function api(path, { method = 'GET', body } = {}) {
  const res = await fetch(API_BASE + path, {
    method,
    headers: body ? { 'Content-Type': 'application/json' } : {},
    body: body ? JSON.stringify(body) : undefined,
    credentials: 'same-origin',
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const err = new Error(data.error || 'Помилка запиту');
    err.status = res.status;
    throw err;
  }
  return data;
}

// Екранування тексту перед вставкою в HTML (захист від XSS)
function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

const money = v => Number(v).toLocaleString('uk-UA', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) + ' ₴';
const $ = id => document.getElementById(id);

function toast(msg) {
  const el = document.createElement('div');
  el.className = 'toast';
  el.textContent = msg;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 2600);
}

const STATUS = { new: 'Нове', cooking: 'Готується', ready: 'Готове', completed: 'Видано', cancelled: 'Скасовано' };
const TYPE = { dine_in: 'У закладі', takeaway: 'З собою' };
