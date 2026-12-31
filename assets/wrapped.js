/* 1904 Wrapped: the story player, its slides, the bubbles and the cards people save. Data comes from #wr-data. */
{
const D = JSON.parse(document.getElementById('wr-data').textContent);
const W = D.wash, C = D.cafe, K = D.clock;
const root = document.getElementById('wr');
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
const col = { cobalt:'#1f4fd8', navy:'#0e1b3d', bone:'#f5f3ee', ink:'#14181f', sun:'#ffc531', coral:'#ff6b57', mint:'#2fbf8f', sky:'#4cc9f0', cream:'#fff4d6', cafe:'#2f5d50' };

const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
const num = n => Number(n).toLocaleString('en-NG');
const naira = n => '₦' + num(n);
const MON = ['January','February','March','April','May','June','July','August','September','October','November','December'];
const day = d => { const [, m, x] = d.split('-').map(Number); return x + ' ' + MON[m - 1]; };
const clock = m => ((Math.floor(m / 60) + 11) % 12 + 1) + ':' + String(m % 60).padStart(2, '0') + (m < 720 ? ' am' : ' pm');
const hour = h => ((h + 11) % 12 + 1) + (h < 12 ? ' am' : ' pm');
const list = a => a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1];
const peak = a => a.indexOf(Math.max(...a));
const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');

/* Building blocks */
const words = t => t.split(' ').map((w, i) => `<span class="wd" style="--i:${i}">${esc(w)}</span>`).join(' ');
const h2 = t => `<h2>${words(t)}</h2>`;
const big = (n, i = 2, cls = '', pre = '') => `<div class="big r ${cls}" style="--i:${i}" data-n="${n}" data-pre="${pre}">${pre}${num(n)}</div>`;
const lead = (t, i = 4) => `<p class="lead r" style="--i:${i}">${t}</p>`;
const soft = (t, i = 6) => `<p class="soft r" style="--i:${i}">${t}</p>`;
const bars = (rows, unit = '') => { const max = Math.max(...rows.map(r => r[1]), 1); return `<ol class="bars">${rows.map((r, i) => `<li style="--i:${i};--p:${Math.max(6, r[1] / max * 100)}%"><i></i><span>${esc(r[0])}${r[2] ? `<small>${esc(r[2])}</small>` : ''}</span><b>${num(r[1])}${unit}</b></li>`).join('')}</ol>`; };
const podium = rows => { const max = rows[0][1]; return `<ol class="pod">${[1, 0, 2].filter(i => rows[i]).map(i => `<li class="r" style="--i:${7 - i * 2};--h:${Math.round(100 * rows[i][1] / max)}%"><span>${esc(rows[i][0])}</span><div><b>${num(rows[i][1])}</b>${rows[i][2] ? `<small>${esc(rows[i][2])}</small>` : ''}</div></li>`).join('')}</ol>`; };
const pick = (q, names) => `<div class="pick"><h2>${words(q)}</h2><div>${names.map((n, i) => `<span style="--i:${i}">${esc(n)}</span>`).join('')}</div></div>`;

/* Drawings */
const car = (paint, stop) => { const wheel = x => `<g transform="translate(${x} 124)"><circle r="27" fill="#14181f"/><g class="wheel ${stop ? 'stop' : ''}"><circle r="16" fill="#dfe5ee"/><path d="M0-16V16M-13.9-8 13.9 8M-13.9 8 13.9-8" stroke="#8a94a6" stroke-width="4"/><circle r="5" fill="#14181f"/></g></g>`;
	return `<path d="M18 112C16 92 26 82 52 78L98 70C120 42 142 27 176 26L232 26C268 26 292 46 314 70L358 78C380 82 386 94 384 110Q384 124 370 124L32 124Q18 124 18 112Z" fill="${paint}"/><path d="M18 106H385Q385 124 370 124L32 124Q18 124 18 106Z" fill="#00000026"/><path d="M114 70C130 50 148 40 174 39L192 39V70ZM204 39L230 39C254 40 273 52 289 70L204 70Z" fill="#dff3ff"/><path d="M150 70 172 39H186L164 70ZM232 70 250 43 262 48 247 70Z" fill="#ffffffb0"/><path d="M198 74V118M60 88H340" stroke="#0000002e" stroke-width="3" fill="none"/><rect x="212" y="84" width="22" height="6" rx="3" fill="#00000040"/><path d="M362 84Q380 86 382 98H366Z" fill="#fff6c9"/><path d="M20 92Q22 84 34 82V96H19Z" fill="#ff6b57"/>${wheel(100)}${wheel(306)}`; };
