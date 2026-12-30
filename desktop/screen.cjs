'use strict';
// Customer-facing screen: a second window that shows the menu slider, the live order and the thank-you.
// It also shows the member code (scan in, scan out) when the counter asks for it, and only on a second display.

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

// The member code from the counter page: the code itself, how long it stays, and who has just scanned it.
const QR = /^[MmHhVvLlZz0-9 .,-]+$/;
function cleanMember(raw, now = Date.now()) {
  if (!raw || typeof raw !== 'object' || typeof raw.qr !== 'string' || raw.qr.length > 40000 || !QR.test(raw.qr)) return null;
  const left = Math.min(int(raw.left), 600);
  if (!left) return null;
  return { qr: raw.qr, at: now, until: now + left * 1000, hi: null, hiUntil: 0, note: str(raw.note, 160) };
}
function cleanHi(h) {
  if (!h || typeof h !== 'object' || !['in', 'back', 'out', 'ended', 'none'].includes(h.status)) return null;
  return { n: str(String(h.n ?? ''), 16), status: h.status, first: str(h.first, 40), words: str(h.words, 60), washes: Math.min(int(h.washes), 99) };
}
const promosOf = list => (Array.isArray(list) ? list : []).map(p => str(p, 160)).filter(Boolean).slice(0, 12);

// An order started, or paid, after the code was asked for comes first.
function viewOf(clean, thanks, now = Date.now(), member = null) {
  const base = { menu: clean.menu, promos: clean.promos ?? [], design: { seconds: 7 } };
  const sale = member && ((thanks && now < thanks.until && thanks.at > member.at) || (clean.lines.length && clean.at > member.at));
  if (member && !sale && (now < member.until || now < member.hiUntil)) {
    return { ...base, state: 'member', member: { qr: member.qr, note: member.note ?? '', hi: now < member.hiUntil ? member.hi : null } };
  }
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

// The two addresses the online Counter opens at.
const isCounterUrl = (url, origin) => url === origin + '/' || url === origin + '/?tab=cafe';

module.exports = { cleanState, cleanMember, cleanHi, promosOf, viewOf, thanksOf, isCounterUrl, SAFE_PHOTO };
