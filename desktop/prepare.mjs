import { readFile, writeFile, mkdir, copyFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const root = resolve(process.argv[2] ?? '..');
const ui = new URL('./ui/generated/', import.meta.url);
await mkdir(ui, { recursive: true });
for (const name of ['app.css','cafe.css','cafe-app.css']) {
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
