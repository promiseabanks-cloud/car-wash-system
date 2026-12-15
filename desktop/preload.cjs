const { contextBridge, ipcRenderer } = require('electron');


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
  // Quick "Second screen" button beside the "Customer screen" chip on the web Counter.
  const addQuick = () => {
    const chip = document.querySelector('[data-cafe-screen-chip]');
    if (!chip || chip.parentNode.querySelector('[data-desktop-second]')) return;
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'cafe-link'; b.dataset.desktopSecond = '';
    b.style.cssText = 'cursor:pointer;margin-left:6px;font:inherit';
    b.textContent = 'Second screen';
    b.onclick = () => { void ipcRenderer.invoke('screen:toggle'); };
    chip.after(b);
  };
  new MutationObserver(addQuick).observe(document.documentElement, { childList: true, subtree: true });
  addQuick();
}

const online = 'https://admin.1904solutions.com/?tab=cafe';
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
if (location.href === online) {
  window.addEventListener('DOMContentLoaded', () => startMirror(true), { once: true });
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
    secondScreen: () => ipcRenderer.invoke('screen:toggle'),
    onConnection: fn => ipcRenderer.on('counter:connection', (_e, up) => fn(!!up)),
  });
}