const foam = (y, c = '#fff', n = 15) => Array.from({ length: n }, (_, i) => `<circle cx="${i * 430 / (n - 1) - 15}" cy="${y + (i * 37 % 17)}" r="${20 + (i * 53 % 19)}" fill="${c}"/>`).join('');
const A = {
	wash: () => `<svg viewBox="0 0 400 260" preserveAspectRatio="xMidYMax meet" aria-hidden="true"><g class="drive"><g transform="translate(0 62)">${car(col.coral, 1)}</g><g class="bob"><circle cx="120" cy="106" r="17" fill="#fff"/><circle cx="146" cy="94" r="24" fill="#fff"/><circle cx="178" cy="88" r="19" fill="#fff"/><circle cx="206" cy="90" r="25" fill="#fff"/><circle cx="238" cy="95" r="17" fill="#fff"/><circle cx="150" cy="88" r="7" fill="#d9f4ff"/><circle cx="212" cy="82" r="8" fill="#d9f4ff"/></g></g><g>${foam(238, '#ffffff')}</g></svg>`,
	drive: () => `<svg viewBox="0 0 400 170" preserveAspectRatio="xMidYMid meet" style="max-height:190px;flex:none" aria-hidden="true"><path d="M0 151H400" stroke="#14181f" stroke-width="4" stroke-linecap="round"/><g class="drive">${car(col.cobalt, 1)}</g></svg>`,
	juice: () => `<svg viewBox="0 0 300 330" preserveAspectRatio="xMidYMid meet" aria-hidden="true"><defs><clipPath id="gl"><path d="M72 84H228L212 300Q210 316 194 316H106Q90 316 88 300Z"/></clipPath></defs><ellipse cx="150" cy="318" rx="92" ry="9" fill="#14181f22"/><path d="M72 84H228L212 300Q210 316 194 316H106Q90 316 88 300Z" fill="#ffffff8c"/><g clip-path="url(#gl)"><g class="fillup"><path d="M40 124Q75 110 110 124T180 124T250 124T320 124V340H40Z" fill="#ff9f1c"/><path d="M40 134Q75 120 110 134T180 134T250 134T320 134V340H40Z" fill="${col.sun}"/><g fill="#ffffffa6"><circle cx="112" cy="230" r="7"/><circle cx="140" cy="180" r="5"/><circle cx="188" cy="250" r="9"/><circle cx="176" cy="200" r="4"/><circle cx="128" cy="280" r="5"/></g></g><path d="M92 90 106 300" stroke="#fff" stroke-width="9" opacity=".6"/></g><path d="M168 190 196 18 222 8" fill="none" stroke="${col.coral}" stroke-width="11" stroke-linecap="round" stroke-linejoin="round" opacity=".95"/><g class="bob"><circle cx="78" cy="84" r="46" fill="#e79a12"/><circle cx="78" cy="84" r="38" fill="#ffe27a"/><g stroke="#f3bb2e" stroke-width="4" stroke-linecap="round"><path d="M78 54V114M48 84H108M57 63 99 105M57 105 99 63"/></g><circle cx="78" cy="84" r="9" fill="#fff1b8"/></g></svg>`,
	cup: () => `<svg viewBox="0 0 320 280" preserveAspectRatio="xMidYMid meet" aria-hidden="true"><g fill="none" stroke="#fff" stroke-width="9" stroke-linecap="round" opacity=".85"><path class="steam" style="--i:0" d="M112 92C92 70 132 56 112 30"/><path class="steam" style="--i:1" d="M152 88C132 62 172 48 152 18"/><path class="steam" style="--i:2" d="M192 92C172 70 212 56 192 30"/></g><ellipse cx="156" cy="256" rx="132" ry="15" fill="#e3ece8"/><ellipse cx="156" cy="251" rx="132" ry="15" fill="#fff"/><path d="M226 134C286 124 290 206 212 204" fill="none" stroke="${col.sun}" stroke-width="18"/><path d="M66 116H242C242 196 218 246 154 246S66 196 66 116Z" fill="${col.sun}"/><path d="M186 116H242C242 196 218 246 154 246 192 230 190 170 186 116Z" fill="#00000017"/><ellipse cx="154" cy="116" rx="88" ry="20" fill="#ffd971"/><ellipse cx="154" cy="118" rx="76" ry="14" fill="#6b3f22"/><path d="M130 118C140 108 152 112 154 118 156 112 170 108 178 118 170 126 160 127 154 130 148 127 138 126 130 118Z" fill="#f2d7b6"/><text x="150" y="196" text-anchor="middle" font-family="Bricolage Grotesque" font-weight="800" font-size="42" fill="${col.cafe}">1904</text></svg>`,
	wings: () => { const w = (x, y, a, i) => `<g transform="translate(${x} ${y}) rotate(${a})"><g class="r" style="--i:${i}"><path d="M44-7 82-12Q94-18 94-5 104 4 90 9 82 12 78 5L42 9Z" fill="#fff4e2"/><path d="M-46 4C-50-28-18-40 10-32 34-25 52-12 50 2 47 18 26 32-4 32-30 32-44 22-46 4Z" fill="#c8451d"/><path d="M-34-4C-32-24-8-30 12-22" fill="none" stroke="#ff9a5c" stroke-width="8" stroke-linecap="round"/><g fill="#ffe9b0"><ellipse cx="0" cy="2" rx="4" ry="2.5"/><ellipse cx="20" cy="8" rx="4" ry="2.5"/><ellipse cx="-20" cy="12" rx="4" ry="2.5"/><ellipse cx="8" cy="18" rx="4" ry="2.5"/></g></g></g>`;
		return `<svg viewBox="0 0 400 200" preserveAspectRatio="xMidYMid meet" style="max-height:210px" aria-hidden="true"><ellipse cx="200" cy="150" rx="182" ry="40" fill="#00000026"/><ellipse cx="200" cy="140" rx="182" ry="42" fill="#fff"/><ellipse cx="200" cy="136" rx="140" ry="28" fill="#ece9e1"/>${w(130, 108, -14, 1)}${w(256, 112, 12, 2)}${w(186, 74, -4, 3)}</svg>`; },
	pie: () => { let c = ''; for (let i = 0; i <= 12; i++) { const a = Math.PI * (1 - i / 12); c += `<circle cx="${(180 + Math.cos(a) * 140).toFixed(1)}" cy="${(152 - Math.sin(a) * 122).toFixed(1)}" r="19" fill="#d98a2b"/>`; }
		return `<svg viewBox="0 0 360 190" preserveAspectRatio="xMidYMid meet" style="max-height:200px" aria-hidden="true"><ellipse cx="180" cy="176" rx="160" ry="9" fill="#14181f1f"/><g class="bob">${c}<path d="M36 156C36 72 98 26 180 26S324 72 324 156Q324 170 310 170H50Q36 170 36 156Z" fill="#f2b04c"/><path d="M36 150H324V156Q324 170 310 170H50Q36 170 36 156Z" fill="#d98a2b"/><path d="M74 118C84 80 118 56 156 52" stroke="#ffd58a" stroke-width="12" stroke-linecap="round" fill="none"/><g stroke="#b86f1c" stroke-width="7" stroke-linecap="round"><path d="M150 92 160 116M180 86V112M210 92 200 116"/></g></g></svg>`; },
	clock: (from, to) => { let t = ''; for (let i = 0; i < 60; i += 5) { const a = i * 6 * Math.PI / 180, l = i % 15 ? 118 : 108; t += `M${150 + Math.sin(a) * l} ${150 - Math.cos(a) * l}L${150 + Math.sin(a) * 126} ${150 - Math.cos(a) * 126}`; }
		const hand = (m, len, w, c, per) => `<g transform="translate(150 150)"><g class="hand" style="--a0:${(m - 50) * per}deg;--a:${m * per}deg;transform:rotate(${m * per}deg)"><path d="M0 14V-${len}" stroke="${c}" stroke-width="${w}" stroke-linecap="round"/></g></g>`;
		return `<svg viewBox="0 0 300 300" preserveAspectRatio="xMidYMid meet" style="max-height:330px" aria-hidden="true"><circle cx="150" cy="150" r="146" fill="${col.navy}"/><circle cx="150" cy="150" r="133" fill="#fff"/><path d="${t}" stroke="${col.navy}" stroke-width="7" stroke-linecap="round"/>${hand(to, 66, 13, col.navy, .5)}${hand(to, 98, 9, col.cobalt, 6)}<circle cx="150" cy="150" r="11" fill="${col.coral}"/></svg>`; },
};

