/* 1904 Wrapped: the story. Chapters, transitions, touch, and the posters people save.
   Data comes from #wr-data, music and the beat from wrapped-audio.js, motion from GSAP. One beat is 60/118 s and every
   chapter's timeline starts on one, so "at beat 8" below is also beat 8 in the music. */
{
const D = JSON.parse(document.getElementById('wr-data').textContent);
const W = D.wash, C = D.cafe, K = D.clock, AU = window.WrapAudio, B = AU.BEAT;
const root = document.getElementById('wr'), BASE = root.dataset.base || 'wrapped/', IMG = n => BASE + n + '.webp';
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
const col = { cobalt:'#1f4fd8', navy:'#0b1430', night:'#07090e', bone:'#f5f3ee', ink:'#14181f', sun:'#ffc21a', coral:'#ff5a43', mint:'#2fbf8f', sky:'#4cc9f0', cream:'#ffe6ae', cafe:'#16392f', gold:'#e9b949' };
AU.init(BASE + 'audio/');
gsap.ticker.lagSmoothing(0); // a slow frame must not push the picture behind the music

/* Words and numbers */
const esc = s => String(s).replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
const num = n => Number(n).toLocaleString('en-NG'), naira = n => '₦' + num(n);
const MON = ['January','February','March','April','May','June','July','August','September','October','November','December'];
const day = d => { const [, m, x] = d.split('-').map(Number); return x + ' ' + MON[m - 1]; };
const clock = m => ((Math.floor(m / 60) + 11) % 12 + 1) + ':' + String(m % 60).padStart(2, '0') + (m < 720 ? ' am' : ' pm');
const hour = h => ((h + 11) % 12 + 1) + (h < 12 ? ' am' : ' pm');
const list = a => a.length < 2 ? a.join('') : a.slice(0, -1).join(', ') + ' and ' + a[a.length - 1];
const peak = a => a.indexOf(Math.max(...a)), plural = (n, w) => n + ' ' + w + (n === 1 ? '' : 's');
const low = s => esc(s.toLowerCase());

/* Pictures. A menu item shows its own approved menu photo or, if it has none, its name: never another dish. */
const pic = name => D.photos?.[name] || '';
const dish = (name, cls = '', st = '') => pic(name) ? `<img class="dish ${cls}" style="${st}" src="${esc(pic(name))}" alt="${esc(name)}" draggable="false">` : `<span class="dish nopic ${cls}" style="${st}">${esc(name)}</span>`;
/* Photos of the models, in the colour we recorded most for that model. They show the model, not a customer's car. */
const CARS = { 'Toyota Camry': ['car-camry', 'Grey'], 'Toyota Corolla': ['car-corolla', 'Silver'], 'Toyota Highlander': ['car-highlander', 'Silver'], 'Lexus RX 350': ['car-rx350', 'Black'] };
const PAINT = { black:['black','#14161b'], silver:['silver','#aeb5bf'], grey:['grey','#6f7680'], white:['white','#ffffff'], blue:['blue','#2458d6'], gold:['gold','#c9a24b'], red:['red','#b91c16'], 'wine / burgundy':['wine','#6d1530'], 'navy blue':['navy','#17264f'], green:['green','#1f7a4a'], 'army green':['army','#59633a'], brown:['brown','#6a452a'] };
const paint = n => PAINT[n.toLowerCase()] || ['', '#8b93a0'];

/* Building blocks */
const ch = (t, cls = '') => `<span class="ln ${cls}" aria-label="${esc(t)}">${[...t].map(c => c === ' ' ? '<i class="sp"> </i>' : `<i class="c" aria-hidden="true">${esc(c)}</i>`).join('')}</span>`;
const wd = t => t.split(' ').map(w => `<span class="m"><i class="w">${esc(w)}</i></span>`).join(' ');
const odo = (v, cls = '') => `<span class="odo ${cls}" aria-label="${esc(v)}">${[...v].map(c => /\d/.test(c) ? `<span class="od" aria-hidden="true"><i data-d="${c}">${'01234567890123456789'.split('').map(x => `<b>${x}</b>`).join('')}</i></span>` : `<span class="os" aria-hidden="true">${c}</span>`).join('')}</span>`;
const roll = (tl, q, at, len = 4) => q.forEach((o, i) => { const d = +o.dataset.d; tl.fromTo(o, { yPercent: 0 }, { yPercent: -(10 + d) / 20 * 100, duration: B * (len + i * .5), ease: 'expo.out' }, at * B); });
const up = (tl, els, at, st = .06, more = {}) => tl.from(els, { yPercent: 115, duration: B * 1.5, ease: 'expo.out', stagger: st, ...more }, at * B);
const rise = (tl, els, at, more = {}) => tl.from(els, { y: 34, autoAlpha: 0, duration: B * 1.4, ease: 'expo.out', stagger: .09, ...more }, at * B);
const land = (tl, els, at, more = {}) => tl.from(els, { scale: 1.7, autoAlpha: 0, duration: B * .7, ease: 'expo.in', stagger: .05, ...more }, at * B - B * .7);
const snd = (tl, at, n, v, dip) => tl.call(() => AU.hit(n, v, dip), null, at * B);
const shake = (tl, el, at, p = 9) => calm || tl.fromTo(el, { x: 0, y: 0 }, { keyframes: [{ x: p, y: -p * .7 }, { x: -p * .7, y: p * .5 }, { x: p * .3, y: -p * .2 }, { x: 0, y: 0 }], duration: B * .6, ease: 'none' }, at * B);
const lead = (t, c = '') => `<p class="p ${c}">${t}</p>`, note = (t, c = '') => `<p class="note ${c}">${t}</p>`;
const scr = (n, c) => `<img class="scr ${c}" src="${IMG(n)}" alt="" draggable="false">`;

/* Chapters. m: music, len: beats on screen (0 waits for the person), wipe: how it arrives. */
const S = [];
const add = o => S.push(o);

/* Opening */
const flashes = [['fx', 'fx-burst', col.cobalt], ['dish', C.top[0][0], col.sun], ['car', 'car-rx350', '#aeb9c9'], ['dish', C.dishes[0][0], col.coral], ['dish', C.coffee[0], '#1d5344'], ['car', 'car-corolla-gold', col.cobalt], ['dish', (C.pastry[3] || C.pastry[0])[0], '#ff8fa3'], ['fx', 'fx-splash', col.navy]].filter(f => f[0] !== 'dish' || pic(f[1]));
add({ id: 'open', m: '', bg: col.navy, ink: col.bone, len: 0, bub: 7, imgs: () => [IMG('fx-drops'), IMG('car-camry')],
	html: () => `<div class="gate"><img class="drops" src="${IMG('fx-drops')}" alt="">
		<div class="ghost"><img src="${IMG('car-camry')}" alt=""><u></u></div>
		<div class="gtext"><img class="logo" src="${BASE}logo.png" alt="1904 Solutions"><h1><span class="yr">${ch('Wrapped')}</span><span class="yr sun">${ch(String(D.year))}</span></h1>
		<p class="p">Somebody here washed ${num(W.washers[0]?.n || 0)} cars. Somebody carried ${num(C.waiters[0]?.items || 0)} plates and cups. Let us find out who.</p>
		<div class="start"><button class="btn" data-start="1">Start with sound</button><button class="btn line" data-start="0">Start muted</button></div>
		<p class="note">Tap to move on, hold to pause.</p></div></div>
		<div class="ident" hidden>${flashes.map(f => `<div class="fl fl-${f[0]}" style="background:${f[2]}">${f[0] === 'dish' ? dish(f[1]) : f[0] === 'car' ? `<img class="fcar" src="${IMG(f[1])}" alt="">` : scr(f[1], 'cover')}</div>`).join('')}
		<div class="lock"><div class="lk1 fit" data-w=".94" data-h=".42">${ch('1904')}</div><div class="lk2 fit" data-w=".94" data-h=".2">${ch('Wrapped ' + D.year)}</div><p class="tag3"><span>Suds.</span> <span>Sips.</span> <span>Stars.</span></p>${scr('fx-wave', 'lwave')}</div></div>`,
	tl: (q, t, el) => { up(t, q('.gtext .c'), 0, .035); t.from(q('.logo'), { scale: 0, rotation: -200, duration: B * 3, ease: 'expo.out' }, 0); rise(t, q('.gtext .p,.start,.gtext .note'), 2);
		if (!calm) { gsap.to(q('.ghost u'), { xPercent: 340, duration: 3.4, ease: 'sine.inOut', repeat: -1, repeatDelay: 1.6 }); gsap.to(q('.drops'), { yPercent: -8, duration: 14, ease: 'none', repeat: -1, yoyo: true }); } } });

const film = () => Promise.all([IMG('fx-wave'), ...flashes.map(f => f[0] === 'dish' ? pic(f[1]) : IMG(f[1]))].map(loadImg));
function ident() { // the brand film after Start: one picture a beat, then the title on the first big downbeat
	const el = cur, q = gsap.utils.selector(el), t = gsap.timeline({ paused: true });
	el.querySelector('.ident').hidden = false; fit(el);
	const fl = q('.fl');
	gsap.set(q('.fl,.lock'), { autoAlpha: 0 });
	fl.forEach((f, i) => { const im = f.querySelector('img,.nopic'), car = f.classList.contains('fl-car'); t.set(f, { autoAlpha: 1 }, i * B); if (i) t.set(fl[i - 1], { autoAlpha: 0 }, i * B + .02);
		t.fromTo(im, car ? { xPercent: 60, scale: 1.1 } : { scale: f.classList.contains('fl-fx') ? 1.05 : 1.7, rotation: i % 2 ? 9 : -9 }, car ? { xPercent: -8, scale: 1.1, duration: B, ease: 'power3.out' } : { scale: f.classList.contains('fl-fx') ? 1.35 : 1.12, rotation: 0, duration: B, ease: 'power3.out' }, i * B);
		snd(t, i, ['spray', 'pour', 'swash', 'sizzle', 'clink', 'swash', 'thud', 'splash'][i % 8], .75); });
	const L = 8; t.set(q('.lock'), { autoAlpha: 1 }, L * B); t.set(fl, { autoAlpha: 0 }, L * B + .02);
	snd(t, L, 'impact', 1, .3); snd(t, L, 'splash', .8); shake(t, q('.lock'), L);
	t.from(q('.lk1 .c'), { yPercent: -130, duration: B, ease: 'back.out(1.3)', stagger: .04 }, L * B - B * .4);
	up(t, q('.lk2 .c'), L + 1, .025); t.from(q('.tag3 span'), { autoAlpha: 0, y: 24, duration: B, ease: 'expo.out', stagger: B }, (L + 3) * B);
	t.fromTo(q('.lwave'), { yPercent: 70 }, { yPercent: 8, duration: B * 3, ease: 'expo.out' }, L * B).to(q('.lwave'), { yPercent: 28, duration: B * 6, ease: 'sine.inOut' }, (L + 3) * B);
	t.call(() => fxBurst('foam'), null, L * B);
	return t;
}

/* How many washes */
{ const m = Object.entries(W.days).filter(([d]) => d.startsWith(D.year + '-12')), avg = Math.round(m.reduce((a, x) => a + x[1], 0) / Math.max(1, m.length));
add({ id: 'total', m: 'wash', bg: '#0b0f18', ink: col.bone, len: 17, wipe: 'water', bub: 9, imgs: () => [IMG('bg-suds'), IMG('fx-burst'), IMG('fx-wave')],
	html: () => `<div class="cover ph"><img src="${IMG('bg-suds')}" alt=""></div><div class="shade"></div><h2 class="h">${wd('We washed')}</h2>${scr('fx-burst', 'tb')}<div class="n fit" data-w=".95" data-h=".5">${odo(num(W.total))}</div>
		<div class="foot">${lead('times. Sedans, SUVs, buses, maruwas, a few bikes and the odd rug.')}${note('In December that was about ' + avg + ' for every day we opened.')}</div>`,
	tl: (q, t) => { t.fromTo(q('.ph img'), { scale: 1.32 }, { scale: 1.04, duration: B * 17, ease: 'sine.out' }, 0); up(t, q('.h .w'), 0); roll(t, q('.od i'), .5, 3); t.fromTo(q('.tb'), { scale: .5, autoAlpha: 0 }, { scale: 1.25, autoAlpha: .95, duration: B * 2, ease: 'expo.out' }, 4 * B).to(q('.tb'), { autoAlpha: .35, scale: 1.4, duration: B * 8, ease: 'sine.out' }, 6 * B);
		snd(t, 4, 'splash', .9, .25); snd(t, 4, 'impact', .55); t.fromTo(q('.n'), { scale: .9 }, { scale: 1, duration: B, ease: 'back.out(2.5)' }, 4 * B); rise(t, q('.foot p'), 6); } }); }

/* Car of the year */
{ const [top, ...rest] = W.models, c = CARS[top[0]], share = W.make[1] / W.total, tone = W.paint?.[top[0]], run = rest.filter(r => CARS[r[0]]).slice(0, 3), G = W.regular, gold = /corolla/i.test(G.car) && /gold/i.test(G.color);
const word = top[0].split(' ').slice(1).join(' ') || top[0];
add({ id: 'car', m: 'wash', bg: col.night, ink: col.bone, len: 29, wipe: 'slats', imgs: () => [c && IMG(c[0]), ...run.map(r => IMG(CARS[r[0]][0])), gold && IMG('car-corolla-gold')].filter(Boolean),
	html: () => `<div class="studio"></div><h2 class="h">${wd('The car we can wash with our eyes closed')}</h2>
		<div class="word fit" data-w=".96" data-h=".34">${ch(word.toUpperCase())}</div>
		<div class="hero">${c ? `<img class="refl" src="${IMG(c[0])}" alt=""><img class="sil" src="${IMG(c[0])}" alt=""><img class="sweep" src="${IMG(c[0])}" alt=""><img class="real" src="${IMG(c[0])}" alt="${esc((tone ? tone[0] + ' ' : '') + top[0])}"><b class="flare"></b>` : ''}</div>
		<div class="cbox"><div class="cnt"><b>${num(top[1])}</b><span>${esc(top[0])}s washed.${tone && c && tone[0] === c[1] ? ` Most of all in ${low(tone[0])}: ${num(tone[1])} of them.` : ''}</span></div>
		<div class="run">${run.map(r => `<div><img src="${IMG(CARS[r[0]][0])}" alt="${esc(r[0])}"><b>${num(r[1])}</b><span>${esc(r[0])}</span></div>`).join('')}</div>
		<div class="story">${gold && G.n > 3 ? `<img src="${IMG('car-corolla-gold')}" alt="Gold Toyota Corolla">` : ''}<p class="p">${esc(W.make[0])} alone was ${num(W.make[1])} washes${share > .5 ? ', more than every other brand put together' : ''}.${G.n > 3 ? ` One ${low(G.color)} ${esc(G.car)} came back ${G.n} times. You know yourself.` : ''}</p></div>
		${note('Photos show the model, not a customer’s car.', 'cap')}</div>`,
	tl: (q, t) => { up(t, q('.h .w'), 0, .05); t.from(q('.sil'), { autoAlpha: 0, duration: B * 3 }, 0);
		t.set(q('.real,.refl,.word,.flare'), { autoAlpha: 0 }, 0); t.fromTo(q('.sweep'), { '--s': '-30%' }, { '--s': '130%', duration: B * 3.6, ease: 'sine.inOut' }, 3.4 * B); snd(t, 3.4, 'gleam', .9);
		const L = 8; snd(t, L, 'impact', .95, .3); t.set(q('.real'), { autoAlpha: 1 }, L * B); t.set(q('.sil,.sweep'), { autoAlpha: 0 }, L * B + .05); t.to(q('.refl'), { autoAlpha: .3, duration: B }, L * B);
		t.fromTo(q('.hero'), { scale: 1.12 }, { scale: 1, duration: B * 2.5, ease: 'expo.out' }, L * B); t.fromTo(q('.flare'), { autoAlpha: 1, scale: .3 }, { autoAlpha: 0, scale: 2.4, duration: B * 2, ease: 'power2.out' }, L * B);
		t.set(q('.word'), { autoAlpha: 1 }, L * B); t.from(q('.word .c'), { yPercent: 100, duration: B * 1.2, ease: 'expo.out', stagger: .04 }, L * B); t.to(q('.h'), { autoAlpha: 0, y: -20, duration: B * .5 }, (L - .5) * B);
		t.to(q('.studio'), { opacity: 1, duration: B }, L * B); rise(t, q('.cnt'), L + 1);
		q('.run>div').forEach((e, i) => { t.from(e, { x: 160, autoAlpha: 0, duration: B * 1.3, ease: 'expo.out' }, (14 + i) * B); snd(t, 14 + i, 'swash', .55); }); rise(t, q('.story'), 18); rise(t, q('.cap'), 18); } }); }

/* Colour of the year */
{ const cs = W.colors, max = cs[0][1], order = cs.slice(0, 6).reverse();
add({ id: 'paint', m: 'wash', bg: '#cfd6de', ink: col.ink, len: 24, wipe: 'iris', imgs: () => cs.map(c => paint(c[0])[0] && IMG('paint-' + paint(c[0])[0])).filter(Boolean),
	html: () => `<div class="room"></div><h2 class="h">${wd(cs[0][0] + ' cars ran this town')}</h2><div class="pw"><div class="pname" aria-hidden="true"></div></div>
		<div class="pcar" role="img" aria-label="A car shown in the colour named below"><img class="pa" alt=""><img class="pb" alt=""><b></b></div>
		<p class="pl p" aria-live="off"></p>
		<div class="pal" role="group" aria-label="Every colour we recorded">${cs.map((c, i) => `<button data-paint="${i}" aria-label="${esc(c[0])}, ${num(c[1])} washes"><i style="--h:${c[1] / max * 100}%;background:${paint(c[0])[1]}"><em>${num(c[1])}</em></i><span>${esc(c[0].split(' /')[0])}</span></button>`).join('')}</div>`,
	still: el => setPaint(el, 0, 0),
	tl: (q, t, el) => { up(t, q('.h .w'), 9, .05); t.from(q('.pal i'), { scaleY: 0, duration: B * 1.6, ease: 'expo.out', stagger: B / 4 }, .5 * B); t.from(q('.pal em,.pal span'), { autoAlpha: 0, duration: B, stagger: B / 8 }, B);
		setPaint(el, cs.indexOf(order[0]), 0); order.forEach((c, i) => i && t.call(() => { setPaint(el, cs.indexOf(c), i === order.length - 1 ? .5 : .34); if (i < order.length - 1) AU.hit('swash', .6); }, null, (i * 1.5 + .5) * B));
		snd(t, 8, 'impact', .8, .3); t.fromTo(q('.pcar'), { scale: 1.08 }, { scale: 1, duration: B * 1.4, ease: 'expo.out' }, 8 * B); } }); }
function setPaint(el, i, s = .4) { // drives the new coat across the car behind a bar of light
	const c = W.colors[i], [f, hex] = paint(c[0]), a = el.querySelector('.pa'), b = el.querySelector('.pb'), bar = el.querySelector('.pcar b'), nm = el.querySelector('.pname');
	el.querySelectorAll('.pal button').forEach((x, k) => x.classList.toggle('on', k === i));
	el.querySelector('.pl').innerHTML = `<b>${esc(c[0])}</b>, ${num(c[1])} washes${i === 0 && W.colors[2] ? `. ${esc(W.colors[1][0])} chased with ${num(W.colors[1][1])} and ${low(W.colors[2][0])} with ${num(W.colors[2][1])}.` : '.'}`;
	nm.textContent = c[0].split(' /')[0]; nm.style.color = hex; fitOne(nm, .96, .24);
	const pale = /white|silver/i.test(c[0]); gsap.to(el.querySelector('.room'), { backgroundColor: pale ? '#7f8b9b' : '#d3dae2', duration: s || .01 }); el.classList.toggle('pale', pale);
	if (!f) return;
	gsap.killTweensOf([b, bar]); if (b.src) a.src = b.src; b.src = IMG('paint-' + f); if (!a.getAttribute('src')) a.src = b.src;
	if (!s || calm) { gsap.set(b, { clipPath: 'inset(-5% 0% -5% 0%)' }); return; }
	gsap.fromTo(b, { clipPath: 'inset(-5% 100% -5% 0%)' }, { clipPath: 'inset(-5% 0% -5% 0%)', duration: s, ease: 'power2.inOut' }); gsap.fromTo(bar, { left: '0%', autoAlpha: 1 }, { left: '100%', duration: s, ease: 'power2.inOut' }); gsap.to(bar, { autoAlpha: 0, duration: .12, delay: s });
}

/* The three awards share one stage: a question in the dark, a guess, a drum roll, a winner. */
function award(o) {
	const win = o.rows[0], max = win[1], names = o.rows.map(r => r[0]).slice(0, 5).sort();
	add({ id: 'award ' + o.id, m: 'tense', bg: '#05070c', ink: col.bone, len: 0, wipe: 'dark', quiz: 1, after: 22, bub: 0, imgs: o.imgs, win: win[0],
		html: () => `<div class="hall"><i class="beam b1"></i><i class="beam b2"></i>${o.dark || ''}<h2 class="q">${wd(o.q)}</h2><div class="opts" role="group" aria-label="Your guess">${names.map(n => `<button data-guess="${esc(n)}">${esc(n)}</button>`).join('')}</div><button class="skip" data-guess="">Just tell me</button></div>
			<div class="won" style="--a:${o.bg};--f:${o.ink};--m:${o.hi}">${o.art || ''}<div class="said p"></div><h2 class="t">${wd(o.title)}</h2><div class="name fit" data-w=".88" data-h=".3">${ch(win[0])}</div>
			<div class="score"><div class="n">${o.big ? odo(o.big) : ''}</div>${lead(o.text)}</div><ol class="board">${o.rows.slice(0, 3).map((r, i) => `<li style="--p:${r[1] / max * 100}%"><i></i><span>${esc(r[0])}${r[2] ? `<small>${esc(r[2])}</small>` : ''}</span><b>${esc(r[3] || num(r[1]))}</b></li>`).join('')}</ol>${o.extra ? note(o.extra) : ''}</div>`,
		tl: (q, t) => { gsap.set(q('.won'), { autoAlpha: 0 }); up(t, q('.q .w'), 0, .06); t.from(q('.opts button'), { autoAlpha: 0, scale: .8, duration: B * .8, ease: 'back.out(1.6)', stagger: B / 2 }, 2 * B); q('.opts button').forEach((_, i) => snd(t, 2 + i / 2, 'tick', .5)); rise(t, q('.skip'), 6);
			if (!calm) { gsap.fromTo(q('.b1'), { rotation: -26 }, { rotation: 8, duration: B * 8, ease: 'sine.inOut', repeat: -1, yoyo: true }); gsap.fromTo(q('.b2'), { rotation: 24 }, { rotation: -10, duration: B * 8, ease: 'sine.inOut', repeat: -1, yoyo: true }); } o.idle?.(q); },
		reveal: (q, t, guess) => { const op = q('.opts button'), L = 4, w = op.findIndex(b => b.dataset.guess === win[0]);
			snd(t, 0, 'roll', 1, .5); t.to(q('.q,.skip'), { autoAlpha: .25, duration: B * .5 }, 0); const hops = 12; for (let i = 0; i < hops; i++) t.call(() => op.forEach((b, k) => b.classList.toggle('hot', k === (i === hops - 1 ? w : (i * 2 + 1) % op.length))), null, B * L * (1 - Math.pow(1 - i / hops, 1.35)));
			t.set(q('.hall'), { autoAlpha: 0 }, L * B); t.set(q('.won'), { autoAlpha: 1 }, L * B); snd(t, L, 'impact', 1, .2); snd(t, L + 1, 'reward', .8);
			t.fromTo(q('.won'), { clipPath: 'circle(0% at 50% 34%)' }, { clipPath: 'circle(140% at 50% 34%)', duration: B * 1.1, ease: 'expo.out' }, L * B); t.set(q('.won'), { clipPath: 'none' }, (L + 1.2) * B);
			t.from(q('.name .c'), { yPercent: 120, rotation: 8, duration: B * 1.2, ease: 'back.out(1.5)', stagger: .045 }, L * B); shake(t, q('.name'), L); t.call(() => fxBurst('confetti'), null, L * B);
			const s = q('.said')[0]; s.textContent = guess ? guess === win[0] ? 'You called it.' : `You said ${guess}. Close.` : ''; rise(t, s, L + 1); up(t, q('.t .w'), L + 1); roll(t, q('.score .od i'), L + 1.5, 2.5); rise(t, q('.score .p'), L + 4);
			t.from(q('.board li'), { x: -60, autoAlpha: 0, duration: B, ease: 'expo.out', stagger: B / 2 }, (L + 6) * B); t.from(q('.board i'), { scaleX: 0, duration: B * 2, ease: 'expo.out', stagger: B / 2 }, (L + 6) * B); rise(t, q('.won>.note'), L + 9); o.go?.(q, t, L); } });
}
if (W.washers.length > 2) { const a = W.washers[0];
award({ id: 'suds', q: 'Who washed the most cars this year?', title: 'Captain Suds is', rows: W.washers.map(w => [w.name, w.n, plural(w.days, 'day')]), bg: col.coral, ink: col.ink, hi: col.sun, big: num(a.n), text: `washes. ${a.best[1]} of them in one day, ${day(a.best[0])}. Somebody check on those arms.`,
	imgs: () => [IMG('bg-wheel'), IMG('fx-burst')], dark: `<div class="cover dim"><img src="${IMG('bg-wheel')}" alt=""></div>`, art: scr('fx-burst', 'asplash'), go: (q, t, L) => { snd(t, L, 'splash', .7); t.fromTo(q('.asplash'), { scale: .5, autoAlpha: 0 }, { scale: 1.2, autoAlpha: 1, duration: B * 2, ease: 'expo.out' }, L * B); } }); }

/* The busiest day */
{ const m = W.cars[0].slice(0, 7), [y, mo] = m.split('-').map(Number), lead0 = (new Date(y, mo - 1, 1).getDay() + 6) % 7, len = new Date(y, mo, 0).getDate(), target = +W.cars[0].slice(8);
add({ id: 'day', m: 'wash', bg: '#0fa3a3', ink: col.ink, len: 21, wipe: 'water', bub: 5, imgs: () => [IMG('fx-wave')],
	html: () => `<h2 class="h">${wd('The day the hose never rested')}</h2><div class="cal" role="img" aria-label="${MON[mo - 1]} calendar, ${day(W.cars[0])} marked">${['M', 'T', 'W', 'T', 'F', 'S', 'S'].map(x => `<em>${x}</em>`).join('')}${'<span></span>'.repeat(lead0)}${Array.from({ length: len }, (_, i) => { const n = W.days[m + '-' + String(i + 1).padStart(2, '0')] || 0; return `<div data-d="${i + 1}" style="--z:${(n / W.cars[1]).toFixed(3)}"><b>${i + 1}</b><small>${n || ''}</small></div>`; }).join('')}</div>
		<div class="big"><div class="bd"><span class="fit" data-w=".84" data-h=".44">${ch(String(target))}</span><span class="bm fit" data-w=".88" data-h=".15">${ch(MON[mo - 1])}</span></div><div class="tick45">${'<i></i>'.repeat(Math.min(80, W.cars[1]))}</div>${lead(`<b>${num(W.cars[1])} washes</b> before closing. The car wash has not had a busier day.`)}</div>`,
	still: el => gsap.set(el.querySelector('.big'), { autoAlpha: 1 }),
	tl: (q, t, el) => { up(t, q('.h .w'), 0); t.from(q('.cal div'), { scale: 0, duration: B * .8, ease: 'back.out(1.7)', stagger: B / 10 }, B); const cells = q('.cal div'), path = [3, 9, 17, 24, 19, 11, 14].filter(x => x <= len && x !== target); path.forEach((d, i) => { t.call(() => { cells.forEach(c => c.classList.toggle('hot', +c.dataset.d === d)); AU.hit('tick', .8); }, null, (4.5 + i / 2) * B); });
		const L = 8; t.call(() => cells.forEach(c => c.classList.toggle('hot', +c.dataset.d === target)), null, L * B); snd(t, L, 'thud', 1);
		const g = q('.big')[0]; t.set(g, { autoAlpha: 0 }, 0); t.add(() => { const c = cells[target - 1].getBoundingClientRect(), r = el.getBoundingClientRect(); gsap.fromTo(g, { autoAlpha: 1, clipPath: `inset(${c.top - r.top}px ${r.right - c.right}px ${r.bottom - c.bottom}px ${c.left - r.left}px round 14px)` }, { clipPath: 'inset(0px 0px 0px 0px round 0px)', duration: calm ? .01 : B * 1.2, ease: 'expo.inOut' }); }, (L + 1) * B);
		snd(t, L + 1, 'wipe', 1); snd(t, L + 2, 'impact', .8, .25); up(t, q('.bd .c'), L + 1.6, .05); t.from(q('.tick45 i'), { scale: 0, duration: B * .5, ease: 'back.out(2)', stagger: B * 4 / W.cars[1] }, (L + 3) * B); rise(t, q('.big .p'), L + 6); } }); }

/* The cafe opens */
{ const seen = [...new Set([...C.top.map(x => x[0]), ...C.dishes.map(x => x[0]), ...C.pastry.map(x => x[0]), ...C.drinks.map(x => x[0])])].filter(pic), pile = [C.dishes[2], C.pastry[2], C.dishes[0], C.drinks[1], C.pastry[0], C.top[0], C.pastry[3], C.coffee].filter(Boolean).map(x => x[0]).filter((x, i, a) => seen.includes(x) && a.indexOf(x) === i);
add({ id: 'cafe', m: 'cafe', bg: col.cafe, ink: col.bone, len: 21, wipe: 'coffee', imgs: () => [...pile.map(pic), IMG('fx-steam')],
	html: () => `<div class="glow"></div><h2 class="h">${wd('Then the cafe opened')}</h2><div class="n fit" data-w=".88" data-h=".27">${odo(num(C.orders))}</div><div class="cp">${lead(`orders since ${day(C.opened)}, and <b>${num(C.items)}</b> things carried from the counter to somebody’s hand.`)}</div><div class="pile">${pile.map((n, i) => dish(n, 'p' + i)).join('')}</div>${scr('fx-steam', 'st1')}${scr('fx-steam', 'st2')}`,
	tl: (q, t) => { up(t, q('.h .w'), 0); q('.pile .dish').forEach((e, i) => { t.from(e, { y: -innerHeight * .9, rotation: (i % 2 ? 1 : -1) * 40, duration: B * .9, ease: 'power2.in' }, (1 + i / 2) * B); t.fromTo(e, { scaleY: .93, scaleX: 1.05 }, { scaleY: 1, scaleX: 1, duration: B * .8, ease: 'elastic.out(1,.5)' }, (1.9 + i / 2) * B); snd(t, 1.9 + i / 2, i % 3 === 1 ? 'clink' : 'thud', i % 3 === 1 ? .5 : .7); });
		roll(t, q('.od i'), 5, 3); snd(t, 8, 'impact', .5); rise(t, q('.cp .p'), 8); t.fromTo(q('.scr'), { autoAlpha: 0, y: 40 }, { autoAlpha: .55, y: -60, duration: B * 10, ease: 'sine.out', stagger: B * 2 }, 6 * B); snd(t, 7, 'steam', .7); } }); }

/* Nothing sold like */
{ const [a, b] = C.top, w = a[0].split(' ').sort((x, y) => y.length - x.length)[0].toUpperCase(), fruit = /pineapple/i.test(a[0]);
add({ id: 'fan', m: 'cafe', bg: '#ffb800', ink: col.ink, len: 23, wipe: 'slats', imgs: () => [pic(a[0]), pic(b[0]), pic('Bottled Water'), IMG('fx-burst'), fruit && IMG('pineapple')].filter(Boolean),
	html: () => `<div class="rows" aria-hidden="true">${[0, 1, 2, 3, 4].map(i => `<div class="${i === 2 ? 'on' : ''}">${`<span>${esc(w)}</span>`.repeat(4)}</div>`).join('')}</div>${scr('fx-burst', 'fb')}${fruit ? `<img class="pin i1" src="${IMG('pineapple')}" alt=""><img class="pin i2" src="${IMG('pineapple')}" alt=""><img class="pin i3" src="${IMG('pineapple')}" alt="">` : ''}
		<h2 class="h">${wd('Nothing sold like')}<span class="sub">${wd(a[0])}</span></h2>${dish(a[0], 'hero')}<div class="badge"><b>${num(a[1])}</b><span>sold</span></div>
		<div class="base"><div class="second">${dish(b[0])}<p><b>${esc(b[0])}</b> came second with ${num(b[1])}.</p></div><div class="second water">${dish('Bottled Water')}<p>Bottled water sold ${num(C.water)}, but water is not allowed to win.</p></div></div>`,
	tl: (q, t) => { q('.rows div').forEach((e, i) => { t.fromTo(e, { xPercent: i % 2 ? -22 : 0 }, { xPercent: i % 2 ? 0 : -22, duration: B * 23, ease: 'none' }, 0); }); t.from(q('.rows div'), { autoAlpha: 0, duration: B * .4, stagger: B / 2 }, 0); up(t, q('.h .w'), 0);
		t.from(q('.hero'), { yPercent: 130, rotation: -14, duration: B * 1.5, ease: 'back.out(1.25)' }, 2.6 * B); t.fromTo(q('.fb'), { scale: .4, autoAlpha: 0 }, { scale: 1.15, autoAlpha: 1, duration: B * 1.4, ease: 'expo.out' }, 3.6 * B); t.to(q('.fb'), { autoAlpha: .5, scale: 1.25, duration: B * 6 }, 5 * B); snd(t, 3.4, 'splash', .8, .25); snd(t, 4.5, 'pour', .7);
		t.from(q('.pin'), { scale: 0, rotation: -160, duration: B * 2, ease: 'back.out(1.4)', stagger: B / 2 }, 4 * B); t.to(q('.pin'), { rotation: '+=30', duration: B * 17, ease: 'none' }, 6 * B); t.to(q('.hero'), { y: -12, rotation: 1.5, duration: B * 4, ease: 'sine.inOut', yoyo: true, repeat: 3 }, 6 * B);
		land(t, q('.badge'), 8, { rotation: 40 }); snd(t, 8, 'impact', .75, .25); q('.second').forEach((e, i) => { t.from(e, { yPercent: 160, duration: B * 1.2, ease: 'expo.out' }, (11 + i * 2) * B); }); snd(t, 13.4, 'clink', .5); } }); }

/* The bar */
{ const o = [3, 1, 0, 2, 4].filter(i => C.drinks[i]), mx = C.drinks[0][1];
add({ id: 'bar', m: 'cafe', bg: '#0a1c3a', ink: col.bone, len: 19, wipe: 'iris', imgs: () => [...C.drinks.map(d => pic(d[0])), IMG('fx-drops')].filter(Boolean),
	html: () => `<img class="drops" src="${IMG('fx-drops')}" alt=""><div class="counter"></div><h2 class="h">${wd(C.barista ? `${C.barista} and the bar poured` : 'The bar poured')}</h2><div class="n fit" data-w=".62" data-h=".2">${odo(num(C.bar))}</div>${lead(`drinks. When it was coffee, it was usually ${/^[aeiou]/i.test(C.coffee[0]) ? 'an' : 'a'} <b>${low(C.coffee[0])}</b>.`, 'bp')}
		<ol class="pour">${o.map((i, k) => `<li style="--s:${(.52 + .48 * Math.sqrt(C.drinks[i][1] / mx)).toFixed(3)};--z:${9 - i}" data-r="${i}">${dish(C.drinks[i][0])}<b>${num(C.drinks[i][1])}</b><span>${esc(C.drinks[i][0].replace(/^Fresh /, ''))}</span></li>`).join('')}</ol>`,
	tl: (q, t) => { t.fromTo(q('.drops'), { scale: 1.2 }, { scale: 1, duration: B * 19, ease: 'none' }, 0); up(t, q('.h .w'), 0); roll(t, q('.od i'), 1, 3); snd(t, 1, 'pour', .9); rise(t, q('.bp'), 4); const li = q('.pour li'); [4, 3, 2, 1, 0].forEach((r, k) => { const e = li.find(x => +x.dataset.r === r); if (!e) return; const at = 5 + k + (r ? 0 : .5); t.from(e.querySelector('.dish'), { yPercent: 120, autoAlpha: 0, duration: B * 1.3, ease: 'back.out(1.2)' }, at * B); t.from(e.querySelectorAll('b,span'), { autoAlpha: 0, y: 16, duration: B * .8 }, (at + .6) * B); snd(t, at + .5, r ? 'clink' : 'impact', r ? .45 : .6); }); } }); }

/* The kitchen */
{ const [a, ...r] = C.dishes;
add({ id: 'kitchen', m: 'kitchen', bg: '#d6351f', ink: '#fff6e6', len: 23, wipe: 'slats', imgs: () => [...C.dishes.slice(0, 4).map(d => pic(d[0])), pic(C.side[0]), IMG('fx-mist')].filter(Boolean),
	html: () => `<div class="heat"></div>${dish(a[0], 'plate')}${scr('fx-mist', 'mist')}<h2 class="h">${wd('Plates out of the kitchen')}</h2><div class="n fit" data-w=".8" data-h=".3">${odo(num(C.plates))}</div>
		<div class="want"><h3 class="fit" data-w=".88" data-h=".11">${ch(a[0])}</h3>${lead(`Most wanted, ${num(a[1])} times. ${esc(C.side[0])} tagged along on ${num(C.side[1])}.`)}</div>
		<div class="trio">${[...r.slice(0, 3), C.side].filter(x => x && x[0]).slice(0, 4).map(d => `<div>${dish(d[0])}<b>${num(d[1])}</b><span>${esc(d[0])}</span></div>`).join('')}</div>${C.cooks.length ? note(`Take a bow: ${esc(list(C.cooks))}.`, 'bow') : ''}`,
	tl: (q, t) => { up(t, q('.h .w'), 0); roll(t, q('.od i'), .5, 3); t.from(q('.plate'), { xPercent: 120, rotation: 150, duration: B * 2.4, ease: 'expo.out' }, 2 * B); t.to(q('.plate'), { rotation: -10, duration: B * 18, ease: 'none' }, 4.4 * B); snd(t, 3.6, 'thud', 1); snd(t, 4, 'sizzle', 1, .15); t.fromTo(q('.mist'), { autoAlpha: 0, y: 60 }, { autoAlpha: .6, y: -80, duration: B * 9, ease: 'sine.out' }, 4 * B);
		up(t, q('.want .c'), 7, .02); snd(t, 8, 'impact', .55); rise(t, q('.want .p'), 8.5); t.from(q('.trio>div'), { y: 120, autoAlpha: 0, duration: B * 1.2, ease: 'back.out(1.3)', stagger: B }, 11 * B); [0, 1, 2, 3].forEach(i => snd(t, 11.6 + i, 'thud', .6)); rise(t, q('.bow'), 16); } }); }

/* Pastry */
{ const [a, ...r] = C.pastry;
add({ id: 'pastry', m: 'kitchen', bg: col.cream, ink: '#3b1d08', len: 21, wipe: 'slats', imgs: () => C.pastry.slice(0, 5).map(d => pic(d[0])).filter(Boolean),
	html: () => `<div class="disc"></div><h2 class="h">${wd('The small chops hall of fame')}</h2><div class="word fit" data-w=".96" data-h=".3">${ch(a[0].toUpperCase())}</div>${dish(a[0], 'pie')}<div class="badge"><b>${num(a[1])}</b><span>sold</span></div>
		<div class="shelf">${r.slice(0, 3).map(d => `<div>${dish(d[0])}<p><b>${num(d[1])}</b><span>${esc(d[0])}</span></p></div>`).join('')}</div>${lead(`The pastry nobody could leave alone. The kitchen baked <b>${num(C.baked)}</b> pastries in all.`, 'bk')}`,
	tl: (q, t) => { t.from(q('.disc'), { scale: 0, duration: B * 2, ease: 'expo.out' }, 0); up(t, q('.h .w'), 0); const L = 4; t.from(q('.pie'), { y: -innerHeight, rotation: -35, duration: B * 1.4, ease: 'power3.in' }, (L - 1.4) * B); t.fromTo(q('.pie'), { scaleY: .86, scaleX: 1.08 }, { scaleY: 1, scaleX: 1, duration: B * 1.6, ease: 'elastic.out(1,.45)' }, L * B); snd(t, L, 'impact', .8, .25); t.call(() => fxBurst('crumb'), null, L * B);
		t.from(q('.word .c'), { yPercent: 110, duration: B * 1.1, ease: 'expo.out', stagger: .035 }, L * B); land(t, q('.badge'), L + 2, { rotation: -40 }); snd(t, L + 2, 'thud', .9); q('.shelf>div').forEach((e, i) => { t.from(e, { x: innerWidth * .6, rotation: 20, duration: B * 1.4, ease: 'back.out(1.1)' }, (L + 4 + i) * B); snd(t, L + 4.7 + i, 'thud', .55); }); rise(t, q('.bk'), L + 8); } }); }

/* Top waiter */
if (C.waiters.length > 1) { const a = C.waiters[0], tray = C.dishes.slice(0, 3).map(d => d[0]).filter(pic);
award({ id: 'tray', q: 'Whose tray never got a rest?', title: 'Tray commander of the year', rows: C.waiters.map(w => [w.name, w.n, plural(w.days, 'day')]), bg: col.cobalt, ink: col.bone, hi: col.sun, big: num(a.n), text: `orders served and ${num(a.items)} items carried, in ${a.days} days on the floor.`,
	imgs: () => tray.map(pic), dark: `<div class="tray">${tray.map((n, i) => dish(n, 'y' + i)).join('')}</div>`, idle: q => calm || gsap.to(q('.tray .dish'), { y: -14, duration: B * 2, ease: 'sine.inOut', repeat: -1, yoyo: true, stagger: B / 2 }) }); }

/* The record keepers */
if (C.cashier[1] && W.logger[1]) { const slip = (cls, head, name, n, unit, what) => `<div class="slip ${cls}"><div class="paper"><p class="sh">${head}</p><div class="sn" style="--l:${Math.max(6, name.length)}">${esc(name)}</div><div class="srow">${what.map(x => `<span>${esc(x[0])}</span><span>${esc(x[1])}</span>`).join('')}</div><div class="st"><span>${unit}</span><b>${num(n)}</b></div><div class="code"></div></div></div>`;
add({ id: 'slips', m: 'cafe', bg: '#1b2230', ink: col.bone, len: 19, wipe: 'dark',
	html: () => `<h2 class="h">${wd('If they did not write it down, it did not happen')}</h2>${lead('The two people behind most of the numbers you are looking at.', 'slead')}<div class="slips">${slip('s1', '1904 Cafe', C.cashier[0], C.cashier[1], 'Sales rung up', [['Till', 'Cafe counter'], ['All cafe orders', num(C.orders)]])}${slip('s2', '1904 Car Wash', W.logger[0], W.logger[1], 'Washes logged', [['Log', 'Car wash'], ['All washes', num(W.total)]])}</div>`,
	tl: (q, t) => { up(t, q('.h .w'), 0, .045); rise(t, q('.slead'), 3); [0, 1].forEach(i => { const p = q('.paper')[i], at = 4 + i * 4; t.fromTo(p, { yPercent: -101 }, { yPercent: 0, duration: B * 3, ease: 'steps(14)' }, at * B); snd(t, at + 2.8, 'till', .8, .15); t.from(p.querySelector('.st b'), { scale: 1.8, autoAlpha: 0, duration: B * .5, ease: 'expo.in' }, (at + 3) * B); snd(t, at + 3.5, 'thud', .7); }); } }); }

/* Rush hours */
{ const hs = Array.from({ length: 14 }, (_, i) => i + 8), wp = peak(W.hours), cp = peak(C.hours), mx = Math.max(W.hours[wp], C.hours[cp]);
add({ id: 'rush', m: 'wash', bg: '#ff9e4a', ink: col.bone, len: 19, wipe: 'iris',
	html: () => `<div class="sky a"></div><div class="sky b"></div><div class="sunny"></div><h2 class="h">${wd(`${hour(wp)} belongs to the car wash`)}</h2>${lead(`The cafe gets its rush first, at ${hour(cp)}: ${num(C.hours[cp])} orders in that hour across the year. By ${hour(wp)} the hose takes over with ${num(W.hours[wp])} washes.`, 'rp')}
		<div class="chart" role="img" aria-label="By hour of the day. Cafe orders peak at ${hour(cp)} with ${C.hours[cp]}. Washes peak at ${hour(wp)} with ${W.hours[wp]}."><div class="key"><span class="kc">Cafe orders</span><span class="kw">Washes</span></div><div class="cols">${hs.map(h => `<div><i class="cc ${h === cp ? 'pk' : ''}" style="--h:${C.hours[h] / mx * 100}%">${h === cp ? `<b>${C.hours[h]}</b>` : ''}</i><i class="cw ${h === wp ? 'pk' : ''}" style="--h:${W.hours[h] / mx * 100}%">${h === wp ? `<b>${W.hours[h]}</b>` : ''}</i><span>${(h + 11) % 12 + 1}</span></div>`).join('')}</div><div class="ax"><span>am</span><span>pm</span></div></div>`,
	tl: (q, t) => { t.fromTo(q('.sky.b'), { opacity: 0 }, { opacity: 1, duration: B * 8, ease: 'sine.in' }, 2 * B); t.fromTo(q('.sunny'), { xPercent: -130, yPercent: 20 }, { xPercent: 130, duration: B * 10, ease: 'none' }, 0); t.to(q('.sunny'), { keyframes: { yPercent: [20, -60, 260] }, duration: B * 10, ease: 'none' }, 0); t.to(q('.sunny'), { opacity: 0, duration: B * 2 }, 8 * B);
		up(t, q('.h .w'), 0); t.from(q('.cc'), { scaleY: 0, duration: B, ease: 'back.out(1.4)', stagger: B / 2 }, B); t.from(q('.cw'), { scaleY: 0, duration: B, ease: 'back.out(1.4)', stagger: B / 2 }, 1.5 * B); hs.forEach((_, i) => i % 2 || snd(t, 1 + i / 2, 'tick', .35)); snd(t, 1 + (wp - 8) / 2 + 1, 'thud', 1); t.from(q('.cols b'), { autoAlpha: 0, scale: 0, duration: B * .8, ease: 'back.out(2)' }, 8 * B); rise(t, q('.rp'), 9); } }); }

/* The most money */
add({ id: 'money', m: 'drop', bg: '#0a0a0c', ink: col.bone, len: 19, wipe: 'flash',
	html: () => `<div class="ray"></div><h2 class="h">${wd('The most money in one day')}</h2><div class="n fit" data-w=".95" data-h=".26">${odo(naira(C.money[1]))}</div>${lead(`The cafe did it on <b>${day(C.money[0])}</b> with ${num(C.money[2])} orders.${C.money[0] === W.cars[0] ? ' The same day the car wash broke its own record for cars. What a day.' : ''}`, 'mp')}
		<div class="mw"><p>Best day at the car wash</p><b>${naira(W.money[1])}</b><p>${day(W.money[0])}, ${num(W.money[2])} washes</p></div>`,
	tl: (q, t) => { up(t, q('.h .w'), 0); roll(t, q('.od i'), .5, 3); snd(t, .5, 'till', .7); const L = 6; snd(t, L, 'impact', .9, .25); snd(t, L, 'reward', .5); t.fromTo(q('.n'), { scale: .94 }, { scale: 1, duration: B, ease: 'back.out(2.4)' }, L * B); t.fromTo(q('.ray'), { scale: .2, autoAlpha: 0 }, { scale: 1, autoAlpha: 1, duration: B * 2, ease: 'expo.out' }, L * B); if (!calm) t.to(q('.ray'), { rotation: 40, duration: B * 14, ease: 'none' }, L * B); t.call(() => fxBurst('gold'), null, L * B); rise(t, q('.mp'), L + 1); t.from(q('.mw'), { yPercent: 130, duration: B * 1.6, ease: 'expo.out' }, (L + 4) * B); snd(t, L + 4, 'swash', .7); } });

/* Punctuality */
if (K.ontime.length) { const a = K.ontime[0], ok = K.ontime.filter(o => o.on === o.days), e = K.early, T = a.avg;
const dial = c => `<svg class="${c}" viewBox="0 0 300 300" aria-hidden="true"><circle cx="150" cy="150" r="146" fill="none" stroke="currentColor" stroke-width="2" opacity=".4"/>${Array.from({ length: 60 }, (_, i) => `<path d="M150 ${i % 5 ? 14 : 10}V${i % 5 ? 20 : 30}" stroke="currentColor" stroke-width="${i % 5 ? 1.5 : 5}" transform="rotate(${i * 6} 150 150)"/>`).join('')}<path class="hh" d="M150 162V84" stroke="currentColor" stroke-width="9" stroke-linecap="round"/><path class="mh" d="M150 168V42" stroke="currentColor" stroke-width="5" stroke-linecap="round"/><path class="sh" d="M150 176V26" stroke="${col.coral}" stroke-width="2"/><circle cx="150" cy="150" r="7" fill="${col.coral}"/></svg>`;
award({ id: 'time', q: 'Who never made the clock wait?', title: 'Most punctual', rows: K.ontime.map(x => [x.name, x.on, '', `${x.on} of ${x.days}`]), bg: col.sky, ink: col.ink, hi: col.sun, big: `${a.on}/${a.days}`, text: `mornings on time.${ok.length > 1 && a.on === a.days ? ` ${esc(list(ok.slice(1).map(o => o.name)))} ${ok.length > 2 ? 'were' : 'was'} never late either.` : ''}`,
	extra: e ? `Early bird: <b>${esc(e.name)}</b>, usually in by ${clock(e.avg)}, and once at ${clock(e.min)}.` : '', dark: dial('dial'), art: dial('dial2'),
	idle: q => { gsap.set(q('.hh'), { rotation: T / 2, svgOrigin: '150 150' }); gsap.set(q('.mh'), { rotation: T * 6 % 360, svgOrigin: '150 150' }); if (!calm) gsap.to(q('.sh'), { rotation: 360, svgOrigin: '150 150', duration: B * 60, ease: 'steps(60)', repeat: -1 }); },
	go: (q, t, L) => { if (!calm) { t.fromTo(q('.dial .hh'), { rotation: T / 2 - 360 }, { rotation: T / 2, svgOrigin: '150 150', duration: B * L, ease: 'power2.in' }, 0); t.fromTo(q('.dial .mh'), { rotation: T * 6 % 360 - 2160 }, { rotation: T * 6 % 360, svgOrigin: '150 150', duration: B * L, ease: 'power2.in' }, 0); } } }); }

/* Everybody */
const TEAM = p => p.job === 'Washer' ? 'Car wash' : /chef|cook|kitchen/i.test(p.job) ? 'Kitchen' : /wait|barista|cashier|supervisor/i.test(p.job) ? 'Cafe floor' : 'Office';
const HUE = { 'Car wash': [col.cobalt, col.bone, col.sun], Kitchen: ['#d6351f', '#fff6e6', col.sun], 'Cafe floor': [col.cafe, col.bone, col.sun], Office: [col.sun, col.ink, col.cobalt] };
add({ id: 'crew', m: 'cafe', bg: col.bone, ink: col.ink, len: 0, wipe: 'iris', imgs: () => [],
	html: () => { const teams = ['All', ...new Set(D.crew.map(TEAM))]; return `<h2 class="h">${wd('Now find your own')}</h2>${lead('Tap your name. Save the card, post it, make noise.', 'cq')}<div class="find"><input id="who" type="search" placeholder="Search a name" aria-label="Search a name" autocomplete="off">${teams.map((x, i) => `<button data-team="${x}" aria-pressed="${!i}">${x}</button>`).join('')}</div>
		<div class="roster">${D.crew.map((p, i) => { const t = TEAM(p), [b, f, h] = HUE[t]; return `<button data-crew="${i}" data-t="${t}" data-s="${esc((p.name + ' ' + p.job).toLowerCase())}" style="--b:${b};--f:${f};--h:${h}"><b>${esc(p.name)}</b><span>${esc(p.job)}</span><em>${num(p.big[0])}</em></button>`; }).join('')}<p class="none" hidden>Nobody by that name. Try a shorter spelling.</p></div><div class="fin"><button class="btn dark" data-next>Finish</button></div>`; },
	tl: (q, t) => { up(t, q('.h .w'), 0); rise(t, q('.cq,.find,.fin'), 1); t.from(q('.roster button').slice(0, 14), { y: 50, autoAlpha: 0, duration: B, ease: 'back.out(1.4)', stagger: B / 8, clearProps: 'transform,translate,rotate,scale,opacity,visibility' }, 2 * B); } });

/* The end */
const recap = [['Washes', num(W.total)], ['Most cars washed', W.washers[0]?.name], ['Car of the year', W.models[0][0]], ['Best seller', C.top[0][0]], ['Top pastry', C.pastry[0][0]], ['Top waiter', C.waiters[0]?.name], ['Most punctual', K.ontime[0]?.name], ['Best day', naira(C.money[1])]].filter(r => r[1]);
{ const fr = [[col.night, 'car', CARS[W.models[0][0]]?.[0], num(W.total)], [col.coral, 'fx', 'fx-burst', W.washers[0]?.name], ['#ffb800', 'dish', C.top[0][0], num(C.top[0][1])], ['#d6351f', 'dish', C.dishes[0][0], num(C.plates)], [col.cream, 'dish', C.pastry[0][0], num(C.baked)], [col.cobalt, 'dish', C.dishes[2]?.[0], C.waiters[0]?.name], [col.sky, '', '', K.ontime[0]?.name], ['#0a0a0c', '', '', naira(C.money[1])]].filter(f => f[3]);
add({ id: 'end', m: 'finale', bg: col.cobalt, ink: col.bone, len: 0, wipe: 'flash', bub: 9, imgs: () => fr.map(f => f[1] === 'dish' ? pic(f[2]) : f[2] && IMG(f[2])).filter(Boolean),
	html: () => `<div class="reel">${fr.map(f => `<div style="background:${f[0]};color:${[col.coral, '#ffb800', col.cream, col.sky].includes(f[0]) ? col.ink : col.bone}">${f[1] === 'dish' ? dish(f[2]) : f[1] === 'car' && f[2] ? `<img class="fcar" src="${IMG(f[2])}" alt="">` : f[1] === 'fx' ? scr(f[2], 'cover') : ''}<span class="fit" data-w=".94" data-h=".4">${ch(f[3])}</span></div>`).join('')}</div>
		<div class="bye"><img class="logo" src="${BASE}logo.png" alt="1904 Solutions"><div class="fit" data-w=".94" data-h=".22">${ch('See you in')}</div><div class="fit sun" data-w=".94" data-h=".34">${ch(String(D.year + 1))}</div></div>
		<div class="last"><h2 class="h">${wd('That was us. Thank you.')}</h2>${pops > 4 ? lead(`You also popped ${pops} bubbles, which nobody asked you to do.`) : ''}<div class="sum">${recap.map((r, i) => `<div><span>${esc(r[0])}</span><b>${esc(r[1])}</b></div>`).join('')}</div><div class="fin"><button class="btn" data-year>Save this</button><button class="btn line" data-again>Watch again</button></div></div>`,
	tl: (q, t) => { gsap.set(q('.reel>div,.bye,.last'), { autoAlpha: 0 }); const f = q('.reel>div'), L = f.length * 2; f.forEach((e, i) => { const at = i * 2; t.set(e, { autoAlpha: 1 }, at * B); t.from(e.querySelectorAll('.c'), { yPercent: 115, duration: B * .8, ease: 'expo.out', stagger: .025 }, at * B); const im = e.querySelector('img,.nopic'); im && t.fromTo(im, { scale: 1.35, rotation: i % 2 ? 7 : -7 }, { scale: 1, rotation: 0, duration: B * 2, ease: 'expo.out' }, at * B); snd(t, at, i % 2 ? 'swash' : 'thud', .7); });
		t.call(() => AU.play('sting', AU.toBeat(.01)), null, (L - .3) * B); const H = L + 4; t.set(f, { autoAlpha: 0 }, H * B); t.set(q('.bye'), { autoAlpha: 1 }, H * B); t.from(q('.bye .c'), { yPercent: 120, duration: B * 1.3, ease: 'back.out(1.3)', stagger: .04 }, H * B); t.from(q('.bye .logo'), { scale: 0, rotation: -360, duration: B * 3, ease: 'expo.out' }, H * B); snd(t, H, 'reward', .6); t.call(() => fxBurst('confetti'), null, H * B); t.call(() => fxBurst('confetti'), null, (H + 2) * B);
		t.to(q('.bye'), { autoAlpha: 0, scale: 1.1, duration: B }, (H + 7) * B); t.set(q('.last'), { autoAlpha: 1 }, (H + 7.5) * B); up(t, q('.last .h .w'), H + 7.5); t.from(q('.sum>div'), { scale: .7, autoAlpha: 0, duration: B, ease: 'back.out(1.5)', stagger: B / 4 }, (H + 8.5) * B); rise(t, q('.last>.p,.last .fin'), H + 11); t.call(() => AU.play('cafe', .1), null, (H + 9) * B); } }); }

/* ---------------------------------------------------------------- Player */
const icon = { pause: '<path d="M9 5v14M15 5v14"/>', play: '<path d="M8 5l11 7-11 7z"/>', off: '<path d="M4 9v6h4l5 4V5L8 9zM17 9l5 6M22 9l-5 6"/>', on: '<path d="M4 9v6h4l5 4V5L8 9zM17 9a4 4 0 010 6M19.5 6.5a8 8 0 010 11"/>', back: '<path d="M15 5l-7 7 7 7"/>', fwd: '<path d="M9 5l7 7-7 7"/>' };
const svg = k => `<svg viewBox="0 0 24 24" aria-hidden="true">${icon[k]}</svg>`;
root.innerHTML = `<div id="wp" aria-hidden="true"></div><canvas id="fx" aria-hidden="true"></canvas><div class="bar" role="progressbar" aria-label="Chapter" aria-valuemin="1" aria-valuemax="${S.length}">${S.map(() => '<i><b></b></i>').join('')}</div><div class="top"><button id="snd" aria-label="Turn sound on" aria-pressed="false">${svg('off')}</button><button id="pse" aria-label="Pause">${svg('pause')}</button></div><button class="nav p" aria-label="Back">${svg('back')}</button><button class="nav n" aria-label="Next">${svg('fwd')}</button><p class="sr" aria-live="polite" id="say"></p>`;
const segs = [...root.querySelectorAll('.bar b')], $ = id => document.getElementById(id), wp = $('wp');
let at = -1, cur = null, tl = null, prog = null, pend = null, pops = 0, pressed = false, paused = false, asked = false, started = false, turn = 0;

/* Big words are sized to the screen: as wide as data-w, never taller than data-h. */
function fitOne(e, w, h) {
	const st = getComputedStyle(e), fw = parseFloat(st.getPropertyValue('--fw')) || 1, fh = parseFloat(st.getPropertyValue('--fh')) || 1;
	// The heading font draws small sizes wider than large ones, so measure again at the size just chosen.
	const m = document.createRange(), tw = root.clientWidth * w * fw, top = root.clientHeight * h * fh / .86; let s = 100;
	for (let k = 0; k < 3; k++) { e.style.fontSize = s + 'px'; m.selectNodeContents(e); s = Math.max(24, Math.min(s * tw / Math.max(1, e.scrollWidth, m.getBoundingClientRect().width), top)); }
	e.style.fontSize = s.toFixed(1) + 'px';
}
const fit = el => el.querySelectorAll('.fit').forEach(e => { if (e.offsetParent !== null || e.getClientRects().length) fitOne(e, +e.dataset.w, +e.dataset.h); });

const loads = {};
const loadImg = u => loads[u] ||= new Promise(ok => { const i = new Image(); i.onload = () => (i.decode ? i.decode() : Promise.resolve()).catch(() => {}).then(() => ok(i)); i.onerror = () => { delete loads[u]; ok(null); }; i.src = u; });
const cap = (p, ms) => Promise.race([p, new Promise(r => setTimeout(r, ms))]);
const warm = i => { const s = S[i]; if (!s) return Promise.resolve(); if (s.m) AU.fetch(s.m); if (s.quiz) AU.fetch('drop'); return Promise.all((s.imgs?.() || []).map(loadImg)); };
root.addEventListener('error', e => { const i = e.target; if (i.tagName !== 'IMG') return; if (i.classList.contains('dish')) { const n = document.createElement('span'); n.className = i.className + ' nopic'; n.style.cssText = i.style.cssText; n.textContent = i.alt; i.replaceWith(n); } else i.style.visibility = 'hidden'; }, true);

/* Transitions: cover the old chapter by the next beat, then let go. */
function wipe(kind, wait, s, x, y) {
	wp.innerHTML = ''; const t = gsap.timeline(); let off;
	if (calm || !wait) return { t, off: () => {} };
	const d = Math.max(.2, wait), mk = (c, st = '') => { const e = document.createElement('div'); e.className = c; e.style.cssText = st; wp.append(e); return e; };
	if (kind === 'water') { const e = mk('ww'); e.innerHTML = `<img src="${IMG('fx-wave')}" alt="">`; t.fromTo(e, { y: '118%' }, { y: '0%', duration: d, ease: 'power2.in' }); off = () => gsap.to(e, { y: '-145%', duration: B * 1.5, ease: 'power2.out', onComplete: () => e.remove() }); AU.hit('spray', .9, .15); }
	else if (kind === 'coffee') { const e = mk('wc'), m = mk('wm'); m.innerHTML = `<img src="${IMG('fx-milk')}" alt="">`; t.fromTo(e, { scale: 0 }, { scale: 1, duration: d, ease: 'power2.in' }).fromTo(m, { yPercent: 60, autoAlpha: 0 }, { yPercent: 0, autoAlpha: .9, duration: d }, 0); off = () => { gsap.to(m, { autoAlpha: 0, yPercent: 40, duration: B }); gsap.to(e, { yPercent: 130, duration: B * 1.6, ease: 'power3.inOut', onComplete: () => wp.replaceChildren() }); }; AU.hit('pour', 1, .15); }
	else if (kind === 'slats') { const c = [s.bg, s.ink, s.bg, col.sun, s.bg], es = c.map((k, i) => mk('wsl', `left:${i * 20 - 2}%;background:${k}`)); t.fromTo(es, { yPercent: i => i % 2 ? 110 : -110 }, { yPercent: 0, duration: d * .72, ease: 'power3.in', stagger: d * .07 }); off = () => gsap.to(es, { yPercent: i => i % 2 ? -110 : 110, duration: B * 1.1, ease: 'power3.inOut', stagger: .03, onComplete: () => es.forEach(e => e.remove()) }); AU.hit('wipe', 1); }
	else if (kind === 'iris') { const e = mk('wi', `background:${s.bg}`); t.fromTo(e, { clipPath: `circle(0px at ${x}px ${y}px)` }, { clipPath: `circle(${Math.hypot(innerWidth, innerHeight)}px at ${x}px ${y}px)`, duration: d, ease: 'power2.in' }); off = () => gsap.to(e, { autoAlpha: 0, duration: .22, onComplete: () => e.remove() }); AU.hit('wipe', .9); }
	else if (kind === 'flash') { const e = mk('wi', 'background:#fff'); t.fromTo(e, { autoAlpha: 0 }, { autoAlpha: 1, duration: .1 }, d - .1); off = () => gsap.to(e, { autoAlpha: 0, duration: B, ease: 'power2.out', onComplete: () => e.remove() }); }
	else { const e = mk('wi', 'background:#05070c'); t.fromTo(e, { autoAlpha: 0 }, { autoAlpha: 1, duration: d, ease: 'power2.in' }); off = () => gsap.to(e, { autoAlpha: 0, duration: B, ease: 'power1.out', onComplete: () => e.remove() }); AU.hit('steam', .5); }
	return { t, off };
}

function drop(el) { el.ctx?.kill(); gsap.killTweensOf(el.querySelectorAll('*')); el.remove(); }
function stop() { pend?.kill(); tl?.kill(); prog?.kill(); pend = tl = prog = null; AU.clear(); bits = []; }
function clockBar(beats, i = at) { prog?.kill(); if (!beats || calm) return; prog = gsap.fromTo(segs[i], { scaleX: 0 }, { scaleX: 1, duration: beats * B, ease: 'none', onComplete: () => go(at + 1) }); }

/* Shows chapter i. Everything the last one started is cancelled first, so quick taps never pile up. */
function go(i, x = innerWidth / 2, y = innerHeight * .6) {
	if (i < 0 || i >= S.length || i === at) return;
	stop(); const my = ++turn, s = S[i], olds = [...root.querySelectorAll('.sc')].filter(e => e === cur || e.style.visibility !== 'hidden'), el = document.createElement('section');
	root.querySelectorAll('.sc').forEach(e => olds.includes(e) || drop(e));
	at = i; asked = false; el.className = 'sc sc-' + s.id.replace('award ', 'award aw-'); el.style.cssText = `--bg:${s.bg};--ink:${s.ink};visibility:hidden`; el.innerHTML = s.html(); root.insertBefore(el, wp);
	const first = !olds.length, wait = first || calm ? 0 : AU.toBeat(.34), w = wipe(first ? '' : s.wipe, wait, s, x, y);
	if (s.m) AU.play(s.m, wait); const rdy = warm(i); let ok = false; rdy.then(() => ok = true);
	segs.forEach((g, j) => { gsap.killTweensOf(g); gsap.set(g, { scaleX: j < i || j === i && (!s.len || calm) ? 1 : 0, opacity: j === i && !s.len ? .55 : 1 }); });
	root.querySelector('.bar').setAttribute('aria-valuenow', i + 1);
	const begin = async () => {
		if (!ok) { root.classList.add('wait'); await cap(rdy, 6000); root.classList.remove('wait'); if (my !== turn) return; }
		root.classList.remove('wait'); olds.forEach(drop); cur = el; el.style.visibility = ''; root.style.setProperty('--ui', s.ink); document.querySelector('meta[name=theme-color]')?.setAttribute('content', s.bg);
		root.querySelector('.nav.p').hidden = !i; root.querySelector('.nav.n').hidden = !i || i === S.length - 1; root.classList.toggle('gated', !i && !started); root.classList.toggle('lit', s.ink === col.ink || s.ink === '#3b1d08');
		fit(el); el.ctx = gsap.context(() => { tl = gsap.timeline({ paused: true }); s.tl(gsap.utils.selector(el), tl, el); }, el);
		if (calm) { tl.progress(1, true); s.still?.(el); } else roll0(tl);
		w.off(); want = s.bub || 0; clockBar(s.len); say(el); warm(i + 1).then(() => my === turn && warm(i + 2));
	};
	if (wait) pend = gsap.delayedCall(wait, begin); else begin();
}
const say = el => { $('say').textContent = `${at + 1} of ${S.length}. ` + [...(el.querySelector('.won')?.style.visibility === 'inherit' ? el.querySelector('.won') : el.querySelector('.hall,.gtext') || el).querySelectorAll('h1,h2,h3,.p,.note,[aria-label],.word')].filter(e => !e.closest('[aria-hidden]') && !e.parentElement.closest('h1,h2,h3')).map(e => e.getAttribute('aria-label') || [...e.querySelectorAll('[aria-label]')].map(x => x.getAttribute('aria-label')).join(' ') || e.textContent).join('. ').replace(/\s+/g, ' ').slice(0, 500); };
/* Starts a chapter exactly on the audio clock: a call that comes a few ms after the beat joins that far in, a late one waits for the next beat. */
function roll0(t) { const e = AU.pos, ph = e > 0 ? e % B : 0; t.time(ph < B * .6 ? Math.max(.001, ph) : .001); if (ph < B * .6) t.play(); else pend = gsap.delayedCall(B - ph, () => roll0(t)); }
const next = (x, y) => { const s = S[at]; if (s.quiz && !asked) return guess(''); go(at + 1, x, y); }, back = (x, y) => go(at - 1, x, y);

function guess(name) {
	const s = S[at]; if (!s.quiz || asked || !tl || !cur || !cur.isConnected || cur.style.visibility === 'hidden') return; asked = true;
	const el = cur, my = turn, L = 4, q = gsap.utils.selector(el), wait = calm ? 0 : AU.toBeat(.05);
	tl.progress(1, true); el.querySelectorAll('[data-guess]').forEach(b => { b.disabled = true; b.classList.toggle('mine', !!name && b.dataset.guess === name); });
	pend = gsap.delayedCall(wait, () => { if (my !== turn) return; const v = el.querySelector('.won'); v.style.visibility = 'inherit'; v.style.opacity = 1; fit(el); el.ctx.add(() => { tl = gsap.timeline({ paused: true }); s.reveal(q, tl, name); });
		AU.play('drop', calm ? 0 : L * B); if (calm) { tl.progress(1, true); gsap.set(q('.hall'), { autoAlpha: 0 }); gsap.set(v, { autoAlpha: 1, clipPath: 'none' }); } else roll0(tl);
		gsap.delayedCall(calm ? 0 : L * B, () => { if (my !== turn) return; root.style.setProperty('--ui', el.querySelector('.won').style.getPropertyValue('--f')); say(el); want = 0; });
		if (!calm) { gsap.set(segs[at], { opacity: 1 }); clockBar(L + s.after); } });
}

async function begin(sound, btn) {
	if (started) return; started = true; btn.textContent = 'Getting ready'; btn.setAttribute('aria-busy', 'true');
	if (sound) { await cap(AU.sound(true), 2500); icons(); }
	await cap(Promise.all([film(), AU.on ? Promise.all([AU.fetch('intro'), AU.fetch('sfx')]) : 0]), 7000);
	root.classList.remove('gated'); if (calm) return go(1);
	AU.play('intro', .12); if (AU.on) AU.hit('tick', .01); // decodes the effects before the first one is due
	pend = gsap.delayedCall(AU.on ? .2 : .12, () => { gsap.to(cur.querySelector('.gate'), { autoAlpha: 0, duration: .15 }); tl?.kill(); const p = AU.on ? AU.toBeat(0) : 0; pend = gsap.delayedCall(p, () => { cur.ctx.add(() => { tl = ident(); }); roll0(tl); }); gsap.set(segs[0], { opacity: 1 }); clockBar(20, 0); });
	warm(1); warm(2); AU.fetch('wash');
}
const icons = () => { const b = $('snd'), v = AU.on; b.innerHTML = svg(v ? 'on' : 'off'); b.setAttribute('aria-pressed', v); b.setAttribute('aria-label', v ? 'Turn sound off' : 'Turn sound on'); };

/* Hold, pause and a hidden tab stop picture and sound together, so nothing is waiting to burst out afterwards. */
function hold() { const v = pressed || paused || document.hidden; root.classList.toggle('hold', v); gsap.globalTimeline.paused(v); AU.hold(v); }
let down = null, longT = 0;
root.addEventListener('pointerdown', e => { if (AU.on && AU.state !== 'running' && !paused) AU.level()?.resume(); if (e.target.closest('button,input,.card,.roster,.find') || root.classList.contains('gated')) return; down = { x: e.clientX, y: e.clientY }; longT = setTimeout(() => { pressed = true; hold(); }, 230); });
addEventListener('pointerup', e => {
	if (!down) return; const d = down, was = pressed; down = null; clearTimeout(longT); pressed = false; if (was) return hold();
	const dx = e.clientX - d.x, dy = e.clientY - d.y;
	if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) return dx < 0 ? next(innerWidth, e.clientY) : back(0, e.clientY);
	if (Math.hypot(dx, dy) > 14 || paused || popAt(e.clientX, e.clientY)) return;
	if (e.clientX < innerWidth * .3) back(e.clientX, e.clientY); else if (S[at].len || S[at].quiz && asked || !at) next(e.clientX, e.clientY);
});
addEventListener('pointercancel', () => { down = null; clearTimeout(longT); if (pressed) { pressed = false; hold(); } });
addEventListener('contextmenu', e => { if (!e.target.closest('.card')) e.preventDefault(); });
addEventListener('keydown', e => {
	if (root.querySelector('.card')) { if (e.key === 'Escape') closeCard(); return; }
	if (e.target.matches?.('input') || root.classList.contains('gated')) return;
	if (e.key === 'ArrowRight') next(); else if (e.key === 'ArrowLeft') back(); else if (e.key === 'm') $('snd').click(); else if (e.key === ' ' && !e.target.closest('button')) { e.preventDefault(); $('pse').click(); }
});
document.addEventListener('visibilitychange', hold);
root.addEventListener('click', async e => {
	const b = e.target.closest('button'); if (!b) return; const d = b.dataset;
	if (d.start) begin(d.start === '1', b);
	else if ('guess' in d) guess(d.guess);
	else if (d.paint) { tl?.progress(1, true); prog?.kill(); prog = null; gsap.set(segs[at], { scaleX: 1, opacity: .55 }); setPaint(cur, +d.paint); AU.hit('swash', .7); }
	else if (d.team) { cur.querySelectorAll('[data-team]').forEach(x => x.setAttribute('aria-pressed', x === b)); sift(); }
	else if (d.crew) openCard(D.crew[d.crew], b);
	else if ('year' in d) openCard(null, b);
	else if ('next' in d) next(e.clientX || undefined, e.clientY || undefined);
	else if ('again' in d) go(1);
	else if (b.matches('.nav.p')) back(0); else if (b.matches('.nav.n')) next(innerWidth);
	else if (b.id === 'pse') { paused = !paused; b.innerHTML = svg(paused ? 'play' : 'pause'); b.setAttribute('aria-label', paused ? 'Play' : 'Pause'); hold(); }
	else if (b.id === 'snd') { await AU.sound(!AU.on); icons(); }
});
root.addEventListener('input', e => { if (e.target.id === 'who') sift(); });
function sift() { const t = cur.querySelector('[data-team][aria-pressed=true]').dataset.team, w = $('who').value.trim().toLowerCase(); let n = 0; cur.querySelectorAll('[data-crew]').forEach(b => { const v = (t === 'All' || b.dataset.t === t) && b.dataset.s.includes(w); b.hidden = !v; n += v; }); cur.querySelector('.none').hidden = !!n; }

