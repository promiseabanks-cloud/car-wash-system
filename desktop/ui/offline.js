const mount = document.getElementById('counter');
const state = document.getElementById('state');
const retryPrint = document.getElementById('print');
let catalog, intent = crypto.randomUUID(), last;

function sanitizeForm(html) {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  const form = doc.querySelector('form[data-cafe]');
  if (!form) throw Error('The offline Counter template is unavailable.');
  const tags = new Set(['form','input','span','div','p','a','b','strong','small','label','button','section','h3','em','svg','path','circle','line','rect','polyline']);
  const attributes = new Set(['id','class','hidden','role','type','name','placeholder','value','inputmode','min','max','step','maxlength','checked','disabled','required','autocomplete','viewbox','d','fill','stroke','stroke-width','x','y','width','height','cx','cy','r','points','x1','x2','y1','y2']);
  for (const node of [form, ...form.querySelectorAll('*')]) {
    if (!tags.has(node.localName)) { node.remove(); continue; }
    for (const { name } of [...node.attributes]) {
      if (!(attributes.has(name.toLowerCase()) || name.startsWith('aria-') || name.startsWith('data-'))) node.removeAttribute(name);
    }
  }
  for (const tile of form.querySelectorAll('[data-cafe-item]')) {
    const id = tile.dataset.cafeItem;
    const item = catalog.menu[id];
    if (!item) { tile.disabled = true; continue; }
    tile.dataset.name = item[0];
    tile.dataset.price = String(item[1]);
    const price = tile.querySelector('.cafe-tile__price');
    if (price) price.textContent = '₦' + item[1].toLocaleString('en-NG');
    const data = catalog.photos[id]?.data;
    const thumbnail = tile.querySelector('.cafe-thumb');
    if (thumbnail && /^data:image\/(webp|png|jpeg);base64,/.test(data ?? '')) {
      const image = document.createElement('img');
      image.alt = ''; image.src = data;
      thumbnail.replaceChildren(image);
    }
  }
  const chip = form.querySelector('[data-cafe-screen-chip]');
  if (chip) {
    const quick = document.createElement('button');
    quick.type = 'button'; quick.className = chip.className; quick.id = 'quick-second'; quick.style.cssText = 'cursor:pointer;font:inherit';
    quick.innerHTML = chip.innerHTML.replace('not linked', 'second monitor');
    chip.replaceWith(quick);
  }
  form.querySelector('[name=note]')?.closest('label')?.remove();
  const pay = form.querySelector('.cafe-pay');
  if (pay) {
    const label = document.createElement('label');
    label.className = 'ui-field'; label.style.display = 'block'; label.style.margin = '12px 0';
    const caption = document.createElement('span'); caption.textContent = 'Waiter ';
    const hint = document.createElement('small'); hint.textContent = 'who served this order'; caption.append(hint);
    const select = document.createElement('select');
    select.name = 'waiter_id'; select.id = 'waiter'; select.style.cssText = 'width:100%;padding:12px;border-radius:12px;font:inherit';
    select.append(new Option(Object.keys(catalog.staff ?? {}).length ? 'No waiter' : 'No waiters loaded (open the online Counter once)', ''));
    for (const [id, name] of Object.entries(catalog.staff ?? {})) select.append(new Option(name, id));
    select.value = localStorage.getItem('oc-waiter') in (catalog.staff ?? {}) ? localStorage.getItem('oc-waiter') : '';
    select.onchange = () => localStorage.setItem('oc-waiter', select.value);
    label.append(caption, select);
    pay.before(label);
  }
  for (const control of form.querySelectorAll('[name=payment_method]')) {
    if (!['CASH','POS','TRANSFER'].includes(control.value)) control.closest('label').hidden = control.disabled = true;
  }
  const status = form.querySelector('.cafe-mine');
  if (status) status.textContent = catalog.name + ' · Offline';
  return document.importNode(form, true);
}

function quote(cart) {
  let subtotal = 0, base = 0;
  for (const [id, quantity] of Object.entries(cart)) {
    const [name, price] = catalog.menu[id];
    subtotal += price * quantity;
    if (![12,64].includes(Number(id)) && !/^\s*bottled\s+water\b/i.test(name)) base += price * quantity;
  }
  const fee = Object.keys(cart).some(id => (window.offlineTake?.[id] || 0) > 0) ? (Number.isSafeInteger(catalog.fee) ? catalog.fee : 700) : 0;
  return subtotal + fee + Math.round(catalog.rates.reduce((m,r) => m + Math.round(base * r / 10), 0) / 100);
}

