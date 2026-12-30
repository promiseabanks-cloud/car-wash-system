const test = require('node:test');
const assert = require('node:assert/strict');
const { newDesk, offlineKey, cleanPack, standing, check, todayList, qrPath, dayOf } = require('./members.cjs');

const at = iso => Math.floor(Date.parse(iso) / 1000);
const now = at('2026-12-30T09:00:00Z'); // 10 am in Lagos
const secret = 'a'.repeat(64);
const raw = { today: '2026-12-30', now, desk: 'ABCDEF', secret, url: 'https://app.1904solutions.com/?tab=checkin&k=', list: [
  { uid: 5, code: 'BE 45', first: 'Bea', end: '2027-01-10', washes: 3, state: '', at: 0 },
  { uid: 6, code: 'TO 123', first: 'Tolu', end: '2026-12-30', washes: 1, state: 'in', at: now - 3600 },
  { uid: 7, code: 'AM 29', first: 'Ama', end: '', washes: 0, state: '', at: 0 }] };
const pack = cleanPack(raw, 'ABCDEF', now * 1000);
const ev = (uid, want, t, status = 'unsynced') => ({ status, data: { uid, want, at: t } });

test('the pass is only accepted for this computer and this website', () => {
  assert.equal(pack.list.length, 3); assert.equal(pack.skew, 0);
  assert.equal(cleanPack(raw, 'GHJKMN', now * 1000), null);
  assert.equal(cleanPack({ ...raw, url: 'https://evil.example/?tab=checkin&k=' }, 'ABCDEF'), null);
  assert.equal(cleanPack({ ...raw, secret: '' }, 'ABCDEF'), null);
  assert.equal(cleanPack(null, 'ABCDEF'), null);
  assert.equal(cleanPack(raw, 'ABCDEF', (now - 900) * 1000).skew, 900); // This computer's clock is 15 minutes slow.
});
test('the signed code matches the website and fits the QR', () => {
  assert.match(newDesk(Buffer.from([0, 30, 31, 255, 7, 9])), /^[A-Z2-9]{6}$/);
  const key = offlineKey('ABCDEF', secret, now * 1000);
  assert.match(key, /^DABCDEF[A-Z2-9]{17}$/);
  assert.equal(offlineKey('ABCDEF', secret, now * 1000 + 1000), key);
  assert.notEqual(offlineKey('ABCDEF', secret, now * 1000 + 300000), key);
  assert.notEqual(offlineKey('ABCDEF', 'b'.repeat(64), now * 1000), key);
  assert.match(qrPath(raw.url + key), /^M0 0h7v1h-7z/);
  assert.equal(qrPath('x'.repeat(79)), '');
});
test('in, out and back in, with a quick second entry counted once', () => {
  const events = [], go = (id, t) => { const r = check(pack, id, events, t); if (r.add) events.push({ status: 'unsynced', data: r.add }); return r; };
  assert.equal(go('be-45', now).status, 'in');
  assert.deepEqual([go('BE45', now + 5).repeat, events.length], [true, 1]);
  assert.equal(go('BE4S', now + 60).status, 'out');
  assert.equal(go('8E 45', now + 120).status, 'back');
  assert.deepEqual(events.map(e => e.data.want), ['in', 'out', 'in']);
  const list = todayList(pack, events, now + 130);
  assert.deepEqual(list.map(p => [p.first, p.state, p.waiting]), [['Bea', 'in', true], ['Tolu', 'in', false]]);
});
test('carries on from what the website already knew, for that day only', () => {
  assert.equal(check(pack, 'TO 123', [], now).status, 'out');
  assert.equal(check(pack, 'TO 123', [], now).words, 'Last day today');
  const next = at('2026-12-31T09:00:00Z');
  assert.equal(standing(pack, pack.list[1], [ev(6, 'in', now)], next).state, '');
  assert.equal(check(pack, 'BE 45', [ev(5, 'in', now)], next).status, 'in');
  assert.equal(dayOf(at('2026-12-30T23:30:00Z')), '2026-12-31'); // Half past midnight in Lagos.
});
test('ended memberships and unknown IDs save nothing', () => {
  assert.equal(check(pack, 'AM 29', [], now).add, undefined);
  assert.equal(check(pack, 'TO 123', [], at('2026-12-31T09:00:00Z')).status, 'ended');
  assert.throws(() => check(pack, 'ZZ 99', [], now), /No member/);
  assert.throws(() => check(pack, 'hello world', [], now), /two letters/);
});
test('an entry the website refused does not count', () => {
  assert.equal(standing(pack, pack.list[0], [ev(5, 'in', now, 'review')], now + 60).state, '');
  assert.equal(standing(pack, pack.list[0], [ev(5, 'in', now, 'synced')], now + 60).state, 'in');
  // The website heard of a newer scan than the one saved here.
  assert.equal(standing(pack, { ...pack.list[0], state: 'out', at: now + 30 }, [ev(5, 'in', now, 'synced')], now + 60).state, 'out');
});
