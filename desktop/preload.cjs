const { contextBridge, ipcRenderer } = require('electron');

const online = 'https://admin.1904solutions.com/?tab=cafe';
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
    onConnection: fn => ipcRenderer.on('counter:connection', (_e, up) => fn(!!up)),
  });
}