const toast = document.getElementById('toast');
function say(text, bad, ms) {
  toast.textContent = text; toast.classList.toggle('bad', !!bad); toast.hidden = false;
  clearTimeout(say.t); if (ms) say.t = setTimeout(() => { toast.hidden = true; }, ms);
}
toast.onclick = () => { toast.hidden = true; };
async function printReceipt() {
  if (!last) return;
  retryPrint.disabled = true;
  say('Printing receipt…', false);
  try {
    await window.CounterLocal.print(last.key);
    say('Receipt printed.', false, 3000);
    state.textContent = 'Sale saved on this PC. Waiting to sync.';
  } catch (error) {
    say('Sale saved, but the receipt did not print: ' + error.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, '') + ' Press "Print last receipt" to retry.', true);
  } finally { retryPrint.disabled = false; }
}
async function loadPrinters() {
  const select = document.getElementById('printer');
  try {
    const { current, list } = await window.CounterLocal.printers();
    select.replaceChildren(new Option('Printer: automatic', ''), ...list.map(n => new Option(n, n)));
    select.value = list.includes(current) ? current : '';
  } catch {}
  select.onchange = () => window.CounterLocal.setPrinter(select.value);
}
loadPrinters();

window.desktopTotal = quote;
window.C1904UI = { dialog: async data => window.confirm(data.text) };
window.desktopInvoice = async data => {
  say('Printing invoice…', false);
  try { await window.CounterLocal.printInvoice(data); say('Invoice printed. It is not a receipt.', false, 3000); }
  catch (error) { say('Invoice did not print: ' + error.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, ''), true); }
};
window.offlineTake = {};
window.desktopTakeoutFee = () => Object.values(window.offlineTake).some(n => n > 0) ? (Number.isSafeInteger(catalog.fee) ? catalog.fee : 700) : 0;
window.desktopCommit = async (cart, name, total, method) => {
  try {
    last = await window.CounterLocal.save({ intent, cart, name, quote: total, method, take: { ...window.offlineTake }, waiter: document.getElementById('waiter')?.value ?? '' });
  } catch (error) { state.textContent = error.message; return false; }
  intent = crypto.randomUUID();
  window.offlineTake = {};
  setTimeout(() => window.parkedChanged?.(true), 0);
  retryPrint.hidden = false;
  state.textContent = 'Sale saved on this PC. Waiting to sync.';
  await printReceipt();
  return true;
};

retryPrint.onclick = printReceipt;
document.getElementById('update').onclick = () => window.CounterLocal.checkUpdate().catch(e => say(clean(e), true));
const openSecond = () => window.CounterLocal.secondScreen().then(r => say(r === 'second' ? 'Customer screen opened on the second display.' : r === 'single' ? 'No second display found. Opened in a window: drag it to the other screen.' : 'Customer screen closed.', false)).catch(e => say(clean(e), true));
mount.addEventListener('click', e => { if (e.target.closest('#quick-second')) openSecond(); });
document.getElementById('online').onclick = () => window.CounterLocal.online();
window.CounterLocal.catalog().then(data => {
  catalog = data;
  last = data.last;
  retryPrint.hidden = !last;
  mount.append(sanitizeForm(data.form));
  const script = document.createElement('script');
  script.src = 'generated/counter.js';
  const invoice = document.createElement('script'); invoice.src = 'generated/cafe-invoice.js'; document.body.append(invoice);
  script.onerror = () => { state.textContent = 'Counter assets missing. Rebuild the app from 1904 Core.'; };
  document.body.append(script);
  state.textContent = 'Offline · ' + data.pending + ' pending' + (data.review ? ' · ' + data.review + ' need review' : '');
}).catch(error => { state.textContent = error.message; });

