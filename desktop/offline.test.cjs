const test = require('node:test');
const assert = require('node:assert/strict');
const { mkdtempSync, rmSync } = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
const { randomUUID } = require('node:crypto');
const { Ledger, orderFromCatalog, totals, reconcile } = require('./ledger.cjs');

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
