const { app, BrowserWindow, Menu, dialog, ipcMain, safeStorage, session, net, shell, screen } = require('electron');
const customer = require('./screen.cjs');
const members = require('./members.cjs');
const path = require('node:path');
const { readFileSync, writeFileSync, appendFileSync, createWriteStream, unlinkSync } = require('node:fs');
const { spawn } = require('node:child_process');
const { createHash, randomBytes } = require('node:crypto');
const { Readable } = require('node:stream');
const { pipeline } = require('node:stream/promises');
const os = require('node:os');
const { pathToFileURL } = require('node:url');
const { METHODS, Ledger, orderFromCatalog, reconcile, reconcileQueue } = require('./ledger.cjs');

const origin = 'https://admin.1904solutions.com';
const counter = origin + '/?tab=cafe';
const local = path.join(__dirname, 'ui', 'counter.html');
const localUrl = pathToFileURL(local).href;
const printUrl = pathToFileURL(path.join(__dirname, 'ui', 'receipt.html')).href;
const partition = 'persist:1904-counter';
let autoOffline = false, down = 0, window, ledger, authorization, syncJob, printer = '', timing, cache, photoJob;
const desktopCSS = readFileSync(path.join(__dirname, 'ui', 'desktop.css'), 'utf8');

if (!app.requestSingleInstanceLock()) app.quit();
app.on('second-instance', () => window?.focus());

function owner(event, expected) {
  const url = event.senderFrame.url;
  if (event.sender !== window?.webContents || event.senderFrame !== event.sender.mainFrame || !(expected === counter ? customer.isCounterUrl(url, origin) : url === expected)) throw Error('This action is restricted to the Counter.');
}
function money(n) { return '₦' + n.toLocaleString('en-NG', { maximumFractionDigits: 2 }); }