/* ---------------------------------------------------------------- Bubbles, confetti, foam */
const fx = $('fx'), g = fx.getContext('2d');
let fw, fh, bubs = [], bits = [], want = 0, last = 0, sprite;
function size() { const r = Math.min(2, devicePixelRatio || 1); fw = root.clientWidth; fh = root.clientHeight; fx.width = fw * r; fx.height = fh * r; g.setTransform(r, 0, 0, r, 0, 0); }
function makeSprite() { // a soap bubble: clear middle, bright rim, a window reflection and a thin colour film
	const s = document.createElement('canvas'); s.width = s.height = 240; const c = s.getContext('2d');
	let q = c.createRadialGradient(120, 120, 60, 120, 120, 116); q.addColorStop(0, '#ffffff00'); q.addColorStop(.72, '#ffffff14'); q.addColorStop(.93, '#ffffff66'); q.addColorStop(1, '#ffffff10'); c.fillStyle = q; c.beginPath(); c.arc(120, 120, 116, 0, 7); c.fill();
	c.lineCap = 'round'; c.filter = 'blur(3px)'; for (const [k, w, r, a, b] of [['#7ff0ff88', 9, 104, .2, 1.3], ['#ff9ad588', 8, 100, 1.2, 2.2], ['#ffe08a77', 7, 106, 2.1, 3], ['#ffffffd0', 13, 92, 3.6, 4.35]]) { c.strokeStyle = k; c.lineWidth = w; c.beginPath(); c.arc(120, 120, r, a, b); c.stroke(); }
	c.fillStyle = '#ffffffc8'; c.beginPath(); c.ellipse(158, 176, 15, 7, -.8, 0, 7); c.fill(); return s;
}
const newBub = y => ({ x: Math.random() * fw, y: y ?? fh + 60, r: 12 + Math.random() ** 2 * 40, v: 20 + Math.random() * 34, w: Math.random() * 7, a: 0 });
function fxBurst(kind) {
	if (calm) return; const u = Math.min(1.35, fw / 620 + .45), add = (n, f) => { for (let i = 0; i < n; i++) bits.push(f(i)); };
	const party = ['#ffc21a', '#ffe08a', '#c98d12', '#ffffff', '#1f4fd8', '#4cc9f0'];
	if (kind === 'confetti') for (const side of [-.04, 1.04]) add(46, i => { const a = -Math.PI / 2 + (side < .5 ? 1 : -1) * (.18 + Math.random() * .62), v = 620 + Math.random() * 760; return { x: fw * side, y: fh * .82, vx: Math.cos(a) * v * u, vy: Math.sin(a) * v, c: party[i % 6], s: 7 + Math.random() * 7, r: Math.random() * 7, q: 4 + Math.random() * 8, k: 'strip', t: 3.6, f: 760, d: 1.5 }; });
	if (kind === 'gold') add(54, i => ({ x: Math.random() * fw, y: -20 - Math.random() * fh * .7, vx: 0, vy: 90 + Math.random() * 120, c: party[i % 3], s: 5 + Math.random() * 5, r: Math.random() * 7, q: 3 + Math.random() * 5, k: 'strip', t: 6, f: 0, d: 0 }));
	if (kind === 'foam') add(70, () => { const a = Math.random() * 6.283, v = 200 + Math.random() * 640; return { x: fw / 2, y: fh * .5, vx: Math.cos(a) * v * u, vy: Math.sin(a) * v, c: '#ffffff', s: 2 + Math.random() * 6, r: 0, q: 0, k: 'dot', t: 1.4, f: 620, d: 1.8 }; });
	if (kind === 'crumb') add(60, i => { const a = -Math.PI * Math.random(), v = 120 + Math.random() * 460; return { x: fw / 2 + (Math.random() - .5) * fw * .5, y: fh * .56, vx: Math.cos(a) * v, vy: Math.sin(a) * v, c: ['#d98a2b', '#f2b04c', '#8a4d14'][i % 3], s: 2 + Math.random() * 6, r: Math.random() * 7, q: 9, k: 'flake', t: 1.5, f: 980, d: 1 }; });
}
function popAt(x, y) {
	const i = bubs.findIndex(b => Math.hypot(b.x - x, b.y - y) < Math.max(26, b.r + 6)); if (i < 0) return false;
	const b = bubs.splice(i, 1)[0]; pops++; AU.hit('pop', .7);
	for (let j = 0; j < 12; j++) { const a = j / 12 * 6.283; bits.push({ x: b.x + Math.cos(a) * b.r, y: b.y + Math.sin(a) * b.r, vx: Math.cos(a) * 110, vy: Math.sin(a) * 110, c: '#fff', s: 2 + b.r / 14, r: 0, q: 0, k: 'dot', t: .45, f: 200, d: 1 }); }
	return true;
}
function frame(t) {
	requestAnimationFrame(frame); const dt = Math.min(.05, (t - last) / 1000); last = t;
	if (root.classList.contains('hold')) return; if (!bits.length && !bubs.length && !want) { if (!fx.idle) g.clearRect(0, 0, fw, fh); fx.idle = true; return; } fx.idle = false;
	g.clearRect(0, 0, fw, fh);
	if (bubs.length < want && Math.random() < dt * 4) bubs.push(newBub());
	for (const b of bubs) { b.y -= b.v * dt; b.x += Math.sin(t / 900 + b.w) * 14 * dt; b.a = Math.max(0, Math.min(1, b.a + dt * (bubs.length > want ? -1.4 : 2))); const z = 1 + Math.sin(t / 260 + b.w) * .025; g.globalAlpha = b.a * .85; g.drawImage(sprite, b.x - b.r * z, b.y - b.r / z, b.r * 2 * z, b.r * 2 / z); }
	bubs = bubs.filter(b => b.y > -90 && (b.a > 0 || bubs.length <= want)); g.globalAlpha = 1;
	for (const p of bits) { p.t -= dt; p.vy += p.f * dt; p.vx *= 1 - p.d * dt; if (p.d) p.vy *= 1 - p.d * .35 * dt; p.x += p.vx * dt + (p.k === 'strip' ? Math.sin(p.r * 1.3) * 26 * dt : 0); p.y += p.vy * dt; p.r += dt * p.q; g.fillStyle = p.c; g.globalAlpha = Math.max(0, Math.min(1, p.t * 2));
		if (p.k === 'dot') { g.beginPath(); g.arc(p.x, p.y, p.s / 2, 0, 7); g.fill(); } else { g.save(); g.translate(p.x, p.y); g.rotate(p.r * .5); g.scale(1, p.k === 'strip' ? Math.cos(p.r * 1.7) : 1); g.fillRect(-p.s / 2, -p.s / (p.k === 'strip' ? 4 : 3), p.s, p.s / (p.k === 'strip' ? 2 : 1.6)); g.restore(); } }
	g.globalAlpha = 1; bits = bits.filter(p => p.t > 0 && p.y < fh + 60);
}