/* Car colours as the paint they are */
const PAINT = { black:'#191c22', silver:'#c3c9d2', grey:'#80868f', white:'#ffffff', blue:'#2c5be0', gold:'#c9a24b', red:'#d6322b', 'wine / burgundy':'#6d1f35', 'navy blue':'#17264f', green:'#2c8a57', 'army green':'#59633a', brown:'#6e4a2f', yellow:'#ffc531', champagne:'#e2cfa8', orange:'#f1802d', purple:'#7a4fc0' };
const dark = c => { const n = parseInt(c.slice(1), 16); return (n >> 16) * .3 + (n >> 8 & 255) * .59 + (n & 255) * .11 < 140; };

/* Packs circles: biggest first, each as near the middle as it fits. */
function packDots(box, rows) {
	const w = box.clientWidth, h = box.clientHeight;
	if (!w || !h) return;
	const sum = rows.reduce((a, r) => a + r[1], 0);
	let k = Math.sqrt(w * h * .74 / (Math.PI * sum)), placed;
	for (let t = 0; t < 26; t++, k *= .96) {
		placed = [];
		for (const [name, n] of rows) {
			const r = Math.max(10, Math.sqrt(n) * k); let best = null;
			for (let x = r; x <= w - r; x += 5) for (let y = r; y <= h - r; y += 5) {
				if (placed.some(p => Math.hypot(p.x - x, p.y - y) < p.r + r + 3)) continue;
				const d = Math.hypot((x - w / 2) * h / w, y - h / 2);
				if (!best || d < best.d) best = { x, y, d };
			}
			if (!best) { placed = null; break; }
			placed.push({ name, n, r, x: best.x, y: best.y });
		}
		if (placed) break;
	}
	box.innerHTML = (placed || []).map((p, i) => { const c = PAINT[p.name.toLowerCase()] || '#8f5bd9'; return `<span style="--i:${i};left:${p.x - p.r}px;top:${p.y - p.r}px;width:${p.r * 2}px;height:${p.r * 2}px;background:${c};color:${dark(c) ? '#fff' : col.ink};font-size:${Math.max(13, p.r / 3.4)}px" title="${esc(p.name)} ${p.n}">${p.r > 30 ? `${esc(p.name.split(' /')[0])}<br>${p.n}` : ''}</span>`; }).join('');
}

function calendar() {
	const ds = Object.entries(W.days), m = W.cars[0].slice(0, 7), max = W.cars[1];
	const [y, mo] = m.split('-').map(Number), lead0 = (new Date(y, mo - 1, 1).getDay() + 6) % 7, len = new Date(y, mo, 0).getDate();
	const by = Object.fromEntries(ds);
	let o = ['M', 'T', 'W', 'T', 'F', 'S', 'S'].map(x => `<em>${x}</em>`).join('') + '<span></span>'.repeat(lead0);
	for (let d = 1; d <= len; d++) { const k = m + '-' + String(d).padStart(2, '0'), n = by[k] || 0, top = k === W.cars[0];
		o += `<div style="--i:${d};--z:${n ? 34 + 66 * Math.sqrt(n / max) : 0}%;--c:${top ? col.sun : '#ffffff8c'}"${top ? ` title="${n}"` : ''}><i></i><b>${d}</b></div>`; }
	return `<div class="cal">${o}</div>`;
}

/* Slides. go: seconds on screen, 0 waits for a tap. */
const S = [];
const add = (bg, fg, hi, go, html, more = {}) => S.push({ bg, fg, hi, go, html, ...more });
const track = { l: '#ffffff73', d: '#ffffff2e' };

add(col.cobalt, col.bone, col.sun, 0, () => `<div class="w one mid"><div class="copy" style="justify-items:inherit;margin:auto 0">
	<h1>${'1904'.split('').map((c, i) => `<span class="wd" style="--i:${i * 2}">${c}</span>`).join('')}</h1><h2 style="color:${col.sun}">${words('Wrapped ' + D.year)}</h2>
	${lead('Our year in suds, sips and small chops. Somebody here did ' + num(W.washers[0]?.n || 0) + ' washes. Let us find out who.', 8)}
	<div class="r" style="--i:12;margin-top:12px"><button class="btn" data-next>Start</button></div></div>
	${soft('Tap to move on, hold to pause. The bubbles are for popping.', 14)}</div>`, { bub: 22 });

{ const m = Object.entries(W.days).filter(([d]) => d.startsWith(D.year + '-12')), avg = Math.round(m.reduce((a, x) => a + x[1], 0) / Math.max(1, m.length));
add(col.sky, col.ink, col.navy, 8, () => `<div class="w"><div class="copy">${h2('We washed')}${big(W.total)}${lead('times. Sedans, SUVs, buses, maruwas, a few bikes and the odd rug.')}${soft('In December that was about ' + avg + ' for every day we opened.')}</div><div class="art">${A.wash()}</div></div>`, { bub: 18 }); }

{ const share = W.make[1] / W.total;
add(col.sun, col.ink, col.cobalt, 10, () => `<div class="w"><div class="copy">${h2('The car we can wash with our eyes closed')}<div class="big mid r" style="--i:6">${esc(W.models[0][0])}</div>${A.drive().replace('<svg', '<svg class="r"')}</div><div class="art" style="--track:#ffffff80;--fill:${col.coral}">${bars(W.models.slice(0, 4))}${soft(`${esc(W.make[0])} alone was ${num(W.make[1])} washes${share > .5 ? ', more than every other brand put together' : ''}.${W.regular.n > 3 ? ` One ${esc(W.regular.color.toLowerCase())} ${esc(W.regular.car)} came back ${W.regular.n} times. You know yourself.` : ''}`, 8)}</div></div>`); }

