const test = require('node:test'); const assert = require('node:assert');
const { Ledger, orderFromCatalog } = require('./ledger.cjs');
test('today lists sales with sync status', () => {
  const l = new Ledger(':memory:', { seal: v => Buffer.from(JSON.stringify(v)), open: b => JSON.parse(Buffer.from(b).toString()) });
  const now = Date.now(), cat = { uid: 1, name: 'A', menu: { 5: ['Tea', 500] }, rates: [0, 0], issued: now - 1000, expires: now + 1e6 };
  const o = orderFromCatalog(cat, { 5: 2 }, 'x', now);
  l.saveSale('11111111-1111-1111-1111-111111111111', 1, o, 1000);
  assert.deepEqual(l.today(1, now).map(x => [x.total, x.status]), [[1000, 'unsynced']]);
  l.complete(o.key, 9);
  assert.equal(l.today(1, now)[0].status, 'synced');
  assert.equal(l.today(1, now + 2 * 86400000).length, 0);
});
test('method is recorded and validated', () => {
  const { orderFromCatalog: f } = require('./ledger.cjs'); const now = Date.now();
  const cat = { uid: 1, name: 'A', menu: { 5: ['Tea', 500] }, rates: [0, 0], issued: now - 1000, expires: now + 1e6 };
  assert.equal(f(cat, { 5: 1 }, '', now, 'POS').packet.method, 'POS');
  assert.throws(() => f(cat, { 5: 1 }, '', now, 'WALLET'));
});
test('takeout quantities are validated and stored', () => {
  const { orderFromCatalog: f } = require('./ledger.cjs'); const now = Date.now();
  const cat = { uid: 1, name: 'A', menu: { 5: ['Tea', 500] }, rates: [0, 0], issued: now - 1000, expires: now + 1e6 };
  assert.deepEqual(f(cat, { 5: 2 }, '', now, 'CASH', { 5: 1 }).packet.take, { 5: 1 });
  assert.throws(() => f(cat, { 5: 2 }, '', now, 'CASH', { 5: 3 }));
});
test('waiter must be on the cached list and is recorded', () => {
  const { orderFromCatalog: f } = require('./ledger.cjs'); const now = Date.now();
  const cat = { uid: 1, name: 'A', menu: { 5: ['Tea', 500] }, staff: { w1: 'Ada' }, rates: [0, 0], issued: now - 1000, expires: now + 1e6 };
  const o = f(cat, { 5: 1 }, '', now, 'CASH', {}, 'w1');
  assert.equal(o.packet.waiter, 'w1'); assert.equal(o.packet.served, 'Ada');
  assert.throws(() => f(cat, { 5: 1 }, '', now, 'CASH', {}, 'nope'));
});
test('kitchen board tracks state', () => {
  const l = new Ledger(':memory:', { seal: v => Buffer.from(JSON.stringify(v)), open: b => JSON.parse(Buffer.from(b).toString()) });
  const now = Date.now(), cat = { uid: 1, name: 'A', menu: { 5: ['Tea', 500] }, rates: [0, 0], issued: now - 1000, expires: now + 1e6 };
  const o = orderFromCatalog(cat, { 5: 1 }, '', now);
  l.saveSale('22222222-2222-2222-2222-222222222222', 1, o, 500);
  assert.equal(l.kitchen(1, now)[0].state, 'NEW');
  l.setKitchen(1, o.key, 'DONE'); assert.equal(l.kitchen(1, now).length, 0);
});
test('queue stores entries and reconciles with idempotent outcomes', async () => {
  const { reconcileQueue } = require('./ledger.cjs');
  const l = new Ledger(':memory:', { seal: v => Buffer.from(JSON.stringify(v)), open: b => JSON.parse(Buffer.from(b).toString()) });
  const k1 = l.queueAdd(1, 'stock', { counts: [{ item_id: 1, qty: 2 }] });
  const k2 = l.queueAdd(1, 'expense', { post: { category: 'Fuel' }, file: { name: 'a.jpg', b64: 'AAAA' } });
  await reconcileQueue(l, 1, async (kind) => kind === 'stock' ? { status: 200, id: 5 } : { status: 409, error: 'No' });
  assert.deepEqual(l.queueList(1, 'stock').map(r => r.status), ['synced']);
  const e = l.queueList(1, 'expense')[0]; assert.equal(e.status, 'review'); assert.equal(e.message, 'No'); assert.equal(e.data.file, undefined);
  assert.equal(l.queuePending(1).length, 0);
});