/* ---------------------------------------------------------------- Posters: 1080 x 1920 for a status, 1080 x 1350 for a post */
const FD = '"Bricolage Grotesque"', FB = '"DM Sans"';
function sheet(H, bg, fg) {
	const c = document.createElement('canvas'); c.width = 1080; c.height = H; const x = c.getContext('2d'); x.fillStyle = bg; x.fillRect(0, 0, 1080, H); x.fillStyle = fg; x.textBaseline = 'alphabetic';
	const text = (t, X, y, s, { w = 800, f = FD, max = 1080 - X - 72, a = 'left', c: k } = {}) => { x.textAlign = a; if (k) x.fillStyle = k; x.font = `${w} ${s}px ${f}, sans-serif`; while (x.measureText(t).width > max && s > 22) x.font = `${w} ${s -= 3}px ${f}, sans-serif`; x.fillText(t, X, y); x.textAlign = 'left'; return s; };
	const wide = t => { x.font = `800 100px ${FD}, sans-serif`; return 100 / x.measureText(t).width; };
	const img = (i, cx, cy, w, { r = 0, h = 0, sh = 1, o = 1, mode = 'source-over' } = {}) => { if (!i) return; let W0 = w, H0 = w * i.height / i.width; if (h && H0 > h) { H0 = h; W0 = h * i.width / i.height; } x.save(); x.globalAlpha = o; x.globalCompositeOperation = mode; x.translate(cx, cy); x.rotate(r); if (sh) { x.shadowColor = '#00000073'; x.shadowBlur = 60; x.shadowOffsetY = 36; } x.drawImage(i, -W0 / 2, -H0 / 2, W0, H0); x.restore(); };
	const glow = (cx, cy, r, k) => { const q = x.createRadialGradient(cx, cy, 0, cx, cy, r); q.addColorStop(0, k); q.addColorStop(1, k.slice(0, 7) + '00'); x.fillStyle = q; x.fillRect(0, 0, 1080, H); };
	const wrap = (t, X, y, s, max, lh) => { x.font = `700 ${s}px ${FB}, sans-serif`; let l = ''; for (const w of t.split(' ')) { if (l && x.measureText(l + ' ' + w).width > max) { x.fillText(l, X, y); y += lh; l = w; } else l = l ? l + ' ' + w : w; } x.fillText(l, X, y); return y; };
	return { c, x, text, img, glow, wide, wrap };
}
const heroFor = p => { const t = TEAM(p), i = D.crew.filter(q => TEAM(q) === t).indexOf(p);
	const own = Object.keys(CARS).find(c => p.facts.some(f => f[1].startsWith(c)));
	if (t === 'Car wash') return ['car', IMG(own ? CARS[own][0] : 'car-camry')]; // the model this washer washed most
	if (/pastry/i.test(p.job)) return ['dish', pic(C.pastry[0][0])]; if (t === 'Kitchen') return ['dish', pic(C.dishes[i % C.dishes.length][0])];
	if (/barista/i.test(p.job)) return ['dish', pic(C.coffee[0])]; if (/supervisor/i.test(p.job)) return ['car', IMG('car-camry')]; if (/cashier/i.test(p.job)) return ['dish', pic(C.pastry[1]?.[0]) || pic(C.top[1][0])];
	if (t === 'Cafe floor') return ['dish', pic(C.drinks[i % 2]?.[0])]; return ['car', IMG(['car-camry', 'paint-white', 'paint-navy', 'car-highlander', 'paint-black', 'paint-wine'][i % 6])]; };
