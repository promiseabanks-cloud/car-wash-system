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
