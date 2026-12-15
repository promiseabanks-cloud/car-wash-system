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
  form.querySelector('[data-cafe-screen-chip]')?.remove();
  form.querySelector('[name=note]')?.closest('label')?.remove();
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
  return subtotal + Math.round(catalog.rates.reduce((m,r) => m + Math.round(base * r / 10), 0) / 100);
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
window.offlineTake = {};
window.desktopCommit = async (cart, name, total, method) => {
  try {
    last = await window.CounterLocal.save({ intent, cart, name, quote: total, method, take: { ...window.offlineTake } });
  } catch (error) { state.textContent = error.message; return false; }
  intent = crypto.randomUUID();
  window.offlineTake = {};
  retryPrint.hidden = false;
  state.textContent = 'Sale saved on this PC. Waiting to sync.';
  await printReceipt();
  return true;
};

retryPrint.onclick = printReceipt;
document.getElementById('online').onclick = () => window.CounterLocal.online();
window.CounterLocal.catalog().then(data => {
  catalog = data;
  last = data.last;
  retryPrint.hidden = !last;
  mount.append(sanitizeForm(data.form));
  const script = document.createElement('script');
  script.src = 'generated/counter.js';
  script.onerror = () => { state.textContent = 'Counter assets missing. Rebuild the app from 1904 Core.'; };
  document.body.append(script);
  state.textContent = 'Offline · ' + data.pending + ' pending' + (data.review ? ' · ' + data.review + ' need review' : '');
}).catch(error => { state.textContent = error.message; });

const panel = document.getElementById('statspanel');
const naira = n => '₦' + n.toLocaleString('en-NG');
document.getElementById('stats').onclick = async () => {
  if (!panel.hidden) { panel.hidden = true; return; }
  try {
    const d = await window.CounterLocal.stats();
    const head = document.createElement('p');
    head.textContent = 'Today on this PC: ' + d.count + ' orders · ' + naira(d.total) + ' · ' + d.unsynced + ' not yet synced' + (d.review ? ' · ' + d.review + ' need review' : '');
    const rows = d.list.map(o => {
      const r = document.createElement('div');
      r.textContent = new Date(o.at * 1000).toLocaleTimeString('en-GB', { timeZone: 'Africa/Lagos', hour: '2-digit', minute: '2-digit' }) +
        ' · ' + o.key.slice(-6) + ' · ' + naira(o.total) + ' · ' + (o.status === 'synced' ? 'synced' : o.status === 'review' ? 'needs review' : 'NOT SYNCED');
      return r;
    });
    panel.replaceChildren(head, ...rows);
    panel.hidden = false;
  } catch (error) { state.textContent = error.message; }
};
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
  if (internetBack && cartEmpty()) { state.textContent = 'Internet is back. Syncing…'; window.CounterLocal.online(); }
}
setInterval(resumeIfIdle, 3000);
window.CounterLocal.onConnection(up => {
  if (!up) return;
  internetBack = true;
  if (!cartEmpty()) say('Internet is back. The Counter will reconnect and sync when this order is finished.', false, 6000);
  resumeIfIdle();
});