const naira = n => '₦' + n.toLocaleString('en-NG');
const METHOD = { CASH: 'Cash', POS: 'POS', TRANSFER: 'Transfer' };
const dayKey = at => new Date(at * 1000).toLocaleDateString('en-CA', { timeZone: 'Africa/Lagos' });
const hhmm = at => new Date(at * 1000).toLocaleTimeString('en-GB', { timeZone: 'Africa/Lagos', hour: '2-digit', minute: '2-digit' });
const STATUS = { synced: 'Synced', unsynced: 'NOT SYNCED', review: 'Needs review' };
function el(tag, props = {}, ...kids) {
  const n = Object.assign(document.createElement(tag), props);
  n.append(...kids.filter(k => k != null)); return n;
}
function renderOrders(list, box) {
  const rows = list.map(o => {
    const b = el('button', { type: 'button', className: 'ui-btn ui-btn--sm', textContent: 'Reprint' });
    b.onclick = async () => {
      b.disabled = true; say('Printing receipt…', false);
      try { await window.CounterLocal.print(o.key); say('Receipt printed.', false, 3000); }
      catch (e) { say('Did not print: ' + e.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, ''), true); }
      finally { b.disabled = false; }
    };
    return el('tr', { className: o.status === 'unsynced' ? 'oc-warn' : o.status === 'review' ? 'oc-bad' : '' },
      el('td', { textContent: dayKey(o.at).slice(5) + ' ' + hhmm(o.at) }), el('td', { textContent: o.key.slice(-6) }),
      el('td', { textContent: o.lines.map(l => l.qty + '× ' + l.name + (l.out ? ' (' + l.out + ' out)' : '')).join(', ') }),
      el('td', { textContent: o.waiter || '-' }), el('td', { textContent: METHOD[o.method] || o.method }), el('td', { className: 'oc-num', textContent: naira(o.total) }),
      el('td', { textContent: STATUS[o.status] }), el('td', {}, b));
  });
  box.replaceChildren(el('h2', { textContent: 'Orders (last 14 days)' }),
    list.length ? el('table', { className: 'oc-table' }, el('thead', {}, el('tr', {}, ...['Time', 'Ref', 'Items', 'Waiter', 'Paid by', 'Total', 'Sync', ''].map(t => el('th', { textContent: t })))), el('tbody', {}, ...rows))
      : el('p', { textContent: 'No offline sales saved on this PC yet.' }));
}
function renderStats(list, box) {
  const today = dayKey(Date.now() / 1000), t = list.filter(o => dayKey(o.at) === today);
  const sum = a => a.reduce((n, o) => n + o.total, 0);
  const tile = (label, value) => el('div', { className: 'oc-tile' }, el('small', { textContent: label }), el('b', { textContent: value }));
  const days = {};
  for (const o of list) (days[dayKey(o.at)] ||= []).push(o);
  const unsynced = list.filter(o => o.status === 'unsynced').length, review = list.filter(o => o.status === 'review').length;
  box.replaceChildren(el('h2', { textContent: 'Stats from this PC' }),
    el('div', { className: 'oc-tiles' }, tile('Orders today', String(t.length)), tile('Sales today', naira(sum(t))),
      ...Object.entries(METHOD).map(([k, v]) => tile(v + ' today', naira(sum(t.filter(o => o.method === k))))),
      tile('Not synced yet', String(unsynced)), tile('Need review', String(review))),
    el('h3', { textContent: 'Served by waiter today' }),
    (() => {
      const w = {};
      for (const o of t) { const k = o.waiter || 'No waiter'; (w[k] ||= []).push(o); }
      const rows = Object.entries(w).map(([k, a]) => el('tr', {}, el('td', { textContent: k }), el('td', { textContent: String(a.length) }), el('td', { className: 'oc-num', textContent: naira(sum(a)) })));
      return rows.length ? el('table', { className: 'oc-table' }, el('thead', {}, el('tr', {}, ...['Waiter', 'Orders', 'Total'].map(x => el('th', { textContent: x })))), el('tbody', {}, ...rows)) : el('p', { textContent: 'No sales yet today.' });
    })(),
    el('h3', { textContent: 'Last 14 days' }),
    el('table', { className: 'oc-table' }, el('thead', {}, el('tr', {}, ...['Day', 'Orders', 'Total'].map(x => el('th', { textContent: x })))),
      el('tbody', {}, ...Object.entries(days).sort().reverse().map(([d, a]) => el('tr', {}, el('td', { textContent: d }), el('td', { textContent: String(a.length) }), el('td', { className: 'oc-num', textContent: naira(sum(a)) }))))),
    el('p', { className: 'ui-fine', textContent: 'Only sales rung up on this PC while offline are listed here. Online sales are in the live Counter.' }));
}
const NEXT = { NEW: ['PREPARING', 'Start'], PREPARING: ['READY', 'Ready'], READY: ['DONE', 'Collected'] };
async function renderKitchen(box) {
  const list = await window.CounterLocal.kitchen();
  const cards = list.map(o => {
    const [next, label] = NEXT[o.state];
    const go = el('button', { type: 'button', className: 'ui-btn', textContent: label });
    go.onclick = async () => { try { await window.CounterLocal.setKitchen(o.key, next); await renderKitchen(box); } catch (e) { say(e.message, true); } };
    return el('div', { className: 'oc-ticket oc-' + o.state.toLowerCase() },
      el('div', { className: 'oc-ticket__h' }, el('b', { textContent: '#' + o.key.slice(-4) }), el('span', { textContent: hhmm(o.at) + ' · ' + o.state }),
        o.waiter ? el('small', { textContent: 'Waiter ' + o.waiter }) : null),
      ...o.lines.map(l => el('div', { textContent: l.qty + ' × ' + l.name + (l.out ? ' (' + l.out + ' takeout)' : '') })), go);
  });
  box.replaceChildren(el('h2', { textContent: 'Kitchen board (orders rung up on this PC today)' }),
    cards.length ? el('div', { className: 'oc-tickets' }, ...cards) : el('p', { textContent: 'No open orders.' }));
}
const todayLagos = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Lagos' });
const clean = e => e.message.replace(/^Error invoking remote method '[^']+': (Error: )?/, '');
function field(label, input) { const l = el('label', { className: 'ui-field' }, el('span', { textContent: label }), input); return l; }
function queueTable(rows, describe) {
  return el('table', { className: 'oc-table' }, el('thead', {}, el('tr', {}, ...['Saved', 'Entry', 'Sync'].map(t => el('th', { textContent: t })))),
    el('tbody', {}, ...rows.map(r => el('tr', { className: r.status === 'unsynced' ? 'oc-warn' : r.status === 'review' ? 'oc-bad' : '' },
      el('td', { textContent: dayKey(r.at).slice(5) + ' ' + hhmm(r.at) }), el('td', { textContent: describe(r.data) }),
      el('td', { textContent: r.status === 'synced' ? 'Synced' : r.status === 'review' ? 'Needs review: ' + r.message : 'NOT SYNCED' })))));
}
const toB64 = file => new Promise((resolve, reject) => { const r = new FileReader(); r.onload = () => resolve(String(r.result).split(',')[1] || ''); r.onerror = () => reject(Error('Could not read that file.')); r.readAsDataURL(file); });
async function renderExpenses(box) {
  const x = await window.CounterLocal.extras();
  if (!x.can_expense) { box.replaceChildren(el('h2', { textContent: 'Expenses' }), el('p', { textContent: 'This account cannot add expenses, or the list has not loaded yet. Open the online Counter once while connected.' })); return; }
  const cat = el('select', { name: 'category' }, ...x.cats.map(c => new Option(c, c)), new Option('Other', 'Other'));
  const other = el('input', { placeholder: 'What was it for?', maxLength: 80 });
  const item = el('input', { placeholder: 'e.g. 20 litres diesel', maxLength: 160 });
  const amount = el('input', { inputMode: 'decimal', placeholder: '₦' });
  const qty = el('input', { placeholder: 'e.g. 3 bags', maxLength: 60 });
  const litres = el('input', { inputMode: 'decimal', placeholder: 'Litres (for Fuel)' });
  const unit = el('select', {}, ...Object.entries(x.sides).map(([k, v]) => new Option(v, k)));
  const date = el('input', { type: 'date', value: todayLagos(), max: todayLagos() });
  const note = el('input', { maxLength: 255, placeholder: 'optional' });
  const proof = el('input', { type: 'file', accept: 'image/*' });
  const save = el('button', { type: 'button', className: 'ui-btn', textContent: 'Save expense' });
  other.hidden = true;
  cat.onchange = () => { other.hidden = cat.value !== 'Other'; };
  save.onclick = async () => {
    save.disabled = true;
    try {
      const f = proof.files[0];
      if (!f) throw Error('Add a proof photo of the receipt.');
      if (f.size > 6 * 1024 * 1024) throw Error('That photo is over 6 MB. Pick a smaller one.');
      await window.CounterLocal.queueAdd('expense', { post: { category: cat.value, category_other: other.value, item: item.value, quantity: qty.value,
        litres: litres.value, amount: amount.value, spent_on: date.value, note: note.value, unit: unit.value }, file: { name: f.name, b64: await toB64(f) } });
      say('Expense saved on this PC. It will sync when the internet is on.', false, 4000);
      await renderExpenses(box);
    } catch (e) { say(clean(e), true); } finally { save.disabled = false; }
  };
  const list = await window.CounterLocal.queueList('expense');
  box.replaceChildren(el('h2', { textContent: 'Expenses (saved here, sent when online)' }),
    el('div', { className: 'oc-form' }, field('Category', cat), field('Other', other), field('Item', item), field('Amount', amount), field('Quantity', qty), field('Litres', litres),
      field('Side', unit), field('Date', date), field('Note', note), field('Proof photo', proof), save),
    el('h3', { textContent: 'Recent entries on this PC' }),
    list.length ? queueTable(list, d => d.post.category + (d.post.item ? ' · ' + d.post.item : '') + ' · ₦' + d.post.amount) : el('p', { textContent: 'None yet.' }));
}
async function renderStock(box) {
  const x = await window.CounterLocal.extras();
  if (!x.stock_side) { box.replaceChildren(el('h2', { textContent: 'Stock count' }), el('p', { textContent: 'This account does not count stock, or the list has not loaded yet. Open the online Counter once while connected.' })); return; }
  const inputs = x.stock.map(([id, name, unit]) => [id, name, unit, el('input', { inputMode: 'decimal', placeholder: 'count', className: 'oc-qty' })]);
  const save = el('button', { type: 'button', className: 'ui-btn', textContent: 'Save count' });
  save.onclick = async () => {
    save.disabled = true;
    try {
      const counts = inputs.filter(([, , , i]) => i.value.trim() !== '').map(([id, , , i]) => ({ item_id: id, qty: Number(i.value.replace(',', '.')) }));
      await window.CounterLocal.queueAdd('stock', { counts });
      say('Stock count saved on this PC. It will sync when the internet is on.', false, 4000);
      await renderStock(box);
    } catch (e) { say(clean(e), true); } finally { save.disabled = false; }
  };
  const list = await window.CounterLocal.queueList('stock');
  box.replaceChildren(el('h2', { textContent: 'Stock count (fill only what you counted)' }),
    el('table', { className: 'oc-table' }, el('tbody', {}, ...inputs.map(([, name, unit, input]) => el('tr', {}, el('td', { textContent: name }), el('td', { textContent: unit }), el('td', {}, input))))), save,
    el('h3', { textContent: 'Recent counts on this PC' }),
    list.length ? queueTable(list, d => d.counts.length + ' items counted') : el('p', { textContent: 'None yet.' }));
}
async function showView(name) {
  for (const b of document.querySelectorAll('.oc-rail [data-view]')) b.classList.toggle('is-on', b.dataset.view === name);
  document.getElementById('counter').hidden = name !== 'counter';
  for (const v of ['orders', 'members', 'kitchen', 'expenses', 'stock', 'stats']) document.getElementById('view-' + v).hidden = name !== v;
  if (name === 'counter') return;
  try {
    if (name === 'members') return await window.renderMembers(document.getElementById('view-members'));
    if (name === 'kitchen') return await renderKitchen(document.getElementById('view-kitchen'));
    if (name === 'expenses') return await renderExpenses(document.getElementById('view-expenses'));
    if (name === 'stock') return await renderStock(document.getElementById('view-stock'));
    const list = await window.CounterLocal.orders();
    (name === 'orders' ? renderOrders : renderStats)(list, document.getElementById('view-' + name));
  } catch (error) { say(error.message, true); }
}
for (const b of document.querySelectorAll('.oc-rail [data-view]')) b.onclick = () => showView(b.dataset.view);

