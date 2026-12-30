/* 1904 Cafe counter: "Print invoice" button in the order panel, before payment.
 * Shared by the web Counter and the Windows desktop app. Reads the order from the panel, so it does not touch cafe.js.
 * The Windows app defines window.desktopInvoice(data) to print silently; the web falls back to the browser print dialog. */
(function () {
  'use strict';
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  // Account to pay to: from the site setting; remembered on the device so the offline counter can print it too.
  function bank() {
    var b = window.C1904_INVOICE_BANK;
    try {
      if (Array.isArray(b)) localStorage.setItem('c1904_invoice_bank', JSON.stringify(b));
      else b = JSON.parse(localStorage.getItem('c1904_invoice_bank') || '[]');
    } catch (e) { b = Array.isArray(b) ? b : []; }
    return Array.isArray(b) ? b.slice(0, 4) : [];
  }
  function read(form) {
    var lines = [].map.call(form.querySelectorAll('[data-cafe-lines] .cafe-line'), function (row) {
      var take = row.querySelector('.cafe-take');
      return {
        name: (row.querySelector('.cafe-line__name b') || {}).textContent || '',
        qty: Number((row.querySelector('.cafe-qty b') || {}).textContent) || 1,
        sum: (row.querySelector('.cafe-line__sum') || {}).textContent || '',
        out: take && /^\d+ takeout/.test(take.textContent) ? parseInt(take.textContent, 10) : (function () { var s = row.querySelector('select[data-dine]'); return s ? Number(s.value) || 0 : 0; })()
      };
    });
    // One flat takeout pack fee per order: shown as its own row so the customer sees where it comes from.
    var fee = 0;
    if (lines.some(function (l) { return l.out > 0; })) {
      var note = form.querySelector('[data-takeout-note]');
      fee = typeof window.desktopTakeoutFee === 'function' ? Number(window.desktopTakeoutFee()) || 0 : (note ? parseInt(note.textContent.replace(/[^\d]/g, ''), 10) || 0 : 0);
    }
    var guest = form.querySelector('input[placeholder*="name" i]');
    var d = new Date();
    return {
      lines: lines,
      fee: fee,
      total: ((form.querySelector('[data-cafe-total2]') || {}).textContent || '').trim(),
      name: guest ? guest.value.trim().slice(0, 28) : '',
      bank: bank(),
      ref: 'INV-' + pad(d.getDate()) + pad(d.getMonth() + 1) + '-' + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds()),
      at: d.toLocaleString('en-GB')
    };
  }
  function webPrint(data) {
    var rows = data.lines.map(function (l) {
      return '<div><span>' + l.qty + ' × ' + esc(l.name) + (l.out ? ' (' + l.out + ' takeout)' : '') + '</span><span>' + esc(l.sum) + '</span></div>';
    }).join('') + (data.fee ? '<div><span>Takeout pack fee</span><span>\u20a6' + Number(data.fee).toLocaleString('en-NG') + '</span></div>' : '');
    var html = '<!doctype html><title>Invoice</title><style>@page{margin:0}body{width:72mm;margin:0;padding:2mm;font:12px/1.4 monospace;color:#000}h2,p{margin:0 0 2mm;text-align:center}div{display:flex;justify-content:space-between;gap:4px}hr{border:0;border-top:1px dashed #000}</style>' +
      '<h2>1904 CAFE</h2><p>30A Iju Rd, Ifako-Ijaiye, Lagos</p><p><b>INVOICE</b><br>' + esc(data.ref) + '<br>' + esc(data.at) + (data.name ? '<br>' + esc(data.name) : '') + '</p><hr>' +
      rows + '<hr><div><b>Total due</b><b>' + esc(data.total) + '</b></div><p>Payment not yet received.<br>This is not a receipt.</p>';
    var frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
    document.body.appendChild(frame);
    var doc = frame.contentWindow.document;
    doc.open(); doc.write(html); doc.close();
    setTimeout(function () {
      frame.contentWindow.focus(); frame.contentWindow.print();
      setTimeout(function () { frame.remove(); }, 60000);
    }, 250);
  }
  function mount() {
    var form = document.querySelector('form[data-cafe]');
    var go = form && form.querySelector('.cafe-sheet__go');
    if (!go || go.querySelector('[data-cafe-invoice]')) return;
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'ui-btn ui-btn--ghost'; b.setAttribute('data-cafe-invoice', '');
    b.textContent = 'Print invoice';
    b.addEventListener('click', function () {
      var data = read(form);
      if (!data.lines.length) return;
      if (typeof window.desktopInvoice === 'function') {
        b.disabled = true;
        Promise.resolve(window.desktopInvoice(data)).catch(function () {}).then(function () { b.disabled = false; });
      } else webPrint(data);
    });
    var charge = go.querySelector('[data-cafe-charge]');
    go.insertBefore(b, charge || null);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount); else mount();
  new MutationObserver(mount).observe(document.documentElement, { childList: true, subtree: true });
})();
