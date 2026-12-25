const test = require('node:test');
const assert = require('node:assert/strict');
const { cleanState, viewOf, thanksOf } = require('./screen.cjs');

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
