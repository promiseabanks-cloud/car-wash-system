const { DatabaseSync } = require('node:sqlite');
const { createHash, randomUUID } = require('node:crypto');

function totals(items, rates) {
  let subtotal = 0;
  let base = 0;
  for (const item of items) {
    const line = item.price * item.quantity;
    subtotal += line;
    if (![12, 64].includes(item.id) && !/^\s*bottled\s+water\b/i.test(item.name)) base += line;
  }
  const [vat, consumption] = rates.map(rate => Math.round(base * rate / 10));
  const tax = Math.round((vat + consumption) / 100);
  return { subtotal, vat, consumption, rounding: tax * 100 - vat - consumption, total: subtotal + tax };
}

const METHODS = { CASH: 'Cash', POS: 'POS', TRANSFER: 'Transfer' };
function orderFromCatalog(catalog, cart, guest, now = Date.now(), method = 'CASH', take = {}, waiter = '') {
  if (!Object.hasOwn(METHODS, method)) throw Error('Choose Cash, POS or Transfer.');
  if (!catalog || now < catalog.issued || now >= catalog.expires) throw Error('Open the online Counter to renew offline access.');
  if (!cart || Array.isArray(cart) || typeof cart !== 'object') throw Error('Choose items first.');
  const entries = Object.entries(cart);
  if (!entries.length || entries.length > 120) throw Error('Choose items first.');
  const lines = entries.map(([id, quantity]) => {
    const item = catalog.menu[id];
    if (!/^\d+$/.test(id) || !item || !Number.isInteger(quantity) || quantity < 1 || quantity > 99) throw Error('An item or quantity is unavailable.');
    return { id: Number(id), name: item[0], price: item[1], quantity };
  });
  const staff = catalog.staff ?? {};
  if (waiter && !Object.hasOwn(staff, waiter)) throw Error('Choose a waiter from the list.');
  const out = {};
  for (const [id, n] of Object.entries(take && typeof take === 'object' && !Array.isArray(take) ? take : {})) {
    if (n === 0) continue;
    if (!Object.hasOwn(cart, id) || !Number.isInteger(n) || n < 1 || n > cart[id]) throw Error('Takeout quantity is invalid.');
    out[id] = n;
  }
  const money = totals(lines, catalog.rates);
  // One flat takeout pack fee per order when any item is takeout (same rule as the online Counter).
  money.fee = Object.keys(out).length ? (Number.isSafeInteger(catalog.fee) ? catalog.fee : 700) : 0;
  money.total += money.fee;
  if (!Number.isSafeInteger(money.total) || money.total <= 0) throw Error('Invalid total.');
  const key = 'Q' + randomUUID().replaceAll('-', '');
  const name = String(guest ?? '').trim().slice(0, 40);
  return {
    key, method, lines, money, name, by: catalog.name, rates: catalog.rates,
    packet: { key, method, uid: catalog.uid, name, at: Math.floor(now / 1000), cart,
      items: Object.fromEntries(lines.map(i => [i.id, [i.name, i.price]])),
      take: out, waiter: waiter || '', served: waiter ? staff[waiter] : '', total: money.total,
      tax14: catalog.rates.some(Boolean), rates16: catalog.rates },
  };
}