add(col.bone, col.ink, col.cobalt, 9, () => `<div class="w"><div class="copy">${h2(W.colors[0][0] + ' cars ran this town')}${lead(num(W.colors[0][1]) + ' washes. ' + esc(W.colors[1][0]) + ' chased with ' + num(W.colors[1][1]) + ', and ' + esc(W.colors[2][0].toLowerCase()) + ' was right behind on ' + num(W.colors[2][1]) + '.')}</div><div class="art"><div class="dots" id="dots"></div></div></div>`, { init: el => packDots(el.querySelector('#dots'), W.colors), bub: 8 });

if (W.washers.length > 2) { const [a, ...b] = W.washers;
add(col.coral, col.ink, col.ink, 11, () => `${pick('Who washed the most cars this year?', W.washers.slice(0, 5).map(x => x.name).sort())}<div class="w late"><div class="copy">${h2('Captain Suds is')}<div class="name r" style="--i:2">${esc(a.name)}</div>${lead(`<b>${num(a.n)} washes.</b> ${a.best[1]} of them in one day, ${day(a.best[0])}. Somebody check on those arms.`)}</div><div class="art" style="--b:${col.navy};--f:${col.bone};--b1:${col.sun}">${podium(W.washers.map(x => [x.name, x.n, plural(x.days, 'day')]))}</div></div>`, { win: 1 }); }

add(col.mint, col.ink, col.navy, 9, () => `<div class="w"><div class="copy">${h2('The day the hose never rested')}<div class="big mid r" style="--i:5">${day(W.cars[0])}</div>${lead(`${num(W.cars[1])} washes before closing. The car wash has not had a busier day.`)}</div><div class="art">${calendar()}</div></div>`, { bub: 8 });

