'use strict';
// Members at the counter without internet: the signed code for the customer screen, and who is in or out today.
// The website checks the same code in includes/modules/membership-offline.php.
const { createHmac } = require('node:crypto');

const ABC = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const TWICE = 10;           // Seconds in which the same person entered again counts as the same time.
const dayOf = at => new Date(at * 1000).toLocaleDateString('en-CA', { timeZone: 'Africa/Lagos' });
// Same mix-ups put right as c1904_mb_clean_id(): BE4S is read as BE 45.
function cleanId(v) {
  const s = String(v ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const id = s.slice(0, 2).replace(/[0158]/g, c => ({ 0: 'O', 1: 'I', 5: 'S', 8: 'B' }[c])) + s.slice(2).replace(/[OILSB]/g, c => ({ O: '0', I: '1', L: '1', S: '5', B: '8' }[c]));
  return /^[A-Z]{2}\d{2,3}$/.test(id) ? id : '';
}

function newDesk(bytes) { return [...bytes].slice(0, 6).map(b => ABC[b % 31]).join(''); }

function offlineKey(desk, secret, now = Date.now()) {
  let slot = Math.floor(now / 300000), text = '';
  for (let i = 0; i < 5; i++) { text = ABC[slot % 31] + text; slot = Math.floor(slot / 31); }
  const mac = createHmac('sha256', secret).update(desk + text).digest();
  return 'D' + desk + text + [...mac.subarray(0, 12)].map(b => ABC[b % 31]).join('');
}

// Keeps only what we understand from the website's answer. skew: how many seconds this computer's clock is behind the website's.
function cleanPack(raw, desk, now = Date.now()) {
  if (!raw || typeof raw !== 'object' || raw.desk !== desk || !/^[a-f0-9]{64}$/.test(raw.secret) || !/^\d{4}-\d\d-\d\d$/.test(raw.today) ||
      !/^https:\/\/app\.1904solutions\.com\/\?tab=checkin&k=$/.test(raw.url) || !Array.isArray(raw.list) || !Number.isSafeInteger(raw.now)) return null;
  const list = raw.list.slice(0, 5000).filter(m => m && Number.isSafeInteger(m.uid) && m.uid > 0 && /^[A-Z0-9 ]{3,8}$/.test(m.code) && typeof m.first === 'string')
    .map(m => ({ uid: m.uid, code: m.code, first: m.first.slice(0, 40), end: /^\d{4}-\d\d-\d\d$/.test(m.end) ? m.end : '', washes: Number.isSafeInteger(m.washes) ? m.washes : 0,
      state: ['in', 'out'].includes(m.state) ? m.state : '', at: Number.isSafeInteger(m.at) ? m.at : 0 }));
  return { today: raw.today, desk, secret: raw.secret, url: raw.url, skew: raw.now - Math.floor(now / 1000), list };
}

// Where a person stands right now: what the website knew, then what was entered on this PC since. events: { data: { uid, want, at }, status }.
function standing(pack, person, events, now = Math.floor(Date.now() / 1000)) {
  const today = dayOf(now);
  let state = pack.today === today ? person.state : '', at = pack.today === today ? person.at : 0;
  for (const e of events.filter(e => e.data.uid === person.uid && e.status !== 'review' && dayOf(e.data.at) === today).sort((a, b) => a.data.at - b.data.at)) {
    if (e.data.at >= at) { state = e.data.want; at = e.data.at; }
  }
  return { state, at };
}
function leftWords(end, now) {
  const left = Math.round((Date.parse(end + 'T12:00:00Z') - Date.parse(dayOf(now) + 'T12:00:00Z')) / 86400000);
  return left < 1 ? 'Last day today' : left + (left === 1 ? ' day left' : ' days left');
}

// Someone gives their ID at the counter. add: { uid, want, at } when there is something to save.
function check(pack, id, events, now = Math.floor(Date.now() / 1000)) {
  const code = cleanId(id);
  if (!code) throw Error('An ID is two letters and two or three numbers, like BE 45.');
  const p = pack.list.find(m => cleanId(m.code) === code);
  if (!p) throw Error('No member on this computer has that ID. If they joined today, check them in when the internet is back.');
  const today = dayOf(now), who = { uid: p.uid, first: p.first, code: p.code, washes: p.washes };
  if (p.end < today) return { ...who, status: 'ended', repeat: false, words: 'No running membership' };
  const was = standing(pack, p, events, now), words = leftWords(p.end, now);
  if (was.state && now - was.at < TWICE) return { ...who, status: was.state, repeat: true, words };
  const want = was.state === 'in' ? 'out' : 'in';
  return { ...who, status: want === 'out' ? 'out' : was.state ? 'back' : 'in', repeat: false, words, add: { uid: p.uid, want, at: now } };
}

// Everyone who has been in today, the latest move first.
function todayList(pack, events, now = Math.floor(Date.now() / 1000)) {
  return pack.list.map(p => ({ uid: p.uid, first: p.first, code: p.code, end: p.end, washes: p.washes, words: leftWords(p.end, now), ...standing(pack, p, events, now),
    waiting: events.some(e => e.data.uid === p.uid && e.status === 'unsynced') })).filter(p => p.state).sort((a, b) => b.at - a.at);
}

// A QR code (version 4, level L, up to 78 plain characters) as one SVG path on a 33 by 33 grid. Same maths as c1904_mb_qr_path().
function qrPath(text) {
  const n = 33;
  if (text.length > 78 || /[^\x20-\x7e]/.test(text)) return '';
  let bits = '';
  const push = (x, len) => { bits += x.toString(2).padStart(len, '0'); };
  push(4, 4); push(text.length, 8);
  for (const c of text) push(c.charCodeAt(0), 8);
  push(0, 4);
  const data = bits.match(/.{8}/g).map(b => parseInt(b, 2));
  for (let i = 0; data.length < 80; i++) data.push(i % 2 ? 17 : 236);
  const mul = (a, b) => { let v = 0; while (b) { if (b & 1) v ^= a; b >>= 1; a = (a << 1) ^ (a & 128 ? 285 : 0); } return v; };
  let g = [1], root = 1;
  for (let i = 0; i < 20; i++) { const t = [...g, 0]; g.forEach((v, j) => { t[j + 1] ^= mul(v, root); }); g = t; root = mul(root, 2); }
  const ecc = Array(20).fill(0);
  for (const b of data) { const f = b ^ ecc.shift(); ecc.push(0); for (let j = 0; j < 20; j++) ecc[j] ^= mul(f, g[j + 1]); }
  bits = '';
  for (const b of [...data, ...ecc]) push(b, 8);
  const m = Array.from({ length: n }, () => Array(n).fill(null));
  for (let i = 0; i < n; i++) m[6][i] = m[i][6] = 1 - i % 2;
  for (const [cx, cy] of [[3, 3], [29, 3], [3, 29], [26, 26]]) {
    const align = cx === 26, r = align ? 2 : 4;
    for (let i = -r; i <= r; i++) for (let j = -r; j <= r; j++) {
      const d = Math.max(Math.abs(i), Math.abs(j)), x = cx + i, y = cy + j;
      if (x >= 0 && x < n && y >= 0 && y < n) m[y][x] = +(align ? d !== 1 : d !== 2 && d !== 4);
    }
  }
  for (let i = 0; i < 15; i++) {
    const b = (0x77c4 >> i) & 1;
    if (i < 8) m[i < 6 ? i : i + 1][8] = m[8][32 - i] = b; else m[8][i === 8 ? 7 : 14 - i] = m[18 + i][8] = b;
  }
  m[25][8] = 1;
  let up = true, k = 0;
  for (let x = 32; x > 0; x -= 2) {
    if (x === 6) x--;
    for (let i = 0; i < n; i++) { const y = up ? 32 - i : i; for (let a = x; a >= x - 1; a--) if (m[y][a] === null) m[y][a] = +(bits[k++] ?? 0) ^ +((a + y) % 2 === 0); }
    up = !up;
  }
  let path = '';
  m.forEach((row, y) => { for (let x = 0; x < n; x++) { if (!row[x]) continue; let w = 1; while (x + w < n && row[x + w]) w++; path += `M${x} ${y}h${w}v1h-${w}z`; x += w - 1; } });
  return path;
}

module.exports = { newDesk, offlineKey, cleanPack, standing, check, todayList, qrPath, dayOf };
