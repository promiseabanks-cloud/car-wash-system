import { readFile, writeFile, mkdir, copyFile, readdir } from 'node:fs/promises';
import { resolve } from 'node:path';

const root = resolve(process.argv[2] ?? '..');
const ui = new URL('./ui/generated/', import.meta.url);
await mkdir(ui, { recursive: true });
for (const name of await readdir(resolve(root, 'assets/fonts'))) await copyFile(resolve(root, 'assets/fonts', name), new URL(name, ui));
for (const name of ['app.css','cafe.css','cafe-app.css','cafe-display.css','membership-staff.css']) {
  await copyFile(resolve(root, 'assets', name), new URL(name, ui));
}
let original = await readFile(resolve(root, 'assets/cafe.js'), 'utf8');
function edit(before, after) {
  if (original.split(before).length !== 2) throw Error('Counter source changed. Review adapter anchor: ' + before);
  original = original.replace(before, after);
}
edit('return { n: n, t: t };', 'return { n: n, t: window.desktopTotal(cart) };');
edit('if (okToSend) { clearTimeout(pushT);store.clear();return; }', `if (okToSend) {
      e.preventDefault();
      if (form.dataset.saving) return;
      form.dataset.saving = 'true';
      charge.disabled = true;
      window.desktopCommit(cart, nameField.value, sum().t, (form.querySelector('[name=payment_method]:checked') || {}).value).then(function(saved) {
        if (saved) { cart = {}; resetGuest(); paint(); closeSheet(); }
      }).finally(function() { delete form.dataset.saving; okToSend = false; gate(); });
      return;
    }`);
edit("  tiles.forEach(function (t) { t.addEventListener('click', function () { if (!t.disabled) add(t.getAttribute('data-cafe-item'), 1); }); });",
`  window.desktopOrder = {
    get: function () { return { cart: JSON.parse(JSON.stringify(cart)), name: nameField.value }; },
    set: function (o) { cart = o && o.cart ? o.cart : {}; nameField.value = (o && o.name) || ''; paint(); if (!Object.keys(cart).length) closeSheet(); }
  };
  tiles.forEach(function (t) { t.addEventListener('click', function () { if (!t.disabled) add(t.getAttribute('data-cafe-item'), 1); }); });`);
await writeFile(new URL('counter.js', ui), original);
await copyFile(resolve(root, 'assets/cafe-invoice.js'), new URL('cafe-invoice.js', ui));

// Customer screen: the web script with its server polling swapped for a feed from the desktop app.
let display = await readFile(resolve(root, 'assets/cafe-display.js'), 'utf8');
const startMark = '/* ---- Talking to the server ---- */';
const endMark = '/* ---- Small things ---- */';
const a = display.indexOf(startMark), b = display.indexOf(endMark);
if (a < 0 || b < a || display.split(startMark).length !== 2 || display.split(endMark).length !== 2) throw Error('Customer screen source changed. Review the adapter.');
display = display.slice(0, a) + `/* ---- Desktop feed (replaces the server polling) ---- */
  var ask = $('.cd-member__ask p'); ask.dataset.text = ask.textContent;
  function apply(v) {
    design = v.design || {};
    if (v.menu) {
      var sig = JSON.stringify(v.menu);
      if (sig !== last.menu) { last.menu = sig; missingPhotos.clear(); menu = v.menu; if (shown === 'idle') startSlides(); }
    }
    promos = v.promos || [];
    if (v.state === 'member' && v.member) { ask.textContent = v.member.note || ask.dataset.text; renderMember(v.member); show('member'); }
    else if (v.state === 'welcome' && v.welcome) { welcomePane.querySelector('h1').textContent = 'Welcome, ' + v.welcome + '!'; show('welcome'); }
    else if (v.state === 'order' && v.order) { renderOrder(v.order); show('order'); }
    else if (v.state === 'thanks' && v.thanks) { renderThanks(v.thanks); show('thanks'); }
    else show('idle');
  }
  ` + display.slice(b);
const tail = /code = saved\(\);\s*tick\(\);/;
if (!tail.test(display)) throw Error('Customer screen start-up changed. Review the adapter.');
display = display.replace(tail, 'window.CustomerScreen.onView(apply);');
display = display.replace("document.addEventListener('click', function () { var d = document.documentElement; if (!document.fullscreenElement && d.requestFullscreen) d.requestFullscreen().catch(function () {}); });", '');
await writeFile(new URL('customer.js', ui), display);