// Eat in / takeout per item, like the online Counter.
function decorateLines(box) {
  for (const line of box.querySelectorAll('.cafe-line')) {
    if (line.querySelector('.cafe-take')) continue;
    const id = line.dataset.id, qty = Number(line.querySelector('.cafe-qty b')?.textContent) || 1;
    const n = Math.min(window.offlineTake[id] || 0, qty);
    if (n) window.offlineTake[id] = n; else delete window.offlineTake[id];
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'cafe-take ui-btn ui-btn--sm ui-btn--ghost';
    b.textContent = n ? n + ' takeout' : 'Eat in';
    b.onclick = () => {
      const next = ((window.offlineTake[id] || 0) + 1) % (qty + 1);
      if (next) window.offlineTake[id] = next; else delete window.offlineTake[id];
      b.textContent = next ? next + ' takeout' : 'Eat in';
      // Recalculate the total (fee) once, after this click. Not from the observer, so it cannot loop.
      setTimeout(() => window.desktopOrder?.set(window.desktopOrder.get()), 0);
    };
    line.querySelector('.cafe-qty').after(b);
  }
}
new MutationObserver(() => { const box = document.querySelector('[data-cafe-lines]'); if (box) decorateLines(box); })
  .observe(document.getElementById('counter'), { childList: true, subtree: true });

