const test = require('node:test');
const assert = require('node:assert/strict');
const { cleanState, cleanMember, cleanHi, promosOf, viewOf, thanksOf, isCounterUrl } = require('./screen.cjs');

const menu = [{ cat: 'Drinks', items: [{ id: '5', name: 'Latte', price: 3500, photo: 'https://admin.1904solutions.com/a.jpg' }, { id: 'x', name: 'Bad' }, { id: '6', name: 'Evil', price: 1, photo: 'https://evil.example/a.jpg' }] }];

test('only valid items and safe photos survive', () => {
  const s = cleanState({ menu });
  assert.deepEqual(s.menu[0].items.map(i => i.id), ['5', '6']);
  assert.equal(s.menu[0].items[0].photo, 'https://admin.1904solutions.com/a.jpg');
  assert.equal(s.menu[0].items[1].photo, '');
});
test('cached photo wins over the web address', () => {
  const data = 'data:image/png;base64,AAAA';
  assert.equal(cleanState({ menu }, { 5: { data } }).menu[0].items[0].photo, data);
  assert.equal(cleanState({ menu }, { 5: { data: 'javascript:alert(1)' } }).menu[0].items[0].photo, 'https://admin.1904solutions.com/a.jpg');
});
test('state follows the cart, then the name, then idle', () => {
  const lines = [{ id: '5', name: 'Latte', qty: 2, price: 3500, line: 7000 }];
  assert.equal(viewOf(cleanState({ menu, lines, name: 'Mr. Toby' }), null).state, 'order');
  assert.equal(viewOf(cleanState({ menu, lines, name: 'Mr. Toby' }), null).order.total, 7000);
  assert.equal(viewOf(cleanState({ menu, name: 'Mr. Toby' }), null).state, 'welcome');
  assert.equal(viewOf(cleanState({ menu }), null).state, 'idle');
});
test('thank-you shows until it expires', () => {
  const t = { data: thanksOf([{ name: 'Latte', qty: 1, line: 3500 }], 3500, 'Mr. Toby', 'POS', 'AB12'), until: 1000 };
  assert.equal(viewOf(cleanState({ menu }), t, 500).state, 'thanks');
  assert.equal(t.data.method, 'POS');
  assert.equal(viewOf(cleanState({ menu }), t, 1500).state, 'idle');
});
test('junk input does not throw', () => {
  assert.equal(cleanState(null).menu.length, 0);
  assert.equal(cleanState({ lines: [{ name: 'x', qty: -3 }], total: 'a' }).lines.length, 0);
});

test('the member code shows until it runs out, with a hello on top', () => {
  const m = cleanMember({ qr: 'M0 0h1v1h-1z', left: 120 }, 1000);
  const c = { ...cleanState({ menu }), at: 0 };
  assert.equal(viewOf(c, null, 2000, m).state, 'member');
  assert.equal(viewOf(c, null, 2000, m).member.hi, null);
  Object.assign(m, { hi: cleanHi({ n: 'a1', status: 'out', first: 'Ada', words: '3 days left', washes: 2 }), hiUntil: 9000 });
  assert.equal(viewOf(c, null, 2000, m).member.hi.first, 'Ada');
  assert.equal(viewOf(c, null, 10000, m).member.hi, null);
  assert.equal(viewOf(c, null, 121001, m).state, 'idle');
});
test('a sale started or paid after the code comes first, an older one does not', () => {
  const m = cleanMember({ qr: 'M0 0h1v1h-1z', left: 120 }, 1000);
  const lines = [{ id: '5', name: 'Latte', qty: 1, price: 3500, line: 3500 }];
  assert.equal(viewOf({ ...cleanState({ menu, lines }), at: 500 }, null, 2000, m).state, 'member');
  assert.equal(viewOf({ ...cleanState({ menu, lines }), at: 1500 }, null, 2000, m).state, 'order');
  assert.equal(viewOf({ ...cleanState({ menu }), at: 0 }, { data: {}, at: 1500, until: 5000 }, 2000, m).state, 'thanks');
});
test('only a drawn code and known greetings get through', () => {
  assert.equal(cleanMember({ qr: '"><script>', left: 10 }), null);
  assert.equal(cleanMember({ qr: 'M0 0', left: 0 }), null);
  assert.equal(cleanHi({ status: 'boss' }), null);
  assert.deepEqual(promosOf(['Hi', 5, '']), ['Hi']);
});
test('both Counter addresses count, nothing else', () => {
  const o = 'https://admin.1904solutions.com';
  assert.ok(isCounterUrl(o + '/', o) && isCounterUrl(o + '/?tab=cafe', o));
  assert.ok(!isCounterUrl(o + '/?tab=cafe_orders', o) && !isCounterUrl('https://evil.example/', o));
});
