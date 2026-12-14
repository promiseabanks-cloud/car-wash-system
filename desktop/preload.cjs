const { contextBridge, ipcRenderer } = require('electron');

const online = 'https://admin.1904solutions.com/?tab=cafe';
if (location.href === online) {
  window.addEventListener('DOMContentLoaded', () => {
    setTimeout(async () => {
      try {
        const auth = JSON.parse(sessionStorage.getItem('oc19') ?? 'null');
        if (!auth || !document.querySelector('form[data-cafe]')) return;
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
    }, 700);
  });
} else if (location.protocol === 'file:' && location.pathname.endsWith('/ui/counter.html')) {
  contextBridge.exposeInMainWorld('CounterLocal', {
    catalog: () => ipcRenderer.invoke('counter:catalog'),
    save: value => ipcRenderer.invoke('counter:save', value),
    print: key => ipcRenderer.invoke('counter:print', key),
    online: () => ipcRenderer.invoke('counter:online'),
  });
}