// Back online: go back to the live Counter on its own once no order is being taken.
let internetBack = false;
const cartEmpty = () => !document.querySelector('.cafe-line');
function resumeIfIdle() {
  if (internetBack && cartEmpty() && !document.querySelector('.mq-id input:focus:not(:placeholder-shown)')) { state.textContent = 'Internet is back. Syncing…'; window.CounterLocal.online(); }
}
setInterval(resumeIfIdle, 3000);
window.CounterLocal.onConnection(up => {
  if (!up) return;
  internetBack = true;
  if (!cartEmpty()) say('Internet is back. The Counter will reconnect and sync when this order is finished.', false, 6000);
  resumeIfIdle();
});

// Several open orders: park the current one, serve the next customer, come back later.
(() => {
  const bar = document.getElementById('parked'), KEY = 'oc-parked';
  let parked = [];
  try { parked = JSON.parse(localStorage.getItem(KEY) || '[]').filter(o => o && o.cart); } catch { parked = []; }
  const save = () => { try { localStorage.setItem(KEY, JSON.stringify(parked)); } catch {} };
  const hasItems = o => Object.keys(o.cart || {}).length > 0;
  const total = o => { try { return window.desktopTotal(o.cart); } catch { return 0; } };
  const current = () => ({ ...window.desktopOrder.get(), take: { ...window.offlineTake } });
  const load = o => { window.offlineTake = { ...(o.take || {}) }; window.desktopOrder.set({ cart: o.cart, name: o.name }); };
  function draw() {
    if (!window.desktopOrder) return;
    const live = current();
    const newBtn = el('button', { type: 'button', className: 'ui-btn ui-btn--sm', textContent: '+ New order' });
    newBtn.disabled = !hasItems(live);
    newBtn.onclick = () => { parked.push({ id: crypto.randomUUID(), ...live, at: Date.now() }); save(); load({ cart: {}, name: '', take: {} }); draw(); };
    const tabs = parked.map((o, i) => {
      const b = el('button', { type: 'button', className: 'ui-btn ui-btn--sm ui-btn--ghost', textContent: (o.name || 'Order ' + (i + 1)) + ' · ' + naira(total(o)) });
      b.onclick = () => {
        const mine = current();
        parked = parked.filter(p => p.id !== o.id);
        if (hasItems(mine)) parked.push({ id: crypto.randomUUID(), ...mine, at: Date.now() });
        save(); load(o); draw();
      };
      return b;
    });
    bar.hidden = !parked.length && !hasItems(live);
    bar.replaceChildren(el('b', { textContent: 'Open orders: ' }), el('span', { className: 'oc-cur', textContent: hasItems(live) ? (live.name || 'Current') + ' · ' + naira(total(live)) : (live.name || 'Current') + ' (empty)' }), newBtn, ...tabs);
  }
  window.parkedChanged = draw;
  // Keep the bar live while the cashier adds items, and restore parked orders after a restart.
  const wait = setInterval(() => {
    if (!window.desktopOrder) return;
    clearInterval(wait);
    new MutationObserver(draw).observe(document.getElementById('counter'), { childList: true, subtree: true, characterData: true });
    draw();
  }, 300);
})();
