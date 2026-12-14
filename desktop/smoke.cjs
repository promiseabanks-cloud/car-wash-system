const { app, BrowserWindow } = require('electron');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const assert = require('node:assert/strict');

app.whenReady().then(async () => {
  const window = new BrowserWindow({ show: false, useContentSize: true, width: 1600, height: 900,
    webPreferences: { sandbox: true, contextIsolation: true, nodeIntegration: false } });
  try {
    window.webContents.debugger.attach('1.3');
    await window.webContents.debugger.sendCommand('Emulation.setDeviceMetricsOverride', {
      width: 1600, height: 900, deviceScaleFactor: 1, mobile: false,
    });
    const fixture = `<!doctype html><meta charset="utf-8">
      <style>body{margin:0}.ui-main{margin-left:230px;padding:20px}.ui-main>*{max-width:900px}
      #cafe-form{display:grid;grid-template-columns:1fr 380px}.cafe-grid{display:grid}
      .cafe-cats{display:flex;flex-direction:column}</style>
      <body class="ui cafe-app"><main class="ui-main cx-main">
      <div id="cpwa">Install 1904 Cafe</div><div class="ui-installbar">Install 1904</div>
      <form id="cafe-form" data-cafe><div><div class="cafe-cats">
      <button class="ui-chip">All</button><button class="ui-chip">Coffee</button></div></div>
      <div>Checkout</div></form></main></body>`;
    await window.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(fixture));
    const before = await window.webContents.executeJavaScript("document.querySelector('#cafe-form').getBoundingClientRect().width");
    await window.webContents.insertCSS(readFileSync(join(__dirname, 'ui', 'desktop.css'), 'utf8'), { cssOrigin: 'user' });
    const after = await window.webContents.executeJavaScript(`({
      width: document.querySelector('#cafe-form').getBoundingClientRect().width,
      available: document.querySelector('main').clientWidth,
      prompts: [...document.querySelectorAll('#cpwa,.ui-installbar')].map(x => getComputedStyle(x).display),
      categoryDirection: getComputedStyle(document.querySelector('.cafe-cats')).flexDirection
    })`);
    assert.equal(before, 900);
    assert.ok(after.width > 1200 && after.width >= after.available - 65, JSON.stringify(after));
    assert.deepEqual(after.prompts, ['none', 'none']);
    assert.equal(after.categoryDirection, 'row');
    console.log('Desktop smoke checks passed:', JSON.stringify(after));
    app.exit(0);
  } catch (error) {
    console.error(error);
    app.exit(1);
  }
});
