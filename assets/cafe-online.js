/* 1904 Cafe online ordering: basket, checkout and live refresh. No libraries. */
(function () {
	'use strict';
	var KEY = 'c1904_co_cart';
	var D = window.C1904CO || null;

	function load() {
		try { var c = JSON.parse(localStorage.getItem(KEY) || '{}'); return c && typeof c === 'object' ? c : {}; } catch (e) { return {}; }
	}
	function save(c) { try { localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) {} }
	function naira(n) { return '₦' + Number(n).toLocaleString('en-NG'); }
	var dropped = [];
	function clean(c) {
		var out = {};
		if (!D) return out;
		Object.keys(c).forEach(function (id) {
			var it = D.items[id], q = parseInt(c[id], 10) || 0;
			if (it && !it.o && q > 0) out[id] = Math.min(20, q);
			else if (q > 0) { var nm = it ? it.n : 'An item'; if (dropped.indexOf(nm) < 0) dropped.push(nm); }
		});
		return out;
	}
	function totals(c) {
		var n = 0, t = 0, m = 0, made = false;
		Object.keys(c).forEach(function (id) { var it = D.items[id]; n += c[id]; t += it.p * c[id]; m = Math.max(m, it.m); if (!it.r) made = true; });
		return { n: n, t: t, made: made, eta: Math.min(30, Math.max(5, Math.ceil((m + (D.wait || 0)) / 5) * 5)) };
	}
	function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }

	/* ---- Menu: "Ready now" / "Made to order" tag under each name ---- */
	function tagItems() {
		if (!D) return;
		document.querySelectorAll('[data-co-step]').forEach(function (box) {
			var it = D.items[box.getAttribute('data-co-step')];
			var row = box.closest('.sd-mi, .ui-item');
			if (!it || !row || row.querySelector('.co-tag')) return;
			var body = row.querySelector('.ui-item__body') || row;
			body.appendChild(el('em', 'co-tag' + (it.r ? ' is-ready' : ''), it.r ? 'Ready now' : 'Made to order \u00B7 up to ' + Math.max(it.m, 5) + ' min'));
		});
	}

	/* ---- Menu: steppers and the basket bar ---- */
	function renderSteps(c) {
		document.querySelectorAll('[data-co-step]').forEach(function (box) {
			var id = box.getAttribute('data-co-step'), q = c[id] || 0;
			box.innerHTML = '';
			if (!q) {
				var add = el('button', 'co-step__add'); add.type = 'button'; add.setAttribute('aria-label', 'Add');
				add.innerHTML = '<svg viewBox="0 0 24 24" class="ui-i" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>';
				add.onclick = function () { change(id, 1); };
				box.appendChild(add);
			} else {
				var minus = el('button', 'co-step__btn', '−'); minus.type = 'button'; minus.setAttribute('aria-label', 'Remove one'); minus.onclick = function () { change(id, -1); };
				var plus = el('button', 'co-step__btn', '+'); plus.type = 'button'; plus.setAttribute('aria-label', 'Add one'); plus.onclick = function () { change(id, 1); };
				box.appendChild(minus); box.appendChild(el('b', 'co-step__q', String(q))); box.appendChild(plus);
			}
		});
		var dock = document.querySelector('[data-co-dock]');
		if (dock) {
			var t = totals(c);
			dock.hidden = !t.n;
			var cnt = dock.querySelector('[data-co-count]'), tot = dock.querySelector('[data-co-total]');
			if (cnt) cnt.textContent = t.n + (t.n === 1 ? ' item' : ' items') + ' · ready in about ' + t.eta + ' min';
			if (tot) tot.textContent = naira(t.t);
		}
	}
	function change(id, d) {
		var c = clean(load());
		c[id] = Math.max(0, Math.min(20, (c[id] || 0) + d));
		if (!c[id]) delete c[id];
		save(c); renderAll();
	}

	/* ---- Checkout ---- */
	function renderCheckout(c) {
		var form = document.querySelector('[data-co-form]');
		if (!form) return;
		var empty = document.querySelector('[data-co-empty]'), t = totals(c), has = t.n > 0;
		form.hidden = !has; if (empty) empty.hidden = has;
		if (!has) return;
		var list = form.querySelector('[data-co-lines]'); list.innerHTML = '';
		Object.keys(c).forEach(function (id) {
			var it = D.items[id], row = el('div', 'co-line');
			var img = el('span', 'co-line__img'); img.style.setProperty('--c', it.c || '#2F5D50');
			if (it.i) { var im = document.createElement('img'); im.src = it.i; im.alt = ''; im.loading = 'lazy'; img.appendChild(im); img.className += ' has-photo'; }
			else if (D.art && D.art[it.k]) img.innerHTML = D.art[it.k];
			var body = el('span', 'co-line__body'); body.appendChild(el('b', '', it.n));
			body.appendChild(el('small', '', naira(it.p) + ' \u00B7 ' + (it.r ? 'Ready now' : 'Made to order')));
			var end = el('span', 'co-line__end');
			var box = el('span', 'co-step'); box.setAttribute('data-co-step', id); end.appendChild(box);
			end.appendChild(el('b', '', naira(it.p * c[id])));
			row.appendChild(img); row.appendChild(body); row.appendChild(end); list.appendChild(row);
		});
		renderSteps(c);
		var fr = form.querySelector('[name=fulfil]:checked') || form.querySelector('[name=fulfil][type=hidden]');
		var deliver = !!(fr && fr.value === 'DELIVERY');
		form.setAttribute('data-fulfil', deliver ? 'delivery' : 'pickup');
		var zsel = form.querySelector('[data-co-zone]'), zone = null;
		if (deliver && zsel && D.zones) D.zones.forEach(function (z) { if (z.id === zsel.value) zone = z; });
		var fee = zone ? zone.f : 0, gk = window.C1904GK, gkon = !!(gk && gk.on && deliver);
		if (gkon) fee = gk.fee || 0; // Gokada: the live price for the pinned spot.
		var grand = t.t + fee;
		var zn = form.querySelector('[data-co-zone-name]'); if (zn) zn.textContent = zone ? zone.n + ': delivery ' + naira(zone.f) + '.' : 'Pick your area below.';
		var sub = form.querySelector('[data-co-sub]'); if (sub) sub.textContent = naira(t.t);
		var fe = form.querySelector('[data-co-fee]'); if (fe) fe.textContent = gkon ? (gk.fee ? naira(gk.fee) : 'Pin your spot') : (zone ? naira(zone.f) : 'Choose area');
		var ar = form.querySelector('[data-co-arrive]'); if (ar) ar.textContent = t.eta + (zone ? zone.m : 25);
		form.querySelectorAll('[data-co-total]').forEach(function (e) { e.textContent = naira(grand); });
		var eta = form.querySelector('[data-co-eta]'); if (eta) eta.textContent = t.eta;
		var kind = form.querySelector('[data-co-kind]'); if (kind) kind.textContent = t.made ? 'Made to order' : 'Ready now';
		form.querySelector('[data-co-cart]').value = JSON.stringify(c);
		var bal = parseInt(form.getAttribute('data-bal') || '-1', 10);
		var go = form.querySelector('[data-co-go]'); var pay = (form.querySelector('[name=pay]:checked') || {}).value;
		go.textContent = (deliver ? 'Order delivery' : 'Place order') + ' \u00B7 ' + naira(grand);
		go.disabled = deliver && (!zone || (gkon && !gk.fee)); go.title = go.disabled ? (gkon && zone ? 'Pin your delivery spot on the map first' : 'Choose your delivery area first') : '';
		var short = false, wallet = form.querySelector('[data-co-pay=WALLET]');
		if (wallet && wallet.checked && bal >= 0 && bal < grand) short = true;
		var s = form.querySelector('[data-co-short]'); if (s) s.hidden = !(bal >= 0 && bal < grand);
		var af = form.querySelector('[data-co-after]'); if (af) { af.hidden = !(bal >= grand); af.textContent = ' \u00B7 ' + naira(Math.max(0, bal - grand)) + ' left after this order'; }
		go.hidden = short; var tu = document.querySelector('[data-co-topup]'); if (tu) tu.hidden = !short;
	}

	function renderAll() {
		if (!D) return;
		var c = clean(load()); save(c);
		renderSteps(c); renderCheckout(c); tagItems();
		var nt = document.querySelector('[data-co-notice]');
		if (nt && dropped.length) { nt.textContent = dropped.join(', ') + (dropped.length === 1 ? ' is' : ' are') + ' not available right now, so we took ' + (dropped.length === 1 ? 'it' : 'them') + ' out of your basket.'; nt.hidden = false; }
	}

	/* ---- Order again: refill the basket from a past order ---- */
	document.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('[data-co-again]');
		if (!b) return;
		try {
			var add = JSON.parse(b.getAttribute('data-co-again')), c = load();
			Object.keys(add).forEach(function (id) { c[id] = Math.min(20, (c[id] || 0) + add[id]); });
			save(c);
		} catch (x) {}
		location.href = b.getAttribute('data-href');
	});

	// A placed order (wallet) or a return from Paystack empties the basket.
	if (/[?&]tab=track/.test(location.search) && /[?&](new=1|reference=|trxref=)/.test(location.search)) { try { localStorage.removeItem(KEY); } catch (e) {} }

	if (D) {
		var form = document.querySelector('[data-co-form]');
		if (form) {
			var w = form.querySelector('[data-co-pay=WALLET]');
			var m = form.querySelector('.co-pay__body small');
			var txt = m ? m.textContent : '';
			var mm = /₦([\d,]+)/.exec(txt); form.setAttribute('data-bal', mm ? mm[1].replace(/,/g, '') : '-1');
			form.querySelectorAll('[name=pay],[name=fulfil],[data-co-zone]').forEach(function (r) { r.addEventListener('change', renderAll); });
			// A saved address fills in the area and the address (a new address clears them).
			var sv = form.querySelector('[data-co-saved]');
			function fillSaved() {
				if (!sv) return;
				var op = sv.options[sv.selectedIndex], zs = form.querySelector('[data-co-zone]'), ad = form.querySelector('[name=address]'), keep = form.querySelector('[name=save_addr]');
				if (op && op.value) {
					if (ad) ad.value = op.getAttribute('data-addr') || '';
					if (zs && D.zones) { var area = op.getAttribute('data-area'); zs.value = ''; D.zones.forEach(function (z) { if (z.n === area) zs.value = z.id; }); }
					if (keep) keep.checked = false;
				} else if (ad && sv.getAttribute('data-touched')) { ad.value = ''; if (zs) zs.value = ''; if (keep) keep.checked = true; }
				renderAll();
			}
			if (sv) { sv.addEventListener('change', function () { sv.setAttribute('data-touched', '1'); fillSaved(); }); if (sv.value) fillSaved(); }
			var rider = form.querySelector('[data-co-rider]');
			form.querySelectorAll('[name=collector]').forEach(function (r) {
				r.addEventListener('change', function () { if (rider) rider.hidden = r.value !== 'DISPATCH' || !r.checked; });
			});
		}
		renderAll();
	}

	/* ---- Live refresh for status pages and the staff board (skips while someone is typing) ---- */
	var box = document.querySelector('[data-co-refresh]');
	if (box) {
		var secs = Math.max(10, parseInt(box.getAttribute('data-co-refresh'), 10) || 25);
		setInterval(function () {
			var a = document.activeElement;
			if (document.hidden || (a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName))) return;
			if (document.querySelector('.ui-dialog,[data-dialog-open]')) return;
			location.reload();
		}, secs * 1000);
	}
})();
