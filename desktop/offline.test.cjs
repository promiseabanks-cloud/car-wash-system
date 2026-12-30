const test = require('node:test');
const assert = require('node:assert/strict');
const { mkdtempSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { randomUUID } = require('node:crypto');
const { Ledger, orderFromCatalog, totals, reconcile, reconcileQueue } = require('./ledger.cjs');

const codec = {
  seal: value => Buffer.from(JSON.stringify(value)),
  open: bytes => JSON.parse(Buffer.from(bytes).toString()),
};
const now = Date.now();
const catalog = { uid: 17, name: 'Test cashier', issued: now - 100, expires: now + 10000,
  rates: [75,50], menu: { 1: ['Test meal', 9000], 64: ['Bottled Water', 500] } };
function fixture(t) {
  const dir = mkdtempSync(join(tmpdir(), '1904-ledger-'));
  t.after(() => rmSync(dir, { recursive:true, force:true }));
  return join(dir, 'test.sqlite');
}

test('committed cash sale survives reopening and a lost server response without a duplicate', async t => {
  const file = fixture(t), intent = randomUUID();
  let db = new Ledger(file, codec);
  db.saveCatalog(catalog);
  const order = orderFromCatalog(catalog, { 1: 1, 64: 1 }, 'Ada', now);
  assert.equal(order.money.total, 10625);
  db.saveSale(intent, catalog.uid, order, 10625);
  const repeated = orderFromCatalog(catalog, { 1: 1, 64: 1 }, 'Ada', now);
  assert.equal(db.saveSale(intent, 17, repeated, 10625).key, order.key);
  db.close();
  db = new Ledger(file, codec);
  assert.equal(db.catalog().uid, catalog.uid);
  assert.equal(db.latest(17).key, order.key);
  assert.equal(db.latest(18), null);
  const remote = new Map();
  const record = packet => {
    if (!remote.has(packet.key)) remote.set(packet.key, 1402);
    return remote.get(packet.key);
  };
  await reconcile(db, 17, async packet => { record(packet); throw Error('Connection closed after server commit'); });
  assert.deepEqual({ ...db.summary(17) }, { pending: 1, review: 0 });
  await reconcile(db, 17, async packet => ({ status: 200, id: record(packet) }));
  assert.equal(remote.size, 1);
  assert.equal(db.summary(17).pending, 0);
  db.close();
});

test('changed catalog leaves the saved original in review', async t => {
  const db = new Ledger(fixture(t), codec);
  const order = orderFromCatalog(catalog, { 1: 2 }, '', now);
  db.saveSale(randomUUID(), 17, order, 20250);
  await reconcile(db, 17, async () => ({ status: 409 }));
  assert.deepEqual({ ...db.summary(17) }, { pending: 0, review: 1 });
  assert.equal(db.receipt(17, order.key).money.total, 20250);
  db.close();
});

test('rejects expired access, invalid quantities and a different quoted total', t => {
  const db = new Ledger(fixture(t), codec);
  assert.throws(() => orderFromCatalog(catalog, { 1: 1 }, '', now + 10000), /renew/);
  assert.throws(() => orderFromCatalog(catalog, { 1: 0 }, '', now), /unavailable/);
  const o = orderFromCatalog(catalog, { 64: 1 }, '', now);
  assert.equal(o.money.total, 500);
  assert.equal(totals([{ id: 2, name: 'Meal', price: 2500, quantity: 1 }], [75,0]).rounding, 50);
  assert.throws(() => db.saveSale(randomUUID(), 17, o, 501), /Total changed/);
  assert.equal(db.summary(17).pending, 0);
  db.close();
});

test('takeout adds one flat pack fee per order, not per item', () => {
  const cat = { ...catalog, rates: [0, 0], fee: 700, menu: { 1: ['A', 1000], 2: ['B', 2000] } };
  const eat = orderFromCatalog(cat, { 1: 2, 2: 1 }, '', now, 'CASH', {});
  assert.equal(eat.money.total, 4000);
  const one = orderFromCatalog(cat, { 1: 2, 2: 1 }, '', now, 'CASH', { 1: 1 });
  assert.equal(one.money.total, 4700);
  const all = orderFromCatalog(cat, { 1: 2, 2: 1 }, '', now, 'CASH', { 1: 2, 2: 1 });
  assert.equal(all.money.total, 4700);
  assert.equal(all.packet.total, 4700);
  assert.equal(orderFromCatalog({ ...cat, fee: 0 }, { 1: 1 }, '', now, 'CASH', { 1: 1 }).money.total, 1000);
});

test('member check-ins queue, sync once and keep a refusal; the member list belongs to one person', async t => {
  const db = new Ledger(fixture(t), codec); t.after(() => db.close());
  db.saveMembers(17, { desk: 'ABCDEF' });
  assert.deepEqual(db.members(17), { desk: 'ABCDEF' });
  assert.equal(db.members(18), null);
  const a = db.queueAdd(17, 'visit', { uid: 5, want: 'in', at: 100 }), b = db.queueAdd(17, 'visit', { uid: 6, want: 'in', at: 101 });
  assert.deepEqual(await reconcileQueue(db, 17, async () => { throw Error('offline'); }), []);
  assert.equal(db.queuePending(17).length, 2);
  const seen = [];
  assert.deepEqual(await reconcileQueue(db, 17, async (kind, p) => { seen.push([kind, p.key, p.want, p.at]); return p.uid === 5 ? { status: 200, id: 9 } : { status: 409, error: 'No running membership.' }; }), ['visit']);
  assert.deepEqual(seen, [['visit', a, 'in', 100], ['visit', b, 'in', 101]]);
  assert.deepEqual(db.queueList(17, 'visit').map(e => [e.data.uid, e.status]).sort(), [[5, 'synced'], [6, 'review']]);
  assert.equal(db.queuePending(17).length, 0);
  db.clearCatalog();
  assert.equal(db.members(17), null);
});