add(col.cafe, col.bone, col.sun, 8, () => `<div class="w"><div class="copy">${h2('Then the cafe opened')}${big(C.orders)}${lead(`orders since ${day(C.opened)}, and ${num(C.items)} things carried from the counter to somebody's hand.`)}</div><div class="art">${A.cup()}</div></div>`, { bub: 8 });

add(col.cream, col.ink, '#b4520a', 9, () => `<div class="w"><div class="copy">${h2('Nothing sold like')}<div class="big mid r" style="--i:3">${esc(C.top[0][0])}</div>${lead(`${num(C.top[0][1])} sold. ${esc(C.top[1][0])} came second with ${num(C.top[1][1])}.`, 5)}${soft(`Bottled water sold ${num(C.water)}, but water is not allowed to win.`, 7)}</div><div class="art">${A.juice()}</div></div>`, { bub: 14 });

add(col.navy, col.bone, col.sky, 9, () => `<div class="w"><div class="copy">${h2(C.barista ? `${C.barista} and the bar poured` : 'The bar poured')}${big(C.bar)}${lead(`drinks. When it was coffee, it was usually ${/^[aeiou]/i.test(C.coffee[0]) ? 'an' : 'a'} <b>${esc(C.coffee[0].toLowerCase())}</b>.`)}</div><div class="art" style="--track:${track.d};--fill:${col.cobalt}">${bars(C.drinks)}</div></div>`);

add(col.coral, col.ink, col.ink, 10, () => `<div class="w"><div class="copy">${h2('Plates out of the kitchen')}${big(C.plates)}${lead(`Most wanted: <b>${esc(C.dishes[0][0])}</b>, ${num(C.dishes[0][1])} times. ${esc(C.side[0])} tagged along on ${num(C.side[1])}.`)}</div><div class="art" style="--track:#ffffff59;--fill:${col.sun}">${A.wings()}${bars(C.dishes.slice(1, 4))}${C.cooks.length ? soft(`Take a bow: ${esc(list(C.cooks))}.`, 8) : ''}</div></div>`, { bub: 6 });

add(col.sun, col.ink, col.ink, 9, () => `<div class="w"><div class="copy">${h2('The small chops hall of fame')}<div class="big mid r" style="--i:5">${esc(C.pastry[0][0])}</div>${lead(`${num(C.pastry[0][1])} sold, the pastry nobody could leave alone. The kitchen baked <b>${num(C.baked)}</b> pastries in all.`)}</div><div class="art" style="--track:#ffffff80;--fill:${col.coral}">${A.pie()}${bars(C.pastry.slice(0, 4))}</div></div>`, { bub: 6 });

if (C.waiters.length > 1) { const a = C.waiters[0];
add(col.cobalt, col.bone, col.sun, 11, () => `${pick('Whose tray never got a rest?', C.waiters.slice(0, 5).map(x => x.name).sort())}<div class="w late"><div class="copy">${h2('Tray commander of the year')}<div class="name r" style="--i:2">${esc(a.name)}</div>${lead(`<b>${num(a.n)} orders served</b> and ${num(a.items)} items carried, in ${a.days} days on the floor.`)}</div><div class="art" style="--b:${col.bone};--f:${col.ink};--b1:${col.sun}">${podium(C.waiters.map(x => [x.name, x.n, plural(x.days, 'day')]))}</div></div>`, { win: 1 }); }

if (C.cashier[1] && W.logger[1]) add(col.bone, col.ink, col.ink, 8, () => `<div class="w"><div class="copy">${h2('If they did not write it down, it did not happen')}${lead('The two people behind most of the numbers you are looking at.')}</div><div class="art"><div class="two"><article class="r" style="--i:4;--b:${col.cafe};--f:${col.bone}"><p>Most cafe sales rung up</p><div class="name">${esc(C.cashier[0])}</div><strong data-n="${C.cashier[1]}">${num(C.cashier[1])}</strong></article><article class="r" style="--i:7;--b:${col.cobalt};--f:${col.bone}"><p>Most washes logged</p><div class="name">${esc(W.logger[0])}</div><strong data-n="${W.logger[1]}">${num(W.logger[1])}</strong></article></div></div></div>`, { bub: 8 });

{ const hs = Array.from({ length: 14 }, (_, i) => i + 8), wm = Math.max(...W.hours), cm = Math.max(...C.hours), wp = peak(W.hours), cp = peak(C.hours);
add(col.navy, col.bone, col.sun, 9, () => `<div class="w"><div class="copy">${h2(`${hour(wp)} belongs to the car wash`)}${lead(`More washes were logged between ${hour(wp).split(' ')[0]} and ${hour(wp + 1)} than in any other hour. The cafe's rush starts at ${hour(cp)}.`)}</div><div class="art"><div class="key r" style="--i:3"><span style="--k:${col.sky}">Car wash</span><span style="--k:${col.mint}">Cafe</span><span style="--k:${col.sun}">Busiest hour</span></div><div class="rush" role="img" aria-label="Washes and cafe orders by hour. Car wash peaks at ${hour(wp)}, cafe at ${hour(cp)}.">${hs.map((h, i) => `<div><i class="${h === wp ? 'pk' : ''}" style="--i:${i};--h:${W.hours[h] / wm * 100}%"></i><span>${(h + 11) % 12 + 1}</span><i class="${h === cp ? 'pk' : ''}" style="--i:${i};--h:${C.hours[h] / cm * 100}%"></i></div>`).join('')}</div></div></div>`, { bub: 6 }); }

add(col.sun, col.ink, col.ink, 10, () => `<div class="w"><div class="copy">${h2('The most money in one day')}${big(C.money[1], 2, 'mid', '₦')}${lead(`The cafe did it on <b>${day(C.money[0])}</b> with ${num(C.money[2])} orders.${C.money[0] === W.cars[0] ? ' The same day the car wash broke its own record. What a day.' : ''}`)}</div><div class="art"><div class="two"><article class="r" style="--i:7;--b:${col.navy};--f:${col.bone}"><p>Best day at the car wash</p><strong style="font-size:clamp(44px,13vw,72px);color:${col.sky}" data-n="${W.money[1]}" data-pre="₦">${naira(W.money[1])}</strong><p>${day(W.money[0])}, ${num(W.money[2])} washes</p></article></div></div></div>`, { rain: 1 });

if (K.ontime.length) { const a = K.ontime[0], perfect = K.ontime.filter(o => o.on === o.days), e = K.early;
add(col.sky, col.ink, col.navy, 12, () => `${pick('Who never made the clock wait?', K.ontime.slice(0, 5).map(x => x.name).sort())}<div class="w late"><div class="copy">${h2('Most punctual')}<div class="name r" style="--i:2">${esc(a.name)}</div>${lead(`On time <b>${a.on} mornings out of ${a.days}</b>.${perfect.length > 1 && a.on === a.days ? ` ${esc(list(perfect.slice(1).map(o => o.name)))} ${perfect.length > 2 ? 'were' : 'was'} never late either.` : ''}`)}${e ? soft(`Early bird: <b>${esc(e.name)}</b>, usually in by ${clock(e.avg)}, and once at ${clock(e.min)}.`) : ''}</div><div class="art">${A.clock(0, a.avg)}</div></div>`, { win: 1 }); }

const tone = { wash: [col.cobalt, col.bone], cafe: [col.cafe, col.bone], both: [col.sun, col.ink] };
add(col.bone, col.ink, col.ink, 0, () => `<div class="w one"><div class="copy">${h2('Now find your own')}${lead('Tap your name. Save the card, post it, make noise.', 3)}</div><div class="crew">${D.crew.map((p, i) => `<button class="r" style="--i:${Math.min(i, 14) * .5};--b:${tone[p.side][0]};--f:${tone[p.side][1]}" data-crew="${i}">${esc(p.name)}<small>${esc(p.job)}</small></button>`).join('')}</div><div class="row"><button class="btn" style="--btn:${col.ink};--btnfg:${col.bone}" data-next>Finish</button></div></div>`, { bub: 5 });

const recap = [['Washes', num(W.total)], ['Most cars washed', W.washers[0]?.name], ['Car of the year', W.models[0][0]], ['Best seller', C.top[0][0]], ['Top pastry', C.pastry[0][0]], ['Top waiter', C.waiters[0]?.name], ['Most punctual', K.ontime[0]?.name], ['Best day', naira(C.money[1])]].filter(r => r[1]);
add(col.cobalt, col.bone, col.sun, 0, () => { const c = [[col.sky, col.ink], [col.coral, col.ink], [col.sun, col.ink], [col.cream, col.ink], [col.mint, col.ink], [col.bone, col.ink], [col.navy, col.bone], [col.cafe, col.bone]];
	return `<div class="w one"><div class="copy">${h2('That was us. Thank you.')}${lead(pops > 4 ? `You also popped ${pops} bubbles, which nobody asked you to do. See you in ${D.year + 1}.` : `See you in ${D.year + 1}.`, 4)}</div><div class="sum">${recap.map((r, i) => `<div class="r" style="--i:${i + 3};--b:${c[i][0]};--f:${c[i][1]}"><span>${esc(r[0])}</span><b>${esc(r[1])}</b></div>`).join('')}</div><div class="row r" style="--i:12"><button class="btn" data-year>Save this</button><button class="btn line" data-again>Watch again</button></div></div>`; }, { bub: 16, win: 0, cheer: 1 });

/* Frame */
const icon = { pause: '<path d="M9 5v14M15 5v14"/>', play: '<path d="M8 5l11 7-11 7z"/>', off: '<path d="M4 9v6h4l5 4V5L8 9zM17 9l5 6M22 9l-5 6"/>', on: '<path d="M4 9v6h4l5 4V5L8 9zM17 9a4 4 0 010 6M19.5 6.5a8 8 0 010 11"/>', back: '<path d="M15 5l-7 7 7 7"/>', fwd: '<path d="M9 5l7 7-7 7"/>' };
const svg = k => `<svg viewBox="0 0 24 24" aria-hidden="true">${icon[k]}</svg>`;
root.innerHTML = `<canvas id="fx"></canvas><div class="bar">${S.map(() => '<i></i>').join('')}</div><div class="top"><button id="snd" aria-label="Turn music on" aria-pressed="false">${svg('off')}</button><button id="pse" aria-label="Pause">${svg('pause')}</button></div><button class="nav p" aria-label="Back">${svg('back')}</button><button class="nav n" aria-label="Next">${svg('fwd')}</button><p class="sr" aria-live="polite" id="say"></p>`;
const segs = [...root.querySelectorAll('.bar i')], $ = id => document.getElementById(id);
let at = -1, cur = null, pops = 0, held = false, paused = false, timers = [];
const later = (f, ms) => timers.push(setTimeout(f, calm ? 0 : ms));

function hold() { root.classList.toggle('hold', held || paused || document.hidden || !!root.querySelector('.card')); }

function count(el, wait) {
	const n = +el.dataset.n, pre = el.dataset.pre || '';
	if (calm || n < 10) return;
	const t0 = performance.now() + wait, ms = 1500;
	el.setAttribute('aria-label', pre + num(n));
	(function f(t) { const p = Math.min(1, Math.max(0, (t - t0) / ms)); el.textContent = pre + num(Math.round(n * (1 - (1 - p) ** 4))); if (p < 1 && el.isConnected) requestAnimationFrame(f); })(performance.now());
}

function show(i, x = innerWidth / 2, y = innerHeight * .6) {
	if (i < 0 || i >= S.length || i === at) return;
	timers.forEach(clearTimeout); timers = [];
	const s = S[i], old = cur, el = document.createElement('section');
	at = i; cur = el;
	el.className = 's in'; el.style.cssText = `--bg:${s.bg};--fg:${s.fg};--hi:${s.hi};--x:${x}px;--y:${y}px`;
	el.innerHTML = s.html();
	root.insertBefore(el, $('fx'));
	root.style.setProperty('--cf', s.fg);
	document.querySelector('meta[name=theme-color]')?.setAttribute('content', s.bg);
	setTimeout(() => root.querySelectorAll('.s').forEach(o => o !== cur && o.remove()), old ? 760 : 0);
	segs.forEach((g, j) => { g.className = j < i ? 'done' : j === i ? 'now' + (s.go && !calm ? '' : ' still') : ''; g.style.setProperty('--d', (s.go + (s.win ? 2.6 : 0)) + 's'); });
	root.querySelector('.nav.p').style.visibility = i ? '' : 'hidden';
	root.querySelector('.nav.n').style.visibility = i < S.length - 1 ? '' : 'hidden';
	if (s.init) s.init(el);
	const start = () => el.querySelectorAll('[data-n]').forEach(n => count(n, 350));
	if (s.win) later(() => { el.classList.add('won'); start(); burst(); pluck(5); say(el); }, 2600); else { start(); say(el); }
	if (s.rain) later(() => burst(1), 900);
	if (s.cheer) later(() => burst(), 700);
	fxTheme(s); hold();
}
const say = el => { $('say').textContent = (el.querySelector('.late') || el).innerText.replace(/\s+/g, ' ').slice(0, 400); };
const next = (x, y) => show(at + 1, x, y), back = (x, y) => show(at - 1, x, y);
root.querySelector('.bar').addEventListener('animationend', e => { if (e.target === segs[at]) next(); });

/* Touch: tap the left third to go back, anywhere else to go on; hold to pause; a bubble pops and nothing moves. */
let down = null;
root.addEventListener('pointerdown', e => {
	if (e.target.closest('button,.card,.crew')) return;
	down = { x: e.clientX, y: e.clientY, t: Date.now() }; held = true; hold();
});
addEventListener('pointerup', e => {
	if (!down) return;
	const d = down; down = null; held = false; hold();
	const dx = e.clientX - d.x, dy = e.clientY - d.y;
	if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) return dx < 0 ? next(innerWidth, e.clientY) : back(0, e.clientY);
	if (Math.hypot(dx, dy) > 14 || Date.now() - d.t > 350) return;
	if (popAt(e.clientX, e.clientY)) return;
	if (e.clientX < innerWidth * .3 && at) back(e.clientX, e.clientY); else if (at) next(e.clientX, e.clientY);
});
addEventListener('pointercancel', () => { down = null; held = false; hold(); });
addEventListener('keydown', e => {
	if (root.querySelector('.card')) { if (e.key === 'Escape') closeCard(); return; }
	if (e.key === 'ArrowRight') next(); else if (e.key === 'ArrowLeft') back(); else if (e.key === ' ' && !e.target.closest('button')) $('pse').click();
});
document.addEventListener('visibilitychange', () => { hold(); if (ctx) document.hidden ? ctx.suspend() : music && ctx.resume(); });
root.addEventListener('click', e => {
	const b = e.target.closest('button'); if (!b) return;
	if ('next' in b.dataset) next(e.clientX || undefined, e.clientY || undefined);
	else if ('again' in b.dataset) show(0);
	else if ('crew' in b.dataset) openCard(personCard(D.crew[b.dataset.crew]), b);
	else if ('year' in b.dataset) openCard(yearCard(), b);
	else if (b.matches('.nav.p')) back(0); else if (b.matches('.nav.n')) next(innerWidth);
	else if (b.id === 'pse') { paused = !paused; b.innerHTML = svg(paused ? 'play' : 'pause'); b.setAttribute('aria-label', paused ? 'Play' : 'Pause'); hold(); }
	else if (b.id === 'snd') toggleMusic();
});

/* Bubbles */
const fx = $('fx'), g = fx.getContext('2d');
let fw, fh, bubs = [], bits = [], want = 12, last = 0, pale = false, sprite, spriteDark;
function size() { const r = Math.min(2, devicePixelRatio || 1); fw = innerWidth; fh = innerHeight; fx.width = fw * r; fx.height = fh * r; g.setTransform(r, 0, 0, r, 0, 0); }
function makeSprite(rim) { // rim: blue edges for the two pale slides, where white ones vanish
	const s = document.createElement('canvas'); s.width = s.height = 200; const c = s.getContext('2d');
	let q = c.createRadialGradient(100, 100, 60, 100, 100, 96); q.addColorStop(0, rim + '00'); q.addColorStop(.8, rim + '1f'); q.addColorStop(1, rim + '99');
	c.fillStyle = q; c.beginPath(); c.arc(100, 100, 96, 0, 7); c.fill();
	c.lineCap = 'round'; c.lineWidth = 9;
	for (const [k, a, b] of [['#ffffffe6', 3.5, 4.3], ['#4cc9f099', .4, 1.1], ['#ff6b5780', 1.3, 1.9]]) { c.strokeStyle = k; c.beginPath(); c.arc(100, 100, 78, a, b); c.stroke(); }
	c.fillStyle = '#fff'; c.beginPath(); c.arc(62, 58, 7, 0, 7); c.fill();
	return s;
}
const newBub = y => ({ x: Math.random() * fw, y: y ?? fh + 60, r: 9 + Math.random() ** 2 * 34, v: 18 + Math.random() * 38, w: Math.random() * 7, a: 0 });
function fxTheme(s) { want = Math.min(s.bub ?? 8, 18); pale = s.bg === col.bone || s.bg === col.cream; bubs.length = Math.min(bubs.length, want); }
function burst(coins) {
	if (calm) return;
	const c = [col.sun, col.coral, col.mint, col.sky, col.bone, col.cobalt];
	for (let i = 0; i < (coins ? 34 : 110); i++) { const a = -Math.PI / 2 + (Math.random() - .5) * 2.2, v = 380 + Math.random() * 620;
		bits.push(coins ? { x: Math.random() * fw, y: -30 - Math.random() * fh * .7, vx: 0, vy: 160 + Math.random() * 160, c: '#fff3', s: 9 + Math.random() * 9, r: Math.random() * 7, k: 'coin', t: 4 } : { x: fw / 2, y: fh * .62, vx: Math.cos(a) * v * Math.min(1.3, fw / 620 + .4), vy: Math.sin(a) * v, c: c[i % 6], s: 5 + Math.random() * 8, r: Math.random() * 7, k: i % 3 ? 'rect' : 'dot', t: 3.2 }); }
}
function popAt(x, y) {
	const i = bubs.findIndex(b => Math.hypot(b.x - x, b.y - y) < Math.max(26, b.r + 8)); if (i < 0) return false;
	const b = bubs.splice(i, 1)[0]; pops++; pluck(1);
	for (let j = 0; j < 12; j++) { const a = j / 12 * 6.283; bits.push({ x: b.x + Math.cos(a) * b.r, y: b.y + Math.sin(a) * b.r, vx: Math.cos(a) * 120, vy: Math.sin(a) * 120, c: '#fff', s: 2 + b.r / 14, r: 0, k: 'dot', t: .45 }); }
	return true;
}
function frame(t) {
	const dt = Math.min(.05, (t - last) / 1000); last = t;
	g.clearRect(0, 0, fw, fh);
	if (bubs.length < want && Math.random() < dt * 5) bubs.push(newBub());
	for (const b of bubs) { b.y -= b.v * dt; b.x += Math.sin(t / 900 + b.w) * 14 * dt; b.a = Math.min(1, b.a + dt * 2); g.globalAlpha = b.a * .75; g.drawImage(pale ? spriteDark : sprite, b.x - b.r, b.y - b.r, b.r * 2, b.r * 2); }
	bubs = bubs.filter(b => b.y > -80); g.globalAlpha = 1;
	for (const p of bits) { p.t -= dt; if (p.k !== 'coin') { p.vy += (p.t > 3.3 ? 0 : 900) * dt * (p.c === '#fff' ? 0 : 1); p.vx *= 1 - dt; } p.x += p.vx * dt; p.y += p.vy * dt; p.r += dt * 5;
		g.fillStyle = p.c; g.globalAlpha = Math.max(0, Math.min(1, p.t * 2));
		if (p.k === 'dot') { g.beginPath(); g.arc(p.x, p.y, p.s / 2, 0, 7); g.fill(); }
		else if (p.k === 'coin') { g.save(); g.translate(p.x, p.y); g.scale(Math.abs(Math.cos(p.r)) * .9 + .1, 1); g.fillStyle = '#fff'; g.beginPath(); g.arc(0, 0, p.s, 0, 7); g.fill(); g.fillStyle = '#b87900'; g.font = `800 ${p.s * 1.3}px "Bricolage Grotesque"`; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('₦', 0, 1); g.restore(); }
		else { g.save(); g.translate(p.x, p.y); g.rotate(p.r); g.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2); g.restore(); } }
	g.globalAlpha = 1; bits = bits.filter(p => p.t > 0 && p.y < fh + 40);
	requestAnimationFrame(frame);
}

/* Cards to save: drawn once as a 1080 x 1920 picture, the size of a WhatsApp status. */
function sheet(bg, fg) {
	const c = document.createElement('canvas'); c.width = 1080; c.height = 1920; const x = c.getContext('2d');
	x.fillStyle = bg; x.fillRect(0, 0, 1080, 1920);
	for (const [a, b, r] of [[930, 250, 250], [1000, 760, 110], [800, 1010, 60], [960, 1620, 230], [690, 1800, 80], [640, 90, 60]]) x.drawImage(sprite, a - r, b - r, r * 2, r * 2);
	x.fillStyle = fg; x.textBaseline = 'alphabetic';
	const text = (t, X, y, s, w = 800, f = 'Bricolage Grotesque', max = 920) => { x.font = `${w} ${s}px "${f}", sans-serif`; while (x.measureText(t).width > max && s > 24) x.font = `${w} ${s -= 4}px "${f}", sans-serif`; x.fillText(t, X, y); return s; };
	text('1904 Wrapped', 80, 160, 64); text(String(D.year), 80, 226, 54, 400, 'DM Sans');
	return { c, x, text };
}
function personCard(p) {
	const [bg, fg] = tone[p.side], hi = p.side === 'both' ? col.cobalt : col.sun, { c, x, text } = sheet(bg, fg);
	text(p.name, 80, 600, 230); x.fillStyle = hi; text(p.title, 80, 690, 66); x.fillStyle = fg;
	const s = text(num(p.big[0]), 72, 1090, 380); text(p.big[1], 80, 1090 + Math.max(84, s * .26), 60, 700, 'DM Sans');
	p.facts.forEach((f, i) => { const y = 1340 + i * 130; x.globalAlpha = .85; text(f[0], 80, y, 38, 400, 'DM Sans'); x.globalAlpha = 1; text(f[1], 80, y + 58, 52, 700, 'DM Sans'); });
	text('1904 Solutions, Ifako-Ijaiye', 80, 1840, 38, 400, 'DM Sans');
	return { c, alt: `${p.name}, ${p.job}. ${p.title}. ${num(p.big[0])} ${p.big[1]}. ${p.facts.map(f => f.join(': ')).join('. ')}`, file: '1904-wrapped-' + p.name.toLowerCase().replace(/[^a-z]+/g, '-') };
}
function yearCard() {
	const { c, x, text } = sheet(col.cobalt, col.bone);
	recap.forEach((r, i) => { const y = 400 + i * 178; x.globalAlpha = .85; x.fillStyle = col.bone; text(r[0], 80, y, 40, 400, 'DM Sans'); x.globalAlpha = 1; x.fillStyle = i % 2 ? col.sun : col.bone; text(r[1], 80, y + 84, 92); });
	x.fillStyle = col.bone; text('1904 Solutions, Ifako-Ijaiye', 80, 1840, 38, 400, 'DM Sans');
	return { c, alt: recap.map(r => r.join(': ')).join('. '), file: '1904-wrapped-' + D.year };
}
let opener = null;
function openCard(k, from) {
	opener = from;
	k.c.toBlob(blob => {
		const file = new File([blob], k.file + '.png', { type: 'image/png' }), url = URL.createObjectURL(blob), can = !!navigator.canShare && navigator.canShare({ files: [file] });
		const el = document.createElement('div'); el.className = 'card'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', 'Your card');
		el.innerHTML = `<img alt="${esc(k.alt)}" src="${url}"><div class="row"><button class="btn">${can ? 'Share' : 'Save'}</button><button class="btn line">Close</button></div><p class="soft">Or press and hold the picture to save it.</p>`;
		const [go, shut] = el.querySelectorAll('button');
		go.onclick = () => { if (can) navigator.share({ files: [file] }).catch(() => {}); else { const a = document.createElement('a'); a.href = url; a.download = file.name; a.click(); } };
		shut.onclick = closeCard; el.onclick = e => { if (e.target === el) closeCard(); };
		root.append(el); hold(); go.focus({ preventScroll: true }); burst(); pluck(3);
	});
}
function closeCard() { const el = root.querySelector('.card'); if (!el) return; URL.revokeObjectURL(el.querySelector('img').src); el.remove(); hold(); opener?.focus({ preventScroll: true }); }

/* Music, made here, nothing to download. Off until asked for. */
let ctx = null, music = false, out, beat = 0, when = 0, tick = 0;
const f = n => 220 * 2 ** (n / 12);
function tone1(t, hz, len, vol, type = 'sine', to = hz) { const o = ctx.createOscillator(), v = ctx.createGain(); o.type = type; o.frequency.setValueAtTime(hz, t); o.frequency.exponentialRampToValueAtTime(to, t + len); v.gain.setValueAtTime(vol, t); v.gain.exponentialRampToValueAtTime(.001, t + len); o.connect(v).connect(out); o.start(t); o.stop(t + len); }
function shaker(t, vol) { const n = ctx.sampleRate * .05 | 0, b = ctx.createBuffer(1, n, ctx.sampleRate), d = b.getChannelData(0); for (let i = 0; i < n; i++) d[i] = (Math.random() * 2 - 1) * (1 - i / n) ** 2; const s = ctx.createBufferSource(), h = ctx.createBiquadFilter(), v = ctx.createGain(); h.type = 'highpass'; h.frequency.value = 6000; v.gain.value = vol; s.buffer = b; s.connect(h).connect(v).connect(out); s.start(t); }
function pluck(n) { if (music) for (let i = 0; i < n; i++) tone1(ctx.currentTime + i * .09, f([12, 15, 19, 22, 24][(pops + i) % 5]), .25, .16, 'triangle'); }
function schedule() {
	const step = 60 / 104 / 4;
	while (when < ctx.currentTime + .25) {
		const s = beat % 16, chord = [0, 0, 5, 3][Math.floor(beat / 16) % 4];
		if (s % 4 === 0) tone1(when, 130, .16, .5, 'sine', 45);
		if ([3, 6, 10, 14].includes(s)) tone1(when, f(chord - 12), .28, .3, 'sine', f(chord - 13));
		shaker(when, s % 2 ? .05 : .1);
		if ([0, 3, 6, 8, 11, 14].includes(s)) tone1(when, f(chord + [12, 15, 19, 24, 22, 19][[0, 3, 6, 8, 11, 14].indexOf(s)]), .3, .1, 'triangle');
		beat++; when += step;
	}
}
function toggleMusic() {
	if (!ctx) { ctx = new (window.AudioContext || window.webkitAudioContext)(); out = ctx.createDynamicsCompressor(); const v = ctx.createGain(); v.gain.value = .7; out.connect(v).connect(ctx.destination); }
	music = !music; clearInterval(tick);
	if (music) { ctx.resume(); when = ctx.currentTime + .05; tick = setInterval(schedule, 60); } else ctx.suspend();
	const b = $('snd'); b.innerHTML = svg(music ? 'on' : 'off'); b.setAttribute('aria-pressed', music); b.setAttribute('aria-label', music ? 'Turn music off' : 'Turn music on');
}

size(); sprite = makeSprite('#ffffff'); spriteDark = makeSprite('#1f4fd8');
addEventListener('resize', () => { size(); S[at]?.init?.(cur); });
if (!calm) { for (let i = 0; i < 16; i++) bubs.push(newBub(Math.random() * innerHeight)); requestAnimationFrame(frame); }
Promise.race([Promise.all(['800 40px "Bricolage Grotesque"', '400 16px "DM Sans"', '700 16px "DM Sans"'].map(x => document.fonts.load(x, 'A₦'))), new Promise(r => setTimeout(r, 2500))]).catch(() => {}).then(() => show(0));
}
