'use strict';
// Customer-facing screen: a second window that shows the menu slider, the live order and the thank-you.
// Everything runs from this PC. Nothing is fetched from the website while it runs.

const SAFE_PHOTO = /^(data:image\/(webp|png|jpeg);base64,[A-Za-z0-9+/=]+|https:\/\/([a-z0-9-]+\.)*1904solutions\.com\/[^\s"'<>]*)$/i;
const str = (v, n) => (typeof v === 'string' ? v.replace(/[\u0000-\u001f]/g, ' ').slice(0, n) : '');
const int = v => (Number.isFinite(v) && v >= 0 && v < 1e9 ? Math.round(v) : 0);

// Turns whatever the Counter page sent into a strict, small object. Photos come from the cached catalog when we have them.
function cleanState(raw, photos = {}) {
  const s = raw && typeof raw === 'object' ? raw : {};
  const photoOf = (id, url) => {
    const cached = photos[id]?.data;
    if (typeof cached === 'string' && SAFE_PHOTO.test(cached)) return cached;
    return typeof url === 'string' && url.length < 2000 && SAFE_PHOTO.test(url) ? url : '';
  };
  const menu = [];
  for (const g of Array.isArray(s.menu) ? s.menu.slice(0, 40) : []) {
    const items = [];
    for (const i of Array.isArray(g?.items) ? g.items.slice(0, 200) : []) {
      const id = str(String(i?.id ?? ''), 12);
      if (!/^\d+$/.test(id) || !str(i.name, 80)) continue;
      items.push({ id, name: str(i.name, 80), price: int(i.price), out: !!i.out, photo: photoOf(id, i.photo) });
    }
    if (items.length) menu.push({ cat: str(g.cat, 60), items });
  }
  const priceOf = new Map(menu.flatMap(g => g.items.map(i => [i.id, i])));
  const lines = (Array.isArray(s.lines) ? s.lines.slice(0, 60) : []).map(l => {
    const id = str(String(l?.id ?? ''), 12);
    return { name: str(l?.name, 80), qty: Math.min(int(l?.qty), 999), price: int(l?.price), line: int(l?.line), photo: photoOf(id, priceOf.get(id)?.photo) };
  }).filter(l => l.name && l.qty > 0);
  const total = int(s.total) || lines.reduce((a, l) => a + l.line, 0);
  return { menu, lines, total, name: str(s.name, 40).trim() };
}

function viewOf(clean, thanks, now = Date.now()) {
  const base = { menu: clean.menu, design: { seconds: 7 } };
  if (thanks && now < thanks.until) return { ...base, state: 'thanks', thanks: thanks.data };
  if (clean.lines.length) {
    return { ...base, state: 'order', order: { first: clean.name, count: clean.lines.reduce((a, l) => a + l.qty, 0), total: clean.total, lines: clean.lines } };
  }
  if (clean.name) return { ...base, state: 'welcome', welcome: clean.name };
  return { ...base, state: 'idle' };
}

function thanksOf(lines, total, name, method, no) {
  const label = { CASH: 'Cash', POS: 'POS', TRANSFER: 'Transfer' }[method] || 'Paid';
  const clean = lines.map(l => ({ name: str(l.name, 80), qty: int(l.qty), line: int(l.line) })).filter(l => l.name && l.qty);
  return { first: str(name, 40).trim(), no: str(no, 20), method: label, count: clean.reduce((a, l) => a + l.qty, 0), total: int(total), lines: clean };
}

module.exports = { cleanState, viewOf, thanksOf, SAFE_PHOTO };