async function request(mode, nonce, packet, param = 'oc19') {
  const response = await session.fromPartition(partition).fetch(origin + '/?' + param + '=' + mode, {
    method: 'POST', credentials: 'include', redirect: 'error', signal: AbortSignal.timeout(12000),
    headers: { 'X-OC19': nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(packet ?? {}),
  });
  let body = {};
  try { const j = await response.json(); if (j && typeof j === 'object') body = j; } catch { /* no JSON body */ }
  return { status: response.status, ...body };
}

async function capture(event, data) {
  owner(event, counter);
  if (!data || !Number.isSafeInteger(data.uid) || data.uid < 1 || !Number.isSafeInteger(data.end) ||
      data.end <= Date.now() || !/^[a-z0-9]{8,20}$/i.test(data.nonce) ||
      !Array.isArray(data.rates) || data.rates.length !== 2 || ![0,75].includes(data.rates[0]) || ![0,50].includes(data.rates[1]) ||
      typeof data.form !== 'string' || data.form.length > 600000) throw Error('Open the staff Counter to set up offline mode.');
  const remote = await request('load', data.nonce);
  if (remote.status !== 200 || !remote.menu || typeof remote.name !== 'string') throw Error('Sign in to the online Counter.');
  const clean = {};
  for (const [id, item] of Object.entries(remote.menu)) {
    if (/^[1-9]\d*$/.test(id) && Array.isArray(item) && typeof item[0] === 'string' &&
        Number.isSafeInteger(item[1]) && item[1] > 0) clean[id] = item.slice(0, 2);
  }
  if (!Object.keys(clean).length) throw Error('No priced items are available for offline sales.');
  owner(event, counter);
  const issued = Date.now();
  const staff = {};
  for (const [id, name] of Object.entries(remote.staff && typeof remote.staff === 'object' ? remote.staff : {})) {
    if (/^[\w-]{1,40}$/.test(id) && typeof name === 'string' && name.length <= 60) staff[id] = name;
  }
  let extras = null;
  try {
    const q = await request('load', data.nonce, null, 'oc19q');
    if (q.status === 200 && Array.isArray(q.cats)) {
      extras = { can_expense: !!q.can_expense, cats: q.cats.filter(c => typeof c === 'string').slice(0, 200),
        sides: q.sides && typeof q.sides === 'object' ? Object.fromEntries(Object.entries(q.sides).filter(([k, v]) => /^[a-z]{2,12}$/.test(k) && typeof v === 'string')) : {},
        stock_side: typeof q.stock_side === 'string' ? q.stock_side : '',
        stock: Array.isArray(q.stock) ? q.stock.filter(i => Array.isArray(i) && Number.isSafeInteger(i[0]) && typeof i[1] === 'string').slice(0, 800).map(i => [i[0], i[1], String(i[2] ?? '')]) : [] };
    }
  } catch { /* old server or offline: keep whatever was cached */ }
  if (!extras && cache?.uid === data.uid) extras = cache.extras ?? null;
  const fee = Number.isSafeInteger(remote.fee) && remote.fee >= 0 && remote.fee <= 100000 ? remote.fee : (cache?.uid === data.uid && Number.isSafeInteger(cache.fee) ? cache.fee : 700);
  const catalog = { uid: data.uid, name: remote.name, menu: clean, staff, extras, fee, rates: data.rates,
    issued, expires: Math.min(data.end, issued + 12 * 3600000), form: data.form, photos: {} };
  const photoUrls = Object.entries(data.photos ?? {}).slice(0, 150);
  const cached = cache;
  if (cached?.uid === data.uid) catalog.photos = cached.photos ?? {};
  cache = catalog;
  ledger.saveCatalog(catalog);
  authorization = { uid: data.uid, nonce: data.nonce, expires: data.end };
  void refreshMembers(true).then(sync);
  if (!photoJob) {
    photoJob = hydratePhotos(catalog, photoUrls).finally(() => { photoJob = null; });
  }
  return { saved: true, expires: catalog.expires };
}

async function hydratePhotos(catalog, photoUrls) {
  const missing = photoUrls.filter(([id,url]) => catalog.menu[id] && catalog.photos[id]?.url !== url);
  const download = async ([id, url]) => {
    const src = new URL(url);
    if (src.origin !== 'https://1904solutions.com' || !src.pathname.startsWith('/wp-content/uploads/')) return;
    const r = await fetch(src, { redirect: 'error', signal: AbortSignal.timeout(4000) });
    const type = r.headers.get('content-type');
    if (!r.ok || !['image/webp', 'image/png', 'image/jpeg'].includes(type)) return;
    const body = Buffer.from(await r.arrayBuffer());
    if (body.length <= 3000000) catalog.photos[id] = { url, data: 'data:' + type + ';base64,' + body.toString('base64') };
  };
  for (let offset = 0; offset < missing.length && cache === catalog; offset += 3) {
    await Promise.allSettled(missing.slice(offset, offset + 3).map(download));
  }
  if (cache === catalog && missing.length) ledger.saveCatalog(catalog);
}

async function sync() {
  if (syncJob || !authorization || authorization.expires <= Date.now()) return;
  const a = authorization;
  syncJob = reconcile(ledger, a.uid, packet => authorization === a ? request('save', a.nonce, packet) : { status: 403 })
    .then(async summary => {
      const sent = await reconcileQueue(ledger, a.uid, (kind, packet) => authorization === a ? request(kind, a.nonce, packet, 'oc19q') : { status: 403 });
      if (sent.includes('visit')) void refreshMembers(true);
      return summary;
    });
  try { return await syncJob; } finally { syncJob = null; }
}

// The member list and the pass for the code, kept for when the internet goes off. Asked for only right after someone
// used the website (a page opened, a member scanned), never on a timer: a timer would keep an empty counter signed in.
let memberJob = null, membersAt = 0;
function refreshMembers(now) {
  const a = authorization;
  if (!a || a.expires <= Date.now() || !now && Date.now() - membersAt < 60000) return Promise.resolve();
  membersAt = Date.now();
  if (!screenSaved.desk) saveScreen({ desk: members.newDesk(randomBytes(6)) });
  return memberJob ??= request('members', a.nonce, { desk: screenSaved.desk }, 'oc19q').then(r => {
    const pack = r.status === 200 && authorization === a ? members.cleanPack(r, screenSaved.desk) : null;
    if (pack) ledger.saveMembers(a.uid, pack);
  }).catch(() => { /* offline, or an older website: keep what is saved */ }).finally(() => { memberJob = null; });
}
function memberPack() {
  const c = catalogForOffline(), pack = ledger.members(c.uid);
  if (!pack) throw Error('Open the online Counter once to set up member check-in on this computer.');
  return { uid: c.uid, pack, events: ledger.queueList(c.uid, 'visit', 2000), now: Math.floor(Date.now() / 1000) + pack.skew };
}
// The code made on this computer, for when the website cannot make one.
function showOfflineMember(left = 120) {
  const { pack, now } = memberPack();
  return showMember({ qr: members.qrPath(pack.url + members.offlineKey(pack.desk, pack.secret, now * 1000)), left,
    note: 'Point your phone camera at the code. No internet on your phone? Tell the cashier your 1904 ID.' });
}
function memberLeft() { return screenMember && screenMember.until > Date.now() ? Math.ceil((screenMember.until - Date.now()) / 1000) : 0; }
function checkMember(id) {
  const { uid, pack, events, now } = memberPack();
  const { add, ...who } = members.check(pack, id, events, now);
  if (add) ledger.queueAdd(uid, 'visit', add);
  try {
    // Greet them on the customer screen, if it is on.
    if (screenWin && !screenWin.isDestroyed() && otherDisplay()) {
      if (!memberLeft() && !screenClean.lines.length) showOfflineMember(9);
      showMember({ hi: { ...who, n: String(now) + who.uid } });
    }
  } catch { /* the check-in is saved whatever the screen does */ }
  return who;
}

function esc(value) {
  return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
const printerFile = () => path.join(app.getPath('userData'), 'printer.json');
function loadPrinter() { try { printer = JSON.parse(readFileSync(printerFile(), 'utf8')).name || ''; } catch { printer = ''; } }
function savePrinter(name) { printer = name; try { writeFileSync(printerFile(), JSON.stringify({ name })); } catch {} }

// ---- In-app update: pulls the newest build from this repository's GitHub Releases ----
// The repository is private, so the app uses a read-only key the owner pastes once into "Set update key".
// The key is kept with Windows credential protection, never in the app files or in chat.
const updateRepo = 'promiseabanks-cloud/car-wash-system';
const keyFile = () => path.join(app.getPath('userData'), 'update-key.bin');
function loadKey() { try { return safeStorage.decryptString(readFileSync(keyFile())); } catch { return ''; } }
function newer(a, b) {
  const x = a.split('.').map(Number), y = b.split('.').map(Number);
  for (let i = 0; i < 3; i++) if ((x[i] || 0) !== (y[i] || 0)) return (x[i] || 0) > (y[i] || 0);
  return false;
}
function ghFetch(url, accept = 'application/vnd.github+json') {
  return net.fetch(url, { headers: { Authorization: 'Bearer ' + loadKey(), 'User-Agent': '1904-Desktop', Accept: accept, 'X-GitHub-Api-Version': '2022-11-28' }, signal: AbortSignal.timeout(30000) });
}
async function latestRelease() {
  const r = await ghFetch('https://api.github.com/repos/' + updateRepo + '/releases?per_page=20');
  if ([401, 403, 404].includes(r.status)) throw Error('GitHub did not accept the update key. Use Counter, then Set update key, and paste a new read-only key.');
  if (!r.ok) throw Error('Could not reach the update service (' + r.status + ').');
  let best = null;
  for (const rel of await r.json()) {
    const m = /^desktop-v(\d+\.\d+\.\d+)$/.exec(rel.tag_name ?? '');
    if (m && !rel.draft && (!best || newer(m[1], best.version))) best = { version: m[1], rel };
  }
  return best;
}
async function downloadInstaller(best) {
  const asset = best.rel.assets?.find(a => /^1904.Desktop.Setup.*\.exe$/i.test(a.name));
  const sha = /sha256:\s*([a-f0-9]{64})/i.exec(best.rel.body ?? '')?.[1];
  if (!asset || !sha) throw Error('That release has no installer or checksum.');
  const r = await net.fetch(asset.url, { headers: { Authorization: 'Bearer ' + loadKey(), 'User-Agent': '1904-Desktop', Accept: 'application/octet-stream' } });
  if (!r.ok || !r.body) throw Error('The download failed (' + r.status + ').');
  const file = path.join(os.tmpdir(), '1904-Desktop-Setup-' + best.version + '.exe');
  const hash = createHash('sha256');
  let got = 0;
  const total = Number(r.headers.get('content-length')) || asset.size || 0;
  const src = Readable.fromWeb(r.body);
  src.on('data', chunk => { hash.update(chunk); got += chunk.length; if (total) window?.setProgressBar(Math.min(1, got / total)); });
  try {
    await pipeline(src, createWriteStream(file));
    if (hash.digest('hex') !== sha.toLowerCase()) throw Error('The download did not match its checksum, so it was not installed.');
  } catch (error) { try { unlinkSync(file); } catch {} throw error; } finally { window?.setProgressBar(-1); }
  return file;
}
// No key set: read the public version note on the website and open the download page when it is newer.
async function checkPublicFeed(silent) {
  const r = await net.fetch(origin + '/wp-content/uploads/1904-desktop/latest.json', { cache: 'no-store', signal: AbortSignal.timeout(15000) });
  if (!r.ok) throw Error('Could not read the version note (' + r.status + ').');
  const feed = await r.json();
  const page = String(feed.page ?? '');
  if (!/^\d+\.\d+\.\d+$/.test(String(feed.version)) || !page.startsWith('https://github.com/' + updateRepo + '/releases/')) throw Error('The version note is not valid.');
  if (!newer(feed.version, app.getVersion())) {
    if (!silent) await dialog.showMessageBox(window, { type: 'info', message: 'You are up to date', detail: 'Version ' + app.getVersion() });
    return;
  }
  const { response } = await dialog.showMessageBox(window, { type: 'question', buttons: ['Open download page', 'Later'], defaultId: 0, cancelId: 1,
    message: 'Version ' + feed.version + ' is available', detail: 'You have ' + app.getVersion() + '. The download page opens in your browser. Download the installer there and run it. Sales saved on this PC stay safe.' + (feed.notes ? '\n\n' + String(feed.notes).slice(0, 400) : '') });
  if (response === 0) await shell.openExternal(page);
}
let updating = false;
async function checkForUpdates(silent) {
  if (updating) return;
  updating = true;
  try {
    if (!loadKey()) { await checkPublicFeed(silent); return; }
    const best = await latestRelease();
    if (!best || !newer(best.version, app.getVersion())) {
      if (!silent) await dialog.showMessageBox(window, { type: 'info', message: 'You are up to date', detail: 'Version ' + app.getVersion() });
      return;
    }
    const { response } = await dialog.showMessageBox(window, { type: 'question', buttons: ['Update now', 'Later'], defaultId: 0, cancelId: 1,
      message: 'Version ' + best.version + ' is available', detail: 'You have ' + app.getVersion() + '. The app will close, update itself and reopen. Sales saved on this PC stay safe and sync as usual.' });
    if (response !== 0) return;
    window.setTitle('1904 Desktop - downloading update…');
    const file = await downloadInstaller(best);
    spawn(file, ['/S', '--updated', '--force-run'], { detached: true, stdio: 'ignore' }).unref();
    app.quit();
  } catch (error) {
    if (!silent) dialog.showErrorBox('Update', error.message);
  } finally { updating = false; window?.setTitle('1904 Desktop'); }
}
let keyWindow;
function openKeyWindow() {
  if (keyWindow && !keyWindow.isDestroyed()) return keyWindow.focus();
  keyWindow = new BrowserWindow({ width: 520, height: 330, parent: window, modal: true, title: 'Set update key', autoHideMenuBar: true,
    webPreferences: { sandbox: true, contextIsolation: true, nodeIntegration: false, preload: path.join(__dirname, 'update-key-preload.cjs') } });
  void keyWindow.loadFile(path.join(__dirname, 'ui', 'update-key.html'));
}

async function pickPrinter() {
  const all = await window.webContents.getPrintersAsync();
  const chosen = printer && all.find(p => p.name === printer)?.name;
  const deviceName = chosen || all.find(p => /xp[- ]?80|xprinter|pos[- ]?80|receipt|thermal/i.test(p.name))?.name || all.find(p => p.isDefault)?.name || all[0]?.name;
  if (!deviceName) throw Error('Windows has no printer installed. Install the receipt printer driver, then try again.');
  return deviceName;
}
// Options from the print window, checked here because they come from a web page.
function printOptions(req) {
  // Default ("Printer default" paper): the printer's own saved Windows paper size, like Chrome. Only what the person changed in the print window is added.
  const o = { margins: { marginType: req.margins === 'default' ? 'default' : 'none' } };
  if (req.landscape) o.landscape = true;
  if (req.color === false) o.color = false;
  const scale = Number(req.scale);
  if (Number.isFinite(scale) && scale >= 25 && scale <= 200 && scale !== 100) o.scaleFactor = Math.round(scale);
  if (req.paper === 'A4' || req.paper === 'A5') o.pageSize = req.paper;
  else if (req.paper === 'r80' || req.paper === 'r58') o.roll = req.paper === 'r58' ? 58 : 80;
  return o;
}
async function printHtml(html, deviceName, opts = {}, dialogMode = false) {
  const printing = new BrowserWindow({ show: false, webPreferences: { sandbox: true, contextIsolation: true } });
  try {
    await printing.loadURL(printUrl);
    await printing.webContents.executeJavaScript('document.querySelector("main").innerHTML = ' + JSON.stringify(html));
    await new Promise(r => setTimeout(r, 300));
    const { roll, ...rest } = opts; opts = rest;
    if (!dialogMode && !opts.pageSize && !roll) {
      // Without this Electron prints silently on A4, which came out blank or as a thin sideways strip on the receipt printer.
      opts.usePrinterDefaultPageSize = true;
    } else if (!dialogMode && !opts.pageSize) {
      // A receipt is a narrow roll: tell Windows the exact width and the real height of this receipt, upright. Only used when the person picks a roll size under More settings.
      if (roll === 58) await printing.webContents.executeJavaScript('document.body.style.width="50mm"');
      const px = Number(await printing.webContents.executeJavaScript('document.documentElement.scrollHeight'));
      const height = Math.min(1200000, Math.max(60000, Math.ceil((Number.isFinite(px) ? px : 400) * 264.6) + 12000));
      opts.pageSize = { width: roll * 1000, height };
    }
    await new Promise((resolve, reject) => {
      const t = dialogMode ? 0 : setTimeout(() => reject(Error('The printer "' + deviceName + '" did not answer. Check it is on and not paused in Windows.')), 20000);
      printing.webContents.print(dialogMode ? { silent: false, printBackground: false } : { printBackground: false, margins: { marginType: 'none' }, ...opts, silent: true, deviceName },
        (ok, reason) => { clearTimeout(t); ok ? resolve() : reject(Error((reason || 'Windows could not queue this copy') + ' (' + deviceName + ')')); });
    });
  } finally { if (!printing.isDestroyed()) printing.close(); }
}

// One print window for every receipt, invoice and website print: pick the printer, see the preview, print or save as PDF.
let printDialog = null;
async function chooseAndPrint(title, copies) {
  if (printDialog && !printDialog.isDestroyed()) { printDialog.focus(); throw Error('A print window is already open.'); }
  const printers = (await window.webContents.getPrintersAsync()).map(p => ({ name: p.name, isDefault: !!p.isDefault }));
  const selected = (printer && printers.find(p => p.name === printer)?.name) || printers.find(p => p.isDefault)?.name || '';
  return await new Promise((resolve, reject) => {
    const win = new BrowserWindow({ width: 880, height: 700, parent: window, modal: true, title: 'Print', autoHideMenuBar: true, minimizable: false,
      webPreferences: { sandbox: true, contextIsolation: true, nodeIntegration: false, preload: path.join(__dirname, 'print-preload.cjs') } });
    printDialog = win;
    let done = false;
    const finish = (error, value) => {
      if (done) return; done = true;
      ipcMain.removeHandler('printdlg:init'); ipcMain.removeHandler('printdlg:submit'); ipcMain.removeHandler('printdlg:cancel');
      if (!win.isDestroyed()) win.destroy();
      printDialog = null;
      error ? reject(error) : resolve(value);
    };
    const mine = event => event.sender === win.webContents;
    ipcMain.handle('printdlg:init', event => { if (!mine(event)) throw Error('Restricted.'); return { title, printers, selected, copies: copies.map(c => ({ label: c.label, html: c.html, css: c.css || '' })) }; });
    ipcMain.handle('printdlg:cancel', event => { if (mine(event)) finish(Error('Printing cancelled.')); });
    ipcMain.handle('printdlg:submit', async (event, req) => {
      if (!mine(event)) throw Error('Restricted.');
      let sheets = Array.isArray(req?.sheets) ? req.sheets.filter(i => Number.isInteger(i) && copies[i]).slice(0, 60) : [];
      if (Array.isArray(req?.ranges)) {
        const keep = new Set();
        for (const r of req.ranges.slice(0, 20)) for (let n = Number(r[0]); n <= Number(r[1]) && n <= 60; n++) if (n >= 1) keep.add(n - 1);
        sheets = sheets.filter((_, n) => keep.has(n));
      }
      if (!sheets.length) return { error: 'Nothing to print. Check the pages and the ticked items.' };
      const part = i => '<style>' + (copies[i].css || '').replace(/<\/style/gi, '') + '</style>' + copies[i].html;
      const opts = printOptions(req);
      try {
        if (req.action === 'pdf') {
          const save = await dialog.showSaveDialog(win, { title: 'Save as PDF', defaultPath: path.join(app.getPath('documents'), '1904-' + new Date().toISOString().slice(0, 10) + '.pdf'), filters: [{ name: 'PDF', extensions: ['pdf'] }] });
          if (save.canceled || !save.filePath) return { error: 'Not saved.' };
          const holder = new BrowserWindow({ show: false, webPreferences: { sandbox: true, contextIsolation: true } });
          try {
            await holder.loadURL(printUrl);
            await holder.webContents.executeJavaScript('document.querySelector("main").innerHTML = ' + JSON.stringify(sheets.map(part).join('<div style="break-after:page;display:block"></div>')));
            const pdf = { pageSize: typeof opts.pageSize === 'string' ? opts.pageSize : 'A4', landscape: opts.landscape, printBackground: false, margins: opts.margins.marginType === 'default' ? undefined : { top: 0, bottom: 0, left: 0, right: 0 } };
            if (opts.scaleFactor) pdf.scale = opts.scaleFactor / 100;
            writeFileSync(save.filePath, await holder.webContents.printToPDF(pdf));
          } finally { if (!holder.isDestroyed()) holder.close(); }
          return finish(null, { pdf: save.filePath });
        }
        const names = (await window.webContents.getPrintersAsync()).map(p => p.name);
        if (req.action === 'print' && (typeof req.device !== 'string' || !names.includes(req.device))) return { error: 'That printer is not available. Choose another.' };
        const device = typeof req.device === 'string' && names.includes(req.device) ? req.device : undefined;
        if (device) savePrinter(device);
        if (req.action === 'system') {
          // Only when the person asks for it: Windows' own dialog, one job, copies on separate pages.
          win.hide();
          try { await printHtml(sheets.map(part).join('<div style="break-after:page;page-break-after:always;height:0;display:block"></div>'), device, {}, true); } catch (e) { if (!win.isDestroyed()) win.show(); throw e; }
        } else {
          // Normal print: no Windows dialog. Every copy is its own print job to the chosen printer, so the printer cuts between them.
          for (const [n, i] of sheets.entries()) {
            if (n) await new Promise(r => setTimeout(r, 700));
            await printHtml(part(i), device, opts, false);
          }
        }
        return finish(null, { printed: device || 'system dialog' });
      } catch (error) { return { error: String(error.message || error) }; }
    });
    win.on('closed', () => finish(Error('Printing cancelled.')));
    void win.loadFile(path.join(__dirname, 'ui', 'print.html'));
  });
}
const fmtDate = at => new Intl.DateTimeFormat('en-NG', { timeZone: 'Africa/Lagos', dateStyle: 'medium', timeStyle: 'short' }).format(at);
async function print(order) {
  const copies = [];
  for (const label of ['Customer copy', 'Cashier copy']) {
    const taxRows = [[order.rates[0], 'VAT', order.money.vat], [order.rates[1], 'Consumption tax', order.money.consumption], [order.money.rounding, 'Rounding', order.money.rounding]];
    const rows = [...order.lines.map(x => [x.quantity + ' × ' + x.name + (order.packet.take?.[x.id] ? ' (' + order.packet.take[x.id] + ' takeout)' : ''), money(x.price * x.quantity)]),
      ...taxRows.filter(([active]) => active).map(([, name, amount]) => [name, money(amount / 100)]),
      ...(order.money.fee ? [['Takeout pack fee', money(order.money.fee)]] : [])];
    const html = '<h2>1904 CAFE</h2><p>' + label + '</p><p>Offline ref ' + esc(order.key.slice(-10)) + '<br>' + fmtDate(order.packet.at * 1000) +
      '<br>Cashier ' + esc(order.by) + (order.name ? '<br>' + esc(order.name) : '') + (order.packet.served ? '<br>Waiter ' + esc(order.packet.served) : '') + '</p><hr>' +
      rows.map(([name, value]) => '<div><span>' + esc(name) + '</span><span>' + esc(value) + '</span></div>').join('') +
      '<hr><b>' + (METHODS[order.method] || 'Cash') + ' · ' + money(order.money.total) + '</b>';
    copies.push({ label, html });
  }
  await chooseAndPrint('Print receipt', copies);
}
async function printInvoice(data) {
  const text = (v, n) => String(v ?? '').slice(0, n);
  if (!data || !Array.isArray(data.lines) || !data.lines.length || data.lines.length > 120) throw Error('Nothing to print.');
  const rows = data.lines.map(l => [Number.isInteger(l.qty) ? l.qty : 1, text(l.name, 80), text(l.sum, 20), Number.isInteger(l.out) ? l.out : 0])
    .map(([q, n, s, o]) => '<div><span>' + q + ' × ' + esc(n) + (o ? ' (' + o + ' takeout)' : '') + '</span><span>' + esc(s) + '</span></div>').join('') +
    (Number.isSafeInteger(data.fee) && data.fee > 0 && data.fee <= 100000 ? '<div><span>Takeout pack fee</span><span>' + money(data.fee) + '</span></div>' : '');
  const html = '<h2>1904 CAFE</h2><p>30A Iju Rd, Ifako-Ijaiye, Lagos</p><p><b>INVOICE</b><br>' + esc(text(data.ref, 30)) + '<br>' + fmtDate(Date.now()) +
    (data.name ? '<br>' + esc(text(data.name, 28)) : '') + '</p><hr>' + rows + '<hr><div><b>Total due</b><b>' + esc(text(data.total, 20)) +
    '</b></div>' + (Array.isArray(data.bank) && data.bank.length ? '<hr><p><b>Account to pay to</b>' + data.bank.slice(0, 4).map(l => '<br>' + esc(text(l, 40))).join('') + '</p>' : '') + '<p>Payment not yet received.<br>This is not a receipt.</p>';
  await chooseAndPrint('Print invoice', [{ label: 'Invoice', html }]);
}
// An online page that loses the internet leaves every click waiting on the network, so the
// window looks frozen. Probe a static file (never PHP, so it puts no load on the database)  and move to the local Counter as soon as it is unreachable.
async function probe() {
  try {
    await net.fetch(origin + '/wp-includes/images/blank.gif', { method: 'HEAD', cache: 'no-store', redirect: 'manual', signal: AbortSignal.timeout(4000) });
    return true;
  } catch { return false; }
}
async function watchConnection() {
  const up = await probe();
  if (!window || window.isDestroyed()) return;
  const onlinePage = window.webContents.getURL().startsWith(origin + '/');
  if (!up) {
    down++;
    if (down >= 2 && onlinePage) { autoOffline = true; void window.loadFile(local); }
  } else {
    down = 0;
    if (!onlinePage && window.webContents.getURL().startsWith('file:')) window.webContents.send('counter:connection', true);
    else autoOffline = false;
  }
}

// ---- Customer screen (second display) ----
let screenWin = null, screenClean = { menu: [], lines: [], total: 0, name: '', at: 0 }, screenThanks = null, thanksTimer = null, screenWanted = false;
let screenMember = null, memberTimer = null;
function pushScreen() {
  if (!screenWin || screenWin.isDestroyed()) return;
  screenWin.webContents.send('screen:view', customer.viewOf(screenClean, screenThanks, Date.now(), screenMember));
}
// The menu slides are remembered, so they run from the moment the app opens, on every page and without internet.
const screenFile = () => path.join(app.getPath('userData'), 'screen.json');
let screenSaved = { menu: [], promos: [], code: '', wanted: false }, saveTimer = null;
function loadScreen() {
  try { screenSaved = { ...screenSaved, ...JSON.parse(readFileSync(screenFile(), 'utf8')) }; } catch { /* first run */ }
  screenWanted = !!screenSaved.wanted;
  useMenu(screenSaved.menu, screenSaved.promos);
}
function saveScreen(change) {
  Object.assign(screenSaved, change);
  clearTimeout(saveTimer);
  saveTimer = setTimeout(() => { try { writeFileSync(screenFile(), JSON.stringify(screenSaved)); } catch { /* slides then wait for the Counter */ } }, 500);
}
function useMenu(menu, promos) {
  // The feed names items without their number. The Counter's saved menu knows it, and with it the photo kept on this PC.
  const ids = new Map(Object.entries(cache?.menu ?? {}).map(([id, i]) => [i?.[0], id]));
  let n = 9000000;
  const list = (Array.isArray(menu) ? menu : []).map(g => ({ cat: g?.cat, items: (Array.isArray(g?.items) ? g.items : []).map(i => ({ ...i, id: ids.get(i?.name) ?? String(n++) })) }));
  const clean = customer.cleanState({ menu: list }, cache?.photos ?? {}).menu;
  if (clean.length) screenClean.menu = clean;
  screenClean.promos = customer.promosOf(promos);
}
// The public customer screen feed: the current menu, sold-out items and messages. No customer or sales data is in it.
async function refreshMenu() {
  try {
    const api = origin + '/wp-json/c1904/v1/cafe-screen/';
    const ask = async (url, opt) => { const r = await net.fetch(url, { cache: 'no-store', signal: AbortSignal.timeout(12000), ...opt }); if (!r.ok) throw Error('HTTP ' + r.status); return r.json(); };
    for (let go = 0; go < 2; go++) {
      if (!screenSaved.code) {
        const r = await ask(api + 'register', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        if (!/^[A-Z0-9]{4,10}$/.test(String(r.code))) return;
        saveScreen({ code: r.code });
      }
      const s = await ask(api + 'state?code=' + screenSaved.code);
      if (!s.known) { saveScreen({ code: '' }); continue; }
      if (Array.isArray(s.menu) && s.menu.length) { saveScreen({ menu: s.menu, promos: s.promos ?? [] }); useMenu(s.menu, s.promos); pushScreen(); }
      return;
    }
  } catch { /* offline: the saved slides keep running */ }
}
function otherDisplay() {
  if (!window || window.isDestroyed()) return null;
  const here = screen.getDisplayMatching(window.getBounds());
  return screen.getAllDisplays().find(d => d.id !== here.id) ?? null;
}
function placeScreen() {
  if (!screenWin || screenWin.isDestroyed()) return;
  const other = otherDisplay();
  if (other) { screenWin.setFullScreen(false); screenWin.setBounds(other.bounds); screenWin.setFullScreen(true); }
  else { screenWin.setFullScreen(false); screenWin.setSize(960, 540); screenWin.center(); }
}
function toggleScreen(force) {
  if (screenWin && !screenWin.isDestroyed()) {
    if (force === true) return 'open';
    screenWanted = false; saveScreen({ wanted: false }); screenWin.close(); return 'closed';
  }
  screenWanted = true; saveScreen({ wanted: true });
  const other = otherDisplay();
  screenWin = new BrowserWindow({ width: 960, height: 540, title: '1904 Cafe', backgroundColor: '#073e35', autoHideMenuBar: true,
    show: false, frame: !other, ...(other ? { x: other.bounds.x, y: other.bounds.y } : {}),
    webPreferences: { preload: path.join(__dirname, 'customer-preload.cjs'), sandbox: true, contextIsolation: true, nodeIntegration: false } });
  screenWin.removeMenu();
  screenWin.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  screenWin.webContents.on('will-navigate', e => e.preventDefault());
  screenWin.once('ready-to-show', () => { placeScreen(); screenWin.show(); });
  screenWin.on('closed', () => { screenWin = null; });
  void screenWin.loadFile(path.join(__dirname, 'ui', 'customer.html'));
  return other ? 'second' : 'single';
}
// The member code, or null to take it away. It only ever goes on a second display, never on the cashier's own.
function showMember(raw) {
  clearTimeout(memberTimer);
  if (raw === null) { screenMember = null; pushScreen(); return 'off'; }
  if (!otherDisplay()) { screenMember = null; pushScreen(); return 'none'; }
  const now = Date.now();
  if (raw?.qr) {
    const next = customer.cleanMember(raw, now);
    if (!next) throw Error('The member code could not be shown.');
    if (screenMember && screenMember.hiUntil > now) { next.hi = screenMember.hi; next.hiUntil = screenMember.hiUntil; }
    screenMember = next;
    toggleScreen(true);
    if (screen.getDisplayMatching(screenWin.getBounds()).id === screen.getDisplayMatching(window.getBounds()).id) placeScreen();
  } else if (screenMember) {
    const hi = customer.cleanHi(raw?.hi);
    if (Number.isFinite(raw?.left)) screenMember.until = now + Math.min(Math.max(0, raw.left), 600) * 1000;
    if (hi && hi.n !== screenMember.hi?.n) { screenMember.hi = hi; screenMember.hiUntil = now + 9000; void refreshMembers(true); }
  }
  const tidy = () => {
    pushScreen();
    if (!screenMember) return;
    const next = [screenMember.hiUntil, screenMember.until].filter(t => t > Date.now());
    if (next.length) memberTimer = setTimeout(tidy, Math.min(...next) - Date.now() + 50); else screenMember = null;
  };
  tidy();
  return 'second';
}
function sendThanks(lines, total, name, method, no) {
  clearTimeout(thanksTimer);
  screenThanks = { data: customer.thanksOf(lines, total, name, method, no), at: Date.now(), until: Date.now() + 9000 };
  pushScreen();
  thanksTimer = setTimeout(() => { screenThanks = null; pushScreen(); }, 9100);
}
function onCounterPage(event) {
  const f = event.senderFrame;
  return event.sender === window?.webContents && f === event.sender.mainFrame && (customer.isCounterUrl(f.url, origin) || f.url === localUrl);
}
function catalogForOffline() {
  const c = cache;
  if (!c || Date.now() < c.issued || Date.now() >= c.expires) throw Error('Open the online Counter to renew offline access.');
  return c;
}
app.whenReady().then(() => {
  if (!safeStorage.isEncryptionAvailable()) throw Error('Windows credential protection is unavailable.');
  ledger = new Ledger(path.join(app.getPath('userData'), 'counter.sqlite'), {
    seal: value => safeStorage.encryptString(JSON.stringify(value)),
    open: value => JSON.parse(safeStorage.decryptString(Buffer.from(value))),
  });
  cache = ledger.catalog();
  loadPrinter();
  loadScreen();
  ipcMain.handle('counter:capture', capture);
  ipcMain.handle('counter:refresh-needed', (event, uid, nonce) => {
    owner(event, counter);
    return !authorization || authorization.uid !== uid || authorization.nonce !== nonce ||
      cache?.uid !== uid || Date.now() - cache.issued > 10 * 60 * 1000;
  });
  ipcMain.on('counter:timing', (event, entry) => {
    if (event.sender !== window?.webContents || event.senderFrame !== event.sender.mainFrame ||
        !event.senderFrame.url.startsWith(origin + '/')) return;
    if (entry && [entry.server, entry.ready].every(n => Number.isFinite(n) && n >= 0)) timing = entry;
  });
  ipcMain.on('screen:state', (event, raw) => {
    if (!onCounterPage(event)) return;
    const before = screenClean;
    screenClean = { ...customer.cleanState(raw, cache?.photos ?? {}), promos: before.promos, at: before.at };
    if (JSON.stringify(screenClean.lines) !== JSON.stringify(before.lines)) screenClean.at = Date.now();
    if (!screenClean.menu.length) screenClean.menu = before.menu;
    if (screenThanks && screenClean.lines.length) { screenThanks = null; clearTimeout(thanksTimer); }
    pushScreen();
  });
  ipcMain.on('screen:thanks', (event, raw) => {
    const receipt = event.sender === window?.webContents && event.senderFrame === event.sender.mainFrame && event.senderFrame.url.startsWith(origin + '/?tab=cafe_receipt&');
    if (!onCounterPage(event) && !receipt || !raw || typeof raw !== 'object') return;
    if (receipt) screenClean = { ...screenClean, lines: [], total: 0, name: '' }; // The sale is done: no order to go back to.
    const c = customer.cleanState({ menu: [], lines: raw.lines, total: raw.total, name: raw.name });
    if (c.lines.length) sendThanks(c.lines, c.total, c.name, raw.method, raw.no);
  });
  ipcMain.on('screen:ready', event => { if (event.sender === screenWin?.webContents) pushScreen(); });
  ipcMain.handle('screen:toggle', event => { if (event.sender !== window?.webContents || !event.senderFrame.url.startsWith(origin + '/') && !onCounterPage(event)) throw Error('This action is restricted to the Counter.'); return toggleScreen(); });
  ipcMain.handle('screen:member', (event, raw) => {
    if (event.sender !== window?.webContents || event.senderFrame !== event.sender.mainFrame || !event.senderFrame.url.startsWith(origin + '/')) throw Error('This action is restricted to the Counter.');
    if (raw === 'offline') return showOfflineMember();
    if (raw === 'left') return memberLeft();
    return showMember(raw ?? null);
  });
  // Members on the offline Counter.
  ipcMain.handle('counter:member-screen', (event, on) => { owner(event, localUrl); return on ? showOfflineMember() : showMember(null); });
  ipcMain.handle('counter:member-check', (event, id) => { owner(event, localUrl); return checkMember(String(id).slice(0, 20)); });
  ipcMain.handle('counter:members', event => {
    owner(event, localUrl);
    const c = catalogForOffline();
    if (!ledger.members(c.uid)) return null;
    const { pack, events, now } = memberPack();
    return { left: memberLeft(), today: members.todayList(pack, events, now), active: pack.list.filter(m => m.end >= members.dayOf(now)).length,
      review: events.filter(e => e.status === 'review').map(e => ({ at: e.data.at, want: e.data.want, first: pack.list.find(m => m.uid === e.data.uid)?.first ?? 'Member', message: e.message })) };
  });
  screen.on('display-added', () => { if (screenWanted) placeScreen(); });
  screen.on('display-removed', () => { if (!otherDisplay()) showMember(null); if (screenWanted) placeScreen(); });
  ipcMain.handle('counter:catalog', event => { owner(event, localUrl); const c = catalogForOffline(); return { ...c, ...ledger.summary(c.uid), last: ledger.latest(c.uid) }; });
  ipcMain.handle('counter:save', (event, { intent, cart, name, quote, method, take, waiter }) => {
    owner(event, localUrl); const c = catalogForOffline();
    const order = ledger.saveSale(intent, c.uid, orderFromCatalog(c, cart, name, Date.now(), method, take, typeof waiter === 'string' ? waiter : ''), quote);
    try {
      const lines = Object.entries(order.packet.cart).map(([id, qty]) => ({ name: c.menu[id]?.[0], qty, line: (c.menu[id]?.[1] ?? 0) * qty })).filter(l => l.name);
      sendThanks(lines, order.money.total, order.name, order.method, String(order.key).slice(-6).toUpperCase());
    } catch { /* the customer screen never blocks a sale */ }
    return order;
  });
  ipcMain.handle('counter:print', async (event, key) => {
    owner(event, localUrl); const c = catalogForOffline(); const order = ledger.receipt(c.uid, key);
    if (!order) throw Error('Receipt unavailable.');
    try { await print(order); }
    catch (error) { try { appendFileSync(path.join(app.getPath('userData'), 'print.log'), new Date().toISOString() + ' ' + error.message + '\n'); } catch {} throw error; }
  });
  ipcMain.handle('counter:print-invoice', async (event, data) => { owner(event, localUrl); await printInvoice(data); });
  const fromSite = event => {
    if (event.sender !== window?.webContents || event.senderFrame !== event.sender.mainFrame || !event.senderFrame.url.startsWith(origin + '/')) throw Error('This action is restricted to the Counter.');
  };
  ipcMain.handle('online:print-invoice', async (event, data) => { fromSite(event); await printInvoice(data); });
  ipcMain.handle('online:print-receipt', async (event, payload) => {
    fromSite(event);
    const css = String(payload?.css ?? '').slice(0, 20000).replace(/<\/style/gi, ''), html = String(payload?.html ?? '').slice(0, 200000);
    if (!html) throw Error('Nothing to print.');
    // A sale prints twice: one receipt for the customer, one for the cashier, each its own print job so the printer cuts between them.
    if (/TEST ONLY/.test(html)) return await chooseAndPrint('Print test receipt', [{ label: 'Test receipt', html, css }]);
    const labelled = /<span class="copy-label"[^>]*>[^<]*<\/span>/;
    if (labelled.test(html)) {
      // The website already writes CUSTOMER COPY / CASHIER'S COPY on the receipt. "Customer only" and "Cashier only" print just that one.
      if (!payload.pair) return await chooseAndPrint('Print receipt', [{ label: /CASHIER/i.test(html.match(labelled)[0]) ? 'Cashier copy' : 'Customer copy', html, css }]);
      const relabel = text => html.replace(labelled, m => m.replace(/>[^<]*</, '>' + text + '<'));
      return await chooseAndPrint('Print receipt', [{ label: 'Customer copy', html: relabel('CUSTOMER COPY'), css }, { label: 'Cashier copy', html: relabel("CASHIER'S COPY"), css }]);
    }
    const tag = label => '<p style="text-align:center;font:bold 12px Consolas,monospace;margin:1mm 0">' + label.toUpperCase() + '</p>';
    await chooseAndPrint('Print receipt', ['Customer copy', 'Cashier copy'].map(label => ({ label, html: tag(label) + html, css })));
  });
  ipcMain.handle('counter:printers', async event => {
    owner(event, localUrl);
    return { current: printer, list: (await window.webContents.getPrintersAsync()).map(p => p.name) };
  });
  ipcMain.handle('counter:set-printer', (event, name) => { owner(event, localUrl); if (typeof name !== 'string') throw Error('Invalid printer.'); savePrinter(name); });
  ipcMain.handle('counter:stats', event => {
    owner(event, localUrl); const c = catalogForOffline(); const list = ledger.today(c.uid);
    return { list, count: list.length, total: list.reduce((n, o) => n + o.total, 0),
      unsynced: list.filter(o => o.status === 'unsynced').length, review: list.filter(o => o.status === 'review').length };
  });
  ipcMain.handle('counter:orders', event => { owner(event, localUrl); const c = catalogForOffline(); return ledger.recent(c.uid); });
  ipcMain.handle('counter:kitchen', event => { owner(event, localUrl); return ledger.kitchen(catalogForOffline().uid); });
  ipcMain.handle('counter:kitchen-set', (event, key, state) => { owner(event, localUrl); ledger.setKitchen(catalogForOffline().uid, String(key), String(state)); });
  ipcMain.handle('counter:extras', event => { owner(event, localUrl); const c = catalogForOffline(); return c.extras ?? { can_expense: false, cats: [], sides: {}, stock_side: '', stock: [] }; });
  ipcMain.handle('counter:queue-add', (event, kind, payload) => {
    owner(event, localUrl); const c = catalogForOffline(); const x = c.extras;
    if (!x || !payload || typeof payload !== 'object') throw Error('Open the online Counter once to set up expenses and stock.');
    if (kind === 'expense') {
      const p = payload.post ?? {}, f = payload.file ?? {};
      if (!x.can_expense) throw Error('This account cannot add expenses.');
      if (typeof p.category !== 'string' || !p.category.trim()) throw Error('Pick a category.');
      if (!(Number(String(p.amount).replaceAll(',', '')) > 0)) throw Error('Enter the amount spent.');
      if (!Object.hasOwn(x.sides, p.unit)) throw Error('Pick Car Wash, Cafe or Both.');
      if (!/^\d{4}-\d{2}-\d{2}$/.test(String(p.spent_on))) throw Error('Pick the date.');
      if (typeof f.b64 !== 'string' || !f.b64 || f.b64.length > 11000000 || typeof f.name !== 'string') throw Error('Add a proof photo (up to 8 MB).');
      const post = {}; for (const k of ['category', 'category_other', 'item', 'quantity', 'litres', 'amount', 'spent_on', 'note', 'unit']) post[k] = String(p[k] ?? '').slice(0, 300);
      return ledger.queueAdd(c.uid, 'expense', { post, file: { name: f.name.slice(0, 120), b64: f.b64 } });
    }
    if (kind === 'stock') {
      if (!x.stock_side) throw Error('This account does not count stock.');
      const known = new Set(x.stock.map(i => i[0]));
      const counts = (Array.isArray(payload.counts) ? payload.counts : []).slice(0, 500);
      if (!counts.length || counts.some(i => !known.has(i.item_id) || !Number.isFinite(i.qty) || i.qty < 0 || i.qty > 1000000)) throw Error('Enter a valid quantity for at least one item.');
      return ledger.queueAdd(c.uid, 'stock', { counts: counts.map(i => ({ item_id: i.item_id, qty: i.qty })) });
    }
    throw Error('Unknown entry.');
  });
  ipcMain.handle('counter:queue-list', (event, kind) => { owner(event, localUrl); return ledger.queueList(catalogForOffline().uid, kind === 'stock' ? 'stock' : 'expense'); });
  ipcMain.handle('counter:check-update', event => { owner(event, localUrl); void checkForUpdates(false); });
  ipcMain.handle('update:save-key', async (event, key) => {
    if (!keyWindow || event.sender !== keyWindow.webContents) throw Error('Not allowed.');
    if (typeof key !== 'string' || !/^[\w-]{20,255}$/.test(key.trim())) throw Error('That does not look like a GitHub key.');
    if (!safeStorage.isEncryptionAvailable()) throw Error('Windows credential protection is unavailable.');
    writeFileSync(keyFile(), safeStorage.encryptString(key.trim()));
    keyWindow.close();
    void checkForUpdates(false);
  });
  ipcMain.handle('counter:online', event => { owner(event, localUrl); void window.loadURL(counter); });
  const staffSession = session.fromPartition(partition);
  staffSession.setPermissionRequestHandler((_wc, _permission, cb) => cb(false));
  staffSession.setPermissionCheckHandler(() => false);
  window = new BrowserWindow({ width: 1320, height: 900, minWidth: 850, title: '1904 Desktop',
    webPreferences: { partition, preload: path.join(__dirname, 'preload.cjs'), sandbox: true, contextIsolation: true, nodeIntegration: false } });
  window.maximize();
  window.webContents.on('dom-ready', () => {
    if (window.webContents.getURL().startsWith(origin + '/')) void window.webContents.insertCSS(desktopCSS, { cssOrigin: 'user' }).catch(() => {});
  });
  window.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  window.webContents.on('will-navigate', (e, url) => { if (new URL(url).origin !== origin) e.preventDefault(); });
  window.webContents.on('will-redirect', (e, url) => { if (new URL(url).origin !== origin) e.preventDefault(); });
  window.webContents.on('did-fail-load', (_e, code, _description, url, isMainFrame) => {
    if (isMainFrame && code !== -3 && url.startsWith(origin + '/')) void window.loadFile(local);
  });
  window.webContents.on('did-navigate', (_e, url) => {
    // Back on the website: send what was saved without internet right away, then bring the member list up to date.
    if (url.startsWith(origin + '/')) { void sync(); setTimeout(() => { void refreshMembers(); }, 4000); }
    if (/\/wp-login\.php/.test(url)) { authorization = null; cache = null; ledger.clearCatalog(); }
  });
  const printerMenu = { label: 'Receipt printer', submenu: [{ label: 'Auto · Xprinter', click() { savePrinter(''); } }] };
  Menu.setApplicationMenu(Menu.buildFromTemplate([{ label: 'Counter', submenu: [
    { label: 'Full screen', accelerator: 'F11', click: () => window.setFullScreen(!window.isFullScreen()) },
    { label: 'Load timing', click: () => dialog.showMessageBox(window, { title: '1904 Desktop load timing',
      message: timing ? `Time to first response: ${Math.round(timing.server)} ms · Page ready: ${Math.round(timing.ready)} ms` : 'Open a 1904 screen online to measure load time.',
      detail: 'The first number includes the network and server. Page ready also includes browser rendering and scripts.' }) },
    { label: 'Check for updates', click: () => { void checkForUpdates(false); } },
    { label: 'Set update key', click: () => openKeyWindow() },
    { label: 'Customer screen (second display)', accelerator: 'Ctrl+Shift+S', click: () => toggleScreen() },
    { label: 'Online Counter', click: () => window.loadURL(counter) },
    { label: 'Open offline cash Counter', click: () => window.loadFile(local) },
    { label: 'Sync pending cash sales', click: () => window.loadURL(counter) },
    { label: 'Select receipt printer', click: async () => {
      const printers = await window.webContents.getPrintersAsync();
      const menu = Menu.buildFromTemplate([ ...printerMenu.submenu, ...printers.map(p => ({ label: p.displayName || p.name, click() { savePrinter(p.name); } })) ]);
      menu.popup({ window });
    } },
    { label: 'Lock offline access', click: () => { authorization = null; cache = null; ledger.clearCatalog(); void window.loadFile(local); } },
  ] }]));
  window.on('closed', () => { if (screenWin && !screenWin.isDestroyed()) screenWin.close(); });
  void window.loadURL(counter);
  if (screenWanted && otherDisplay()) toggleScreen(true); // It was on when the app was last used.
  setTimeout(() => { void refreshMenu(); }, 3000).unref();
  setInterval(() => { void refreshMenu(); }, 10 * 60 * 1000).unref();
  setInterval(() => { void watchConnection(); }, 10000).unref();
  setTimeout(() => { void checkForUpdates(true); }, 10000).unref();
  const timer = setInterval(() => { void sync(); }, 30000);
  timer.unref();
}).catch(error => { dialog.showErrorBox('1904 Desktop', error.message); app.quit(); });
app.on('window-all-closed', () => app.quit());
