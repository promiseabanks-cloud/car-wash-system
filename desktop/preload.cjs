const { contextBridge, ipcRenderer, webFrame } = require('electron');


// ---- Customer screen feed: reads the Counter on this page and tells the app what the customer should see ----
function startMirror(isOnline) {
  let sent = '', timer = 0;
  const num = t => Number(String(t ?? '').replace(/[^\d.]/g, '')) || 0;
  function snapshot() {
    const form = document.querySelector('form[data-cafe]');
    if (!form) return null;
    const menu = [], price = {};
    for (const g of form.querySelectorAll('[data-cafe-group]')) {
      const items = [];
      for (const t of g.querySelectorAll('[data-cafe-item]')) {
        const id = t.dataset.cafeItem, src = t.querySelector('img')?.getAttribute('src') ?? '';
        price[id] = Number(t.dataset.price) || 0;
        items.push({ id, name: t.dataset.name ?? '', price: price[id], out: t.classList.contains('is-out') || t.disabled,
          photo: /^https:/i.test(src) ? new URL(src, location.href).href : '' });
      }
      menu.push({ cat: g.querySelector('.cafe-group__t')?.textContent ?? '', items });
    }
    const lines = [...form.querySelectorAll('[data-cafe-lines] .cafe-line')].map(row => {
      const id = row.dataset.id, qty = num(row.querySelector('.cafe-qty b')?.textContent) || 1;
      return { id, name: row.querySelector('.cafe-line__name b')?.textContent ?? '', qty, price: price[id] ?? 0, line: num(row.querySelector('.cafe-line__sum')?.textContent) };
    });
    const guest = form.querySelector('input[placeholder*="name" i]');
    return { menu, lines, total: num(form.querySelector('[data-cafe-total2]')?.textContent), name: guest?.value ?? '' };
  }
  function flush() {
    timer = 0;
    const snap = snapshot();
    if (!snap) return;
    const json = JSON.stringify(snap);
    if (json === sent) return;
    sent = json;
    ipcRenderer.send('screen:state', snap);
    if (isOnline) sessionStorage.setItem('cs-last', json);
  }
  const queue = () => { if (!timer) timer = setTimeout(flush, 250); };
  new MutationObserver(queue).observe(document.documentElement, { childList: true, subtree: true, characterData: true });
  document.addEventListener('input', queue, true);
  queue();
  if (!isOnline) return;
  // Online: remember the order when Charge is pressed; after the page reloads with an empty cart, show the thank-you.
  document.addEventListener('submit', event => {
    if (!event.target.matches?.('form[data-cafe]')) return;
    try {
      const snap = JSON.parse(sessionStorage.getItem('cs-last') ?? 'null');
      const method = event.target.querySelector('[name=payment_method]:checked')?.value ?? '';
      if (snap?.lines?.length) sessionStorage.setItem('cs-thanks', JSON.stringify({ at: Date.now(), snap, method }));
    } catch {}
  }, true);
  setTimeout(() => {
    try {
      const pending = JSON.parse(sessionStorage.getItem('cs-thanks') ?? 'null');
      sessionStorage.removeItem('cs-thanks');
      const now = snapshot();
      if (pending && Date.now() - pending.at < 30000 && now && !now.lines.length) {
        const d = new Date();
        ipcRenderer.send('screen:thanks', { lines: pending.snap.lines, total: pending.snap.total, name: pending.snap.name, method: pending.method,
          no: String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0') });
      }
    } catch {}
  }, 1200);
}

// ---- Incoming orders (website now, Chowdeck when imported): ribbon + list on the online Counter ----
function startIncoming() {
  const seenKey = 'cs-seen-orders';
  let seen = null, orders = [], panel = null;
  const esc = t => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const naira = n => '₦' + Number(n || 0).toLocaleString('en-NG');
  const css = document.createElement('style');
  css.textContent = '#cs-ribbons{position:fixed;top:0;left:0;right:0;z-index:99998;display:grid;gap:2px;pointer-events:none}'
    + '.cs-rib{pointer-events:auto;display:flex;gap:12px;align-items:center;padding:10px 16px;background:#105444;color:#fff;font:600 15px system-ui,sans-serif;cursor:pointer;box-shadow:0 2px 8px #0004}'
    + '.cs-rib.cd{background:#c2410c}.cs-rib b{background:#fff;color:#111;border-radius:999px;padding:2px 10px;font-size:12px;text-transform:uppercase}.cs-rib span{flex:1}'
    + '.cs-rib button{background:#0003;color:#fff;border:0;border-radius:8px;padding:4px 10px;cursor:pointer}'
    + '#cs-pill{position:fixed;right:12px;bottom:12px;z-index:99997;background:#111;color:#fff;border:0;border-radius:999px;padding:9px 16px;font:600 13px system-ui,sans-serif;cursor:pointer}'
    + '#cs-panel{position:fixed;right:12px;bottom:56px;z-index:99997;width:min(420px,92vw);max-height:70vh;overflow:auto;background:#fff;color:#111;border-radius:14px;box-shadow:0 8px 30px #0006;font:14px system-ui,sans-serif}'
    + '#cs-panel h3{margin:0;padding:14px 16px;border-bottom:1px solid #eee}#cs-panel .row{padding:10px 16px;border-bottom:1px solid #f0f0f0}'
    + '#cs-panel .tag{display:inline-block;border-radius:999px;padding:1px 9px;font-size:11px;font-weight:700;color:#fff;background:#105444;margin-right:6px}#cs-panel .tag.cd{background:#c2410c}';
  document.head.append(css);
  const ribbons = document.createElement('div'); ribbons.id = 'cs-ribbons'; document.body.append(ribbons);
  const pill = document.createElement('button'); pill.id = 'cs-pill'; pill.type = 'button'; pill.hidden = true; document.body.append(pill);
  function beep() {
    try { const a = new AudioContext(), o = a.createOscillator(), g = a.createGain(); o.connect(g); g.connect(a.destination); o.frequency.value = 880; g.gain.value = .15; o.start(); o.stop(a.currentTime + .25); setTimeout(() => a.close(), 600); } catch {}
  }
  function summary(o) { return o.lines.map(l => l.qty + '× ' + l.name).join(', '); }
  function ribbon(o) {
    const r = document.createElement('div'); r.className = 'cs-rib' + (o.source === 'Chowdeck' ? ' cd' : '');
    r.innerHTML = '<b>' + esc(o.source) + '</b><span>New order' + (o.name ? ' · ' + esc(o.name) : '') + ' · ' + naira(o.total) + ' · ' + esc(summary(o)).slice(0, 90) + '</span><button type="button">Dismiss</button>';
    r.onclick = e => { if (e.target.tagName === 'BUTTON') r.remove(); else { r.remove(); showPanel(true); } };
    ribbons.append(r); beep();
  }
  function showPanel(open) {
    panel?.remove(); panel = null;
    if (!open) return;
    panel = document.createElement('div'); panel.id = 'cs-panel';
    panel.innerHTML = '<h3>Online orders (last 12 hours)</h3>' + (orders.length ? orders.map(o => '<div class="row"><span class="tag' + (o.source === 'Chowdeck' ? ' cd' : '') + '">' + esc(o.source) + '</span><b>' + esc(o.name || 'Guest') + '</b> · ' + naira(o.total)
      + '<br><small>' + esc(o.at.slice(11, 16)) + ' · ' + esc(o.fulfil || '') + ' · ' + esc(o.stage || '') + '</small><br>' + esc(summary(o)) + '</div>').join('') : '<div class="row">No online orders yet.</div>');
    document.body.append(panel);
  }
  pill.onclick = () => showPanel(!panel);
  async function poll() {
    try {
      const res = await fetch('/?oc19i=1', { credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (!data.ok) return;
      orders = data.orders;
      const ids = orders.map(o => o.id);
      if (seen === null) { try { seen = new Set(JSON.parse(localStorage.getItem(seenKey) ?? 'null') ?? ids); } catch { seen = new Set(ids); } }
      for (const o of [...orders].reverse()) if (!seen.has(o.id)) { seen.add(o.id); ribbon(o); }
      localStorage.setItem(seenKey, JSON.stringify([...seen].slice(-200)));
      pill.hidden = false; pill.textContent = 'Online orders (' + orders.length + ')';
      if (panel) showPanel(true);
    } catch {}
  }
  void poll(); setInterval(poll, 20000);
}

// After a sale the website opens the receipt: say thank you from there too, without waiting for the Counter to come back.
function thankFromReceipt() {
  try {
    const pending = JSON.parse(sessionStorage.getItem('cs-thanks') ?? 'null');
    if (!pending || Date.now() - pending.at > 30000) return;
    sessionStorage.removeItem('cs-thanks');
    ipcRenderer.send('screen:thanks', { lines: pending.snap.lines, total: pending.snap.total, name: pending.snap.name, method: pending.method,
      no: document.body.textContent.match(/\bCF-\d+\b/)?.[0] ?? '' });
  } catch {}
}

const online = 'https://admin.1904solutions.com/?tab=cafe';
const isCounter = location.href === online || location.href === new URL(online).origin + '/';
if (location.origin === new URL(online).origin) {
  // The member code goes to the app's own customer screen. Answers 'second' (showing), 'none' (no second display) or 'off'.
  // offline() shows a code made on this computer, for when the website cannot be reached. left() is how long a code stays up.
  contextBridge.exposeInMainWorld('desktopScreen', { member: view => ipcRenderer.invoke('screen:member', view),
    offline: () => ipcRenderer.invoke('screen:member', 'offline'), left: () => ipcRenderer.invoke('screen:member', 'left') });
  if (location.search.startsWith('?tab=cafe_receipt&')) window.addEventListener('DOMContentLoaded', thankFromReceipt, { once: true });
}
if (location.origin === new URL(online).origin) {
  // On the "Customer screen" setup page, "Second monitor" opens the desktop customer screen instead of a web window.
  document.addEventListener('click', event => {
    const choice = event.target.closest?.('[data-monitor]');
    if (!choice || !choice.closest('[data-cafe-linker]')) return;
    event.preventDefault(); event.stopImmediatePropagation();
    void ipcRenderer.invoke('screen:toggle').then(r => {
      const note = choice.querySelector('small');
      if (note) note.textContent = r === 'second' ? 'Opened on the second display' : r === 'single' ? 'No second display found: opened in a window' : 'Customer screen closed';
    });
  }, true);
}
if (location.origin === new URL(online).origin) {
  window.addEventListener('beforeinstallprompt', event => event.preventDefault(), true);
  const markInstall = () => {
    for (const node of document.querySelectorAll('a,button')) {
      if (/^Install 1904 Caf[eé]$/i.test(node.textContent.trim())) node.dataset.desktopInstallRemoved = 'true';
    }
  };
  window.addEventListener('DOMContentLoaded', markInstall, { once: true });
  window.addEventListener('load', () => {
    const nav = performance.getEntriesByType('navigation')[0];
    if (nav) ipcRenderer.send('counter:timing', { server: nav.responseStart, ready: nav.domContentLoadedEventEnd });
  }, { once: true });
}
if (location.origin === new URL(online).origin) {
  // Receipts and invoices printed from the website pages go straight to the receipt printer, not the Windows print dialog.
  contextBridge.exposeInMainWorld('desktopInvoice', data => ipcRenderer.invoke('online:print-invoice', data));
  contextBridge.exposeInMainWorld('desktopPrintReceipt', payload => ipcRenderer.invoke('online:print-receipt', payload));
  webFrame.executeJavaScript(`(() => {
    const get = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, 'contentWindow').get;
    Object.defineProperty(HTMLIFrameElement.prototype, 'contentWindow', { configurable: true, get() {
      const w = get.call(this);
      if (w && this.id === 'cafe-print-frame' && !w.__desktopPrint) {
        w.__desktopPrint = true;
        // The website's normal Print queues the cashier copy after the customer copy (afterprint). The app prints both itself, so it only notes that here.
        let pair = false;
        const listen = w.addEventListener.bind(w);
        w.addEventListener = (type, fn, opt) => { if (type === 'afterprint') { pair = true; return; } return listen(type, fn, opt); };
        w.print = () => {
          const d = this.contentDocument;
          window.desktopPrintReceipt({ css: [...d.querySelectorAll('style')].map(x => x.textContent).join('\\n'), html: d.body.innerHTML, pair })
            .catch(e => alert('Receipt did not print: ' + String(e.message || e).replace(/^Error invoking remote method [^:]+: (Error: )?/, '')));
        };
      }
      return w;
    } });
  })()`);
}
if (isCounter) {
  window.addEventListener('DOMContentLoaded', () => { if (!document.querySelector('form[data-cafe]')) return; startMirror(true); startIncoming(); }, { once: true });
  window.addEventListener('DOMContentLoaded', () => {
    setTimeout(async () => {
      try {
        const auth = JSON.parse(sessionStorage.getItem('oc19') ?? 'null');
        if (!auth || !document.querySelector('form[data-cafe]')) return;
        if (!await ipcRenderer.invoke('counter:refresh-needed', auth.uid, auth.nonce)) return;
        const current = await fetch(online, { cache: 'no-store', redirect: 'error' });
        if (!current.ok) return;
        const html = await current.text();
        const page = new DOMParser().parseFromString(html, 'text/html');
        const form = page.querySelector('form[data-cafe]');
        const match = html.match(/const tx16rates=\[(0|75),(0|50)\]/);
        if (!form || !match) return;
        const photos = {};
        for (const tile of form.querySelectorAll('[data-cafe-item]')) {
          const src = tile.querySelector('img')?.getAttribute('src');
          if (src) photos[tile.dataset.cafeItem] = new URL(src, online).href;
        }
        for (const image of form.querySelectorAll('img')) image.remove();
        for (const input of form.querySelectorAll('input[type=hidden]')) {
          if (!['cart','order_key','customer_id','screen_code'].includes(input.name)) input.remove();
          else if (input.name === 'order_key' || input.name === 'screen_code') input.value = '';
        }
        await ipcRenderer.invoke('counter:capture', { uid: auth.uid, nonce: auth.nonce, end: auth.end,
          rates: [Number(match[1]), Number(match[2])], form: form.outerHTML, photos });
      } catch (error) { console.warn('Offline Counter preparation failed:', error.message); }
    }, 1500);
  });
} else if (location.protocol === 'file:' && location.pathname.endsWith('/ui/counter.html')) {
  window.addEventListener('DOMContentLoaded', () => startMirror(false), { once: true });
  contextBridge.exposeInMainWorld('CounterLocal', {
    catalog: () => ipcRenderer.invoke('counter:catalog'),
    save: value => ipcRenderer.invoke('counter:save', value),
    print: key => ipcRenderer.invoke('counter:print', key),
    online: () => ipcRenderer.invoke('counter:online'),
    printers: () => ipcRenderer.invoke('counter:printers'),
    setPrinter: name => ipcRenderer.invoke('counter:set-printer', name),
    checkUpdate: () => ipcRenderer.invoke('counter:check-update'),
    printInvoice: data => ipcRenderer.invoke('counter:print-invoice', data),
    extras: () => ipcRenderer.invoke('counter:extras'),
    queueAdd: (kind, payload) => ipcRenderer.invoke('counter:queue-add', kind, payload),
    queueList: kind => ipcRenderer.invoke('counter:queue-list', kind),
    kitchen: () => ipcRenderer.invoke('counter:kitchen'),
    setKitchen: (key, state) => ipcRenderer.invoke('counter:kitchen-set', key, state),
    orders: () => ipcRenderer.invoke('counter:orders'),
    stats: () => ipcRenderer.invoke('counter:stats'),
    members: () => ipcRenderer.invoke('counter:members'),
    memberScreen: on => ipcRenderer.invoke('counter:member-screen', !!on),
    memberCheck: id => ipcRenderer.invoke('counter:member-check', id),
    secondScreen: () => ipcRenderer.invoke('screen:toggle'),
    onConnection: fn => ipcRenderer.on('counter:connection', (_e, up) => fn(!!up)),
  });
}
