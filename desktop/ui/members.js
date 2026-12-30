// Members on the offline Counter: the code on the customer screen, in and out by 1904 ID, and who is here today.
// Looks and reads like the online one (assets/membership-staff.js). Entries are sent when the internet is back.
(() => {
  const api = window.CounterLocal, buttons = () => document.querySelectorAll('[data-member-qr]');
  const time = at => new Date(at * 1000).toLocaleTimeString('en-US', { timeZone: 'Africa/Lagos', hour: 'numeric', minute: '2-digit' }).toLowerCase();
  const icon = d => { const s = document.createElement('span'); s.className = 'mq-pop__a'; s.innerHTML = d ? '<svg viewBox="0 0 24 24"><path d="' + d + '"/></svg>' : '!'; return s; };
  const washes = n => n + (n === 1 ? ' free wash' : ' free washes');
  let on = false, timer = 0, stack = null, bar = null, sheet = null;

  function pop(p) {
    if (!stack) { stack = el('div', { className: 'mq-stack' }); stack.setAttribute('role', 'status'); document.body.append(stack); }
    const ok = ['in', 'back', 'out'].includes(p.status);
    const close = el('button', { type: 'button', className: 'mq-pop__x', textContent: '✕' }); close.setAttribute('aria-label', 'Close');
    const card = el('div', { className: 'mq-pop' + (ok ? (p.status === 'out' ? ' is-out' : '') : ' is-no') },
      icon(ok && (p.status === 'out' ? 'M5 12h13M12.5 6l6 6-6 6' : 'm5 12.5 4.5 4.5L19 7.5')),
      el('span', {}, el('b', {}, p.first + ' ', el('em', { textContent: p.code || '' })),
        el('small', { textContent: ok ? { in: 'Checked in · ', back: 'Back in · ', out: 'Checked out · ' }[p.status] + p.words + ' · ' + washes(p.washes) : p.words })), close);
    const gone = () => { card.classList.add('is-off'); setTimeout(() => card.remove(), 350); };
    close.onclick = gone; stack.append(card); setTimeout(gone, 12000);
  }
  const fail = e => pop({ status: 'no', first: 'Not done', words: clean(e) });

  function idForm() {
    const input = el('input', { type: 'text', name: 'id', required: true, maxLength: 7, autocomplete: 'off', spellcheck: false, placeholder: 'BE 45' });
    input.setAttribute('aria-label', '1904 ID');
    const go = el('button', { className: 'ui-btn ui-btn--ghost', textContent: 'Check in or out' });
    const form = el('form', { className: 'mq-id' }, el('label', { className: 'ui-field' }, el('span', { textContent: 'Or type their 1904 ID' }), input), go);
    form.onsubmit = async e => {
      e.preventDefault(); go.disabled = true;
      try { pop(await api.memberCheck(input.value)); form.reset(); await redraw(); } catch (x) { fail(x); }
      go.disabled = false; (document.querySelector('#view-members:not([hidden]) .mq-id input') ?? input).focus();
    };
    return form;
  }

  function mark(v) {
    on = v; clearTimeout(timer);
    for (const b of buttons()) {
      b.classList.toggle('is-on', v); b.setAttribute('aria-pressed', String(v));
      const s = b.querySelector('span'); b.dataset.text ||= s.textContent; s.textContent = v ? 'Hide QR' : b.dataset.text;
    }
    bar?.remove(); bar = null;
  }
  // The bar at the bottom stays as long as the code does: a phone on the cafe Wi-Fi cannot open the code, so the ID box is right there.
  function live(left) {
    mark(true);
    bar = el('div', { className: 'mq-on oc-memberbar' }, el('span', {}, 'The code is on the customer screen', el('small', { textContent: 'Phone has no internet? Type their 1904 ID.' })), idForm());
    document.body.append(bar);
    timer = setTimeout(() => mark(false), left * 1000);
  }
  function second() {
    sheet?.remove();
    const shut = () => { sheet?.remove(); sheet = null; };
    const again = el('button', { type: 'button', className: 'ui-btn ui-btn--block', textContent: 'Try again', onclick: () => { shut(); toggle(); } });
    const x = el('button', { type: 'button', className: 'mq-pop__x', textContent: '✕', onclick: shut }); x.setAttribute('aria-label', 'Close');
    const box = el('div', { className: 'mq-sheet__p' }, x, el('h2', { textContent: 'Connect the customer screen' }),
      el('p', { textContent: 'The member code only shows to customers, on the second display. This computer has only one right now.' }),
      el('p', {}, 'Plug the customer screen in, press ', el('b', { textContent: 'Windows + P' }), ' and choose ', el('b', { textContent: 'Extend' }), '. Then try again.'), again);
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', 'Connect the customer screen');
    sheet = el('div', { className: 'mq-sheet' }, el('div', { className: 'mq-sheet__scrim', onclick: shut }), box);
    document.body.append(sheet);
  }
  async function toggle() {
    try {
      if (on) { mark(false); await api.memberScreen(false); return; }
      if (await api.memberScreen(true) === 'second') live(120); else second();
    } catch (e) { mark(false); fail(e); }
  }
  document.addEventListener('click', e => { if (e.target.closest('[data-member-qr]')) toggle(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') { sheet?.remove(); sheet = null; } });

  const stat = (label, value, small, hero) => el('div', { className: 'ui-stat' + (hero ? ' ui-stat--hero' : '') }, el('span', { textContent: label }), el('b', { textContent: String(value) }), small ? el('small', { textContent: small }) : null);
  function row(p) {
    const out = p.state === 'out';
    return el('div', { className: 'ui-item' + (out ? ' mq-gone' : '') }, el('span', { className: 'ui-avatar', textContent: (p.first || '?')[0].toUpperCase() }),
      el('span', { className: 'ui-item__body' }, el('b', { textContent: p.first }), el('small', { textContent: p.code + ' · ' + p.words })),
      el('span', { className: 'ui-item__end' }, el('b', { textContent: (out ? 'Left ' : 'In ') + time(p.at) }), el('small', { className: p.waiting ? 'oc-wait' : '', textContent: p.waiting ? 'Not synced yet' : 'Synced' })));
  }
  window.renderMembers = async box => {
    const m = await api.members();
    if (!m) { box.replaceChildren(el('h2', { textContent: 'Members' }), el('p', { textContent: 'Open the online Counter once to set up member check-in on this computer.' })); return; }
    const waiting = m.today.filter(p => p.waiting).length;
    const big = document.querySelector('header [data-member-qr]').cloneNode(true);
    big.className = 'ui-btn ui-btn--block mq-big'; big.dataset.text = 'Show member QR'; big.querySelector('span').textContent = on ? 'Hide QR' : 'Show member QR';
    box.replaceChildren(el('h2', { textContent: 'Members' }),
      el('div', { className: 'ui-stats is-tiles' }, stat('Here now', m.today.filter(p => p.state === 'in').length, m.today.length + ' came in today', true), stat('Active members', m.active), stat('Waiting to sync', waiting)),
      el('div', { className: 'mq-grid' },
        el('div', { className: 'mq-col' }, el('section', { className: 'ui-card mq-check' }, big, idForm()),
          el('p', { className: 'ui-fine', textContent: 'Check-ins are saved on this computer and sent by themselves when the internet is back. Joining and renewing need the internet.' })),
        el('div', { className: 'mq-col' }, el('section', { className: 'ui-sec' }, el('div', { className: 'ui-sec__head' }, el('h3', { textContent: 'In today' })),
          el('div', { className: 'ui-list' }, ...(m.today.length ? m.today.map(row) : [el('p', { className: 'ui-fine', textContent: 'No one has checked in yet.' })]))),
          m.review.length ? el('section', { className: 'ui-sec' }, el('div', { className: 'ui-sec__head' }, el('h3', { textContent: 'Not accepted' })),
            el('div', { className: 'ui-list' }, ...m.review.map(r => el('div', { className: 'ui-item' }, el('span', { className: 'ui-item__body' }, el('b', { textContent: r.first + ' · ' + (r.want === 'out' ? 'out ' : 'in ') + time(r.at) }), el('small', { textContent: r.message })))))) : null)));
  };
  async function redraw() { const box = document.getElementById('view-members'); if (!box.hidden) await window.renderMembers(box); }

  // Only for people who may check members in. Carry on if the code was already up when the internet went.
  api.members().then(m => {
    if (!m) return;
    for (const n of document.querySelectorAll('header [data-member-qr],.oc-rail [data-view=members]')) n.hidden = false;
    if (m.left > 0) live(m.left);
  }).catch(() => {});
})();