async function personPoster(p, H) {
	const [bg, fg, hi] = HUE[TEAM(p)], S1 = sheet(H, bg, fg), { x, text, img, glow, wide } = S1, tall = H > 1500, [kind, src] = heroFor(p), [im, wave, mark] = await Promise.all([src ? loadImg(src) : null, kind === 'car' ? loadImg(IMG('fx-burst')) : null, loadImg(BASE + 'logo.png')]);
	const dark = fg !== col.ink, mid = tall ? 900 : 610, base = tall ? 1500 : 970; glow(760, mid, 760, dark ? '#ffffff30' : '#ffffff8c');
	// the name, set as wide as the sheet
	const ns = Math.min(tall ? 330 : 230, wide(p.name) * 936), ny = (tall ? 236 : 190) + ns * .76; 
	if (kind) { if (wave) img(wave, 640, mid + 10, 1150, { sh: 0, o: .55, mode: 'screen' }); img(im, kind === 'car' ? 580 : 690, mid + (tall ? 40 : 30), kind === 'car' ? 1060 : 800, { h: tall ? 720 : 460, r: kind === 'car' ? 0 : -.06 }); }
	else { x.save(); x.globalAlpha = .16; x.strokeStyle = fg; x.lineWidth = 5; x.font = `800 ${tall ? 640 : 470}px ${FD}`; x.strokeText('19', 40, mid + 60); x.strokeText('04', tall ? 250 : 420, mid + (tall ? 560 : 330)); x.restore(); }
	x.fillStyle = fg; if (mark && dark) { x.save(); x.drawImage(mark, 66, 62, 104, 105); x.restore(); text('Wrapped ' + D.year, 194, 132, 46, { w: 700, f: FB }); } else text('1904 Wrapped ' + D.year, 72, 132, 50);
	text(p.name, 66, ny, ns, { c: fg });
	x.font = `800 54px ${FD}, sans-serif`; const tw = Math.min(900, x.measureText(p.title).width + 64); x.fillStyle = hi; x.beginPath(); x.roundRect(72, ny + 40, tw, 92, 46); x.fill(); text(p.title, 104, ny + 104, 54, { c: hi === col.cobalt ? col.bone : col.ink, max: 836 });
	const v = num(p.big[0]), vs = Math.min(tall ? 400 : 300, wide(v) * 900); x.save(); if (kind) { x.shadowColor = bg; x.shadowBlur = 50; } text(v, 60, base, vs, { c: hi }); x.restore(); text(p.big[1], 72, base + (v.includes(',') ? 100 : 72), 56, { c: fg, w: 700, f: FB });
	const fs = p.facts.slice(0, 3), cw = 936 / Math.max(1, fs.length); if (fs.length) { x.globalAlpha = .35; x.fillStyle = fg; x.fillRect(72, base + 122, 936, 3); x.globalAlpha = 1; }
	fs.forEach((f, i) => { const X = 72 + i * cw; x.fillStyle = fg; x.globalAlpha = .88; x.font = `400 30px ${FB}, sans-serif`; S1.text(f[0], X, base + 172, 30, { w: 400, f: FB, max: cw - 22 }); x.globalAlpha = 1; S1.wrap(f[1], X, base + 216, 36, cw - 22, 42); });
	text(`${p.job}, 1904 Solutions`, 72, H - 64, 34, { w: 400, f: FB, c: fg });
	return { c: S1.c, alt: `${p.name}, ${p.job}. ${p.title}. ${v} ${p.big[1]}. ${p.facts.map(f => f.join(': ')).join('. ')}`, file: '1904-wrapped-' + p.name.toLowerCase().replace(/[^a-z]+/g, '-') };
}
async function yearPoster(H) {
	const S1 = sheet(H, col.cobalt, col.bone), { x, text, img, glow } = S1, tall = H > 1500, [car, juice, plate, pie, mark] = await Promise.all([loadImg(IMG(CARS[W.models[0][0]]?.[0] || 'car-camry')), ...[C.top[0], C.dishes[0], C.pastry[0]].map(n => pic(n[0]) ? loadImg(pic(n[0])) : null), loadImg(BASE + 'logo.png')]);
	glow(540, tall ? 620 : 470, 760, '#6fa0ff99'); if (mark) x.drawImage(mark, 66, 62, 104, 105); text('Wrapped ' + D.year, 194, 132, 46, { w: 700, f: FB, c: col.bone });
	const y0 = tall ? 640 : 460; img(plate, 850, y0 - 120, tall ? 420 : 330); img(pie, 210, y0 - 130, tall ? 400 : 310, { r: -.12 }); img(car, 540, y0 + 60, tall ? 1010 : 780); img(juice, 560, y0 - (tall ? 200 : 150), 300, { h: tall ? 440 : 280, r: .06 });
	const top = tall ? 1010 : 730, gap = tall ? 206 : 142; recap.forEach((r, i) => { const X = i % 2 ? 560 : 72, y = top + Math.floor(i / 2) * gap; x.globalAlpha = .85; text(r[0], X, y, tall ? 36 : 30, { w: 400, f: FB, c: col.bone, max: 440 }); x.globalAlpha = 1; text(r[1], X, y + (tall ? 80 : 62), tall ? 78 : 60, { c: i % 4 === 0 || i % 4 === 3 ? col.sun : col.bone, max: 440 }); });
	text('1904 Solutions, Ifako-Ijaiye', 72, H - 64, 34, { w: 400, f: FB, c: col.bone }); return { c: S1.c, alt: recap.map(r => r.join(': ')).join('. '), file: '1904-wrapped-' + D.year };
}
let opener = null;
async function openCard(p, from) {
	if (root.querySelector('.card')) return; opener = from; const el = document.createElement('div'); let url = '', file = null, can = false, job = 0;
	el.className = 'card'; el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true'); el.setAttribute('aria-label', p ? `${p.name}’s card` : 'Our year');
	el.innerHTML = `<div class="frame"><img alt=""></div><div class="shape" role="group" aria-label="Picture shape"><button data-h="1920" aria-pressed="true">Status</button><button data-h="1350" aria-pressed="false">Post</button></div><div class="fin"><button class="btn" data-save>Save</button><button class="btn line" data-shut>Close</button></div><p class="note">Or press and hold the picture to save it.</p>`;
	const im = el.querySelector('img'), save = el.querySelector('[data-save]');
	const draw = async H => { const my = ++job; save.disabled = true; const k = await (p ? personPoster(p, H) : yearPoster(H)); const blob = await new Promise(r => k.c.toBlob(r, 'image/png')); if (my !== job || !blob) return; if (url) URL.revokeObjectURL(url); url = URL.createObjectURL(blob); im.src = url; im.alt = k.alt; im.width = 1080; im.height = H; file = new File([blob], k.file + (H < 1500 ? '-post' : '') + '.png', { type: 'image/png' }); can = !!navigator.canShare && navigator.canShare({ files: [file] }); save.textContent = can ? 'Share' : 'Save'; save.disabled = false; };
	el.close = () => { job++; if (url) URL.revokeObjectURL(url); };
	el.addEventListener('click', e => { const b = e.target.closest('button'); if (e.target === el || b && 'shut' in b.dataset) return closeCard(); if (!b) return;
		if (b.dataset.h) { el.querySelectorAll('[data-h]').forEach(x => x.setAttribute('aria-pressed', x === b)); draw(+b.dataset.h); }
		else if (can) navigator.share({ files: [file] }).catch(() => {}); else if (file) { const a = document.createElement('a'); a.href = url; a.download = file.name; a.click(); } });
	el.addEventListener('keydown', e => { if (e.key !== 'Tab') return; const f = [...el.querySelectorAll('button:not(:disabled)')], i = f.indexOf(document.activeElement), j = e.shiftKey ? i - 1 : i + 1; if (j < 0 || j >= f.length) { e.preventDefault(); f[(j + f.length) % f.length].focus(); } });
	root.append(el); el.querySelector('[data-shut]').focus({ preventScroll: true }); await draw(1920); el.classList.add('ready'); AU.hit('reward', .7, .3); fxBurst('confetti');
}
function closeCard() { const el = root.querySelector('.card'); if (!el) return; el.close(); el.remove(); opener?.focus({ preventScroll: true }); }

size(); sprite = makeSprite(); let rs = 0;
addEventListener('resize', () => { cancelAnimationFrame(rs); rs = requestAnimationFrame(() => { size(); if (cur) { fit(cur); const n = cur.querySelector('.pname'); if (n) fitOne(n, .96, .24); } }); });
if (!calm) requestAnimationFrame(frame);
window.WrapTest = { go, poster: (p, H) => p ? personPoster(p, H) : yearPoster(H), crew: D.crew, get at() { return at; }, S, get tl() { return tl; }, get prog() { return prog; }, get cur() { return cur; } };
Promise.all([cap(Promise.all(['800 40px "Bricolage Grotesque"', '400 16px "DM Sans"', '700 16px "DM Sans"'].map(x => document.fonts.load(x, 'A₦'))), 2500), cap(loadImg(IMG('car-camry')), 2500)]).catch(() => {}).then(() => { AU.fetch('intro'); AU.fetch('sfx'); go(0); film(); });
}