class Ledger {
  constructor(path, codec) {
    this.codec = codec;
    this.db = new DatabaseSync(path);
    this.db.exec(`
      PRAGMA journal_mode=WAL;
      PRAGMA synchronous=FULL;
      CREATE TABLE IF NOT EXISTS catalog (id INTEGER PRIMARY KEY CHECK(id=1), payload BLOB NOT NULL);
      CREATE TABLE IF NOT EXISTS members (id INTEGER PRIMARY KEY CHECK(id=1), uid INTEGER NOT NULL, payload BLOB NOT NULL);
      CREATE TABLE IF NOT EXISTS queue (key TEXT PRIMARY KEY, uid INTEGER NOT NULL, kind TEXT NOT NULL, at INTEGER NOT NULL, payload BLOB NOT NULL, remote_id INTEGER, review TEXT);
      CREATE TABLE IF NOT EXISTS kitchen (sale_key TEXT PRIMARY KEY, state TEXT NOT NULL);
      CREATE TABLE IF NOT EXISTS sales (
        intent TEXT PRIMARY KEY, sale_key TEXT UNIQUE NOT NULL, uid INTEGER NOT NULL,
        payload BLOB NOT NULL, request_hash TEXT NOT NULL, remote_id INTEGER, review TEXT
      );
    `);
  }
  saveCatalog(value) {
    this.db.prepare('INSERT INTO catalog VALUES(1,?) ON CONFLICT(id) DO UPDATE SET payload=excluded.payload').run(this.codec.seal(value));
  }
  catalog() {
    const row = this.db.prepare('SELECT payload FROM catalog WHERE id=1').get();
    return row ? this.codec.open(row.payload) : null;
  }
  clearCatalog() {
    this.db.exec('DELETE FROM catalog; DELETE FROM members');
  }
  // The member list and the pass for the code, for the person who is signed in (members.cjs).
  saveMembers(uid, pack) {
    this.db.prepare('INSERT INTO members VALUES(1,?,?) ON CONFLICT(id) DO UPDATE SET uid=excluded.uid, payload=excluded.payload').run(uid, this.codec.seal(pack));
  }
  members(uid) {
    const row = this.db.prepare('SELECT payload FROM members WHERE id=1 AND uid=?').get(uid);
    return row ? this.codec.open(row.payload) : null;
  }
  saveSale(intent, uid, order, quoted) {
    if (!/^[a-f\d-]{36}$/i.test(intent)) throw Error('Invalid payment attempt.');
    const hash = createHash('sha256').update(JSON.stringify([order.packet.cart, order.name, quoted, order.method, order.packet.take, order.packet.waiter])).digest('hex');
    const prior = this.db.prepare('SELECT uid,payload,request_hash FROM sales WHERE intent=?').get(intent);
    if (prior) {
      if (prior.uid !== uid || prior.request_hash !== hash) throw Error('Payment attempt already used.');
      return this.codec.open(prior.payload);
    }
    if (order.money.total !== quoted) throw Error('Total changed. Review the order before receiving payment.');
    this.db.prepare('INSERT INTO sales(intent,sale_key,uid,payload,request_hash) VALUES(?,?,?,?,?)')
      .run(intent, order.key, uid, this.codec.seal(order), hash);
    return order;
  }
  pending(uid) {
    return this.db.prepare('SELECT payload FROM sales WHERE uid=? AND remote_id IS NULL AND review IS NULL ORDER BY rowid')
      .all(uid).map(row => this.codec.open(row.payload));
  }
  summary(uid) {
    return this.db.prepare(`SELECT COUNT(CASE WHEN remote_id IS NULL AND review IS NULL THEN 1 END) AS pending,
      COUNT(CASE WHEN review IS NOT NULL THEN 1 END) AS review FROM sales WHERE uid=?`).get(uid);
  }
  receipt(uid, key) {
    const row = this.db.prepare('SELECT payload FROM sales WHERE uid=? AND sale_key=?').get(uid, key);
    return row ? this.codec.open(row.payload) : null;
  }
  latest(uid) {
    const row = this.db.prepare('SELECT payload FROM sales WHERE uid=? ORDER BY rowid DESC LIMIT 1').get(uid);
    return row ? this.codec.open(row.payload) : null;
  }
  today(uid, now = Date.now()) {
    const start = Math.floor((now + 3600000) / 86400000) * 86400000 - 3600000; // Lagos day, UTC+1
    return this.db.prepare('SELECT payload,remote_id,review FROM sales WHERE uid=? ORDER BY rowid DESC').all(uid)
      .map(r => { const o = this.codec.open(r.payload); return { key: o.key, at: o.packet.at, total: o.money.total, by: o.by,
        status: r.review ? 'review' : r.remote_id ? 'synced' : 'unsynced' }; })
      .filter(o => o.at * 1000 >= start);
  }
  recent(uid, days = 14, now = Date.now()) {
    const since = Math.floor((now + 3600000) / 86400000) * 86400000 - 3600000 - (days - 1) * 86400000;
    return this.db.prepare('SELECT payload,remote_id,review FROM sales WHERE uid=? ORDER BY rowid DESC LIMIT 2000').all(uid)
      .map(r => { const o = this.codec.open(r.payload); return { key: o.key, at: o.packet.at, total: o.money.total, by: o.by, name: o.name,
        method: o.method || 'CASH', waiter: o.packet.served || '', items: o.lines.reduce((n, l) => n + l.quantity, 0),
        lines: o.lines.map(l => ({ name: l.name, qty: l.quantity, out: o.packet.take?.[l.id] || 0 })),
        status: r.review ? 'review' : r.remote_id ? 'synced' : 'unsynced' }; })
      .filter(o => o.at * 1000 >= since);
  }
  kitchen(uid, now = Date.now()) {
    const states = new Map(this.db.prepare('SELECT sale_key,state FROM kitchen').all().map(r => [r.sale_key, r.state]));
    return this.recent(uid, 1, now).filter(o => (states.get(o.key) ?? 'NEW') !== 'DONE')
      .map(o => ({ key: o.key, at: o.at, lines: o.lines, name: o.name, waiter: o.waiter, state: states.get(o.key) ?? 'NEW' })).reverse();
  }
  setKitchen(uid, key, state) {
    if (!['NEW', 'PREPARING', 'READY', 'DONE'].includes(state)) throw Error('Invalid kitchen state.');
    if (!this.receipt(uid, key)) throw Error('Unknown order.');
    this.db.prepare('INSERT INTO kitchen VALUES(?,?) ON CONFLICT(sale_key) DO UPDATE SET state=excluded.state').run(key, state);
  }
  queueAdd(uid, kind, payload) {
    const key = randomUUID();
    this.db.prepare('INSERT INTO queue(key,uid,kind,at,payload) VALUES(?,?,?,?,?)').run(key, uid, kind, Math.floor(Date.now() / 1000), this.codec.seal({ key, ...payload }));
    return key;
  }
  queuePending(uid) {
    return this.db.prepare("SELECT kind,payload FROM queue WHERE uid=? AND remote_id IS NULL AND review IS NULL ORDER BY at,rowid").all(uid)
      .map(r => ({ kind: r.kind, packet: this.codec.open(r.payload) }));
  }
  queueDone(key, id) { this.db.prepare('UPDATE queue SET remote_id=?, review=NULL WHERE key=?').run(id, key); }
  queueReview(key, message) { this.db.prepare('UPDATE queue SET review=? WHERE key=? AND remote_id IS NULL').run(String(message).slice(0, 300), key); }
  queueList(uid, kind, limit = 60) {
    return this.db.prepare('SELECT key,at,payload,remote_id,review FROM queue WHERE uid=? AND kind=? ORDER BY at DESC,rowid DESC LIMIT ?').all(uid, kind, limit)
      .map(r => { const p = this.codec.open(r.payload); delete p.file;
        return { key: r.key, at: r.at, data: p, status: r.review ? 'review' : r.remote_id ? 'synced' : 'unsynced', message: r.review || '' }; });
  }
  complete(key, remoteId) {
    if (!Number.isSafeInteger(remoteId) || remoteId < 1) throw Error('Invalid server receipt.');
    this.db.prepare('UPDATE sales SET remote_id=?, review=NULL WHERE sale_key=? AND remote_id IS NULL').run(remoteId, key);
  }
  review(key) {
    this.db.prepare("UPDATE sales SET review='Server rejected the catalog or transaction' WHERE sale_key=? AND remote_id IS NULL").run(key);
  }
  close() { this.db.close(); }
}

// Answers with the kinds that were sent.
async function reconcileQueue(ledger, uid, submit) {
  const sent = [];
  for (const { kind, packet } of ledger.queuePending(uid)) {
    let response;
    try { response = await submit(kind, packet); } catch { break; }
    if (response.status === 409 || response.status === 400) { ledger.queueReview(packet.key, response.error || 'The server rejected this entry.'); continue; }
    if (response.status !== 200 || !Number.isSafeInteger(response.id) || response.id < 1) break;
    ledger.queueDone(packet.key, response.id);
    sent.push(kind);
  }
  return sent;
}

async function reconcile(ledger, uid, submit) {
  for (const order of ledger.pending(uid)) {
    let response;
    try { response = await submit(order.packet); } catch { break; }
    if (response.status === 409) {
      ledger.review(order.key);
      continue;
    }
    if (response.status !== 200 || !Number.isSafeInteger(response.id) || response.id < 1) break;
    ledger.complete(order.key, response.id);
  }
  return ledger.summary(uid);
}

module.exports = { reconcileQueue, METHODS, Ledger, orderFromCatalog, totals, reconcile };
